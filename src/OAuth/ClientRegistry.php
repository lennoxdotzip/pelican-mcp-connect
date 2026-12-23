<?php

namespace Lennoxdotzip\McpConnect\OAuth;

use Illuminate\Support\Str;
use Lennoxdotzip\McpConnect\Models\Client;

final readonly class ClientRegistry
{
    private const int MAX_REDIRECT_URIS = 10;

    /** Anyone can register, so applications that nobody signed in with make room for new ones. */
    private const int MAX_UNUSED = 2000;

    public function __construct(private MetadataFetcher $fetcher) {}

    /**
     * Dynamic client registration (RFC 7591). Every client is public: it proves itself with PKCE.
     *
     * @param  array<array-key, mixed>  $metadata
     *
     * @throws OAuthException
     */
    public function register(array $metadata): Client
    {
        $client = Client::query()->create([
            'identifier' => 'mcp_' . Str::random(32),
            ...self::attributes($metadata),
        ]);

        $newest = Client::unused()->orderByDesc('id')->skip(self::MAX_UNUSED)->value('id');

        if ($newest !== null) {
            Client::unused()->where('id', '<=', $newest)->delete();
        }

        return $client;
    }

    /**
     * Finds the client of an authorization request and refreshes its metadata document if it has one.
     *
     * @throws OAuthException
     */
    public function resolve(string $identifier): Client
    {
        $client = Client::query()->firstWhere('identifier', $identifier);

        if (!MetadataFetcher::isClientUrl($identifier)) {
            return $client ?? throw new OAuthException('invalid_client', 'This application is not registered with the panel.');
        }

        if ($client !== null && $client->fetched_at?->gt(now()->subHour())) {
            return $client;
        }

        return Client::query()->updateOrCreate(['identifier' => $identifier], [
            'fetched_at' => now(),
            'last_used_at' => now(),
            ...self::attributes($this->fetcher->fetch($identifier)),
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $metadata
     * @return array{name: string, redirect_uris: list<string>}
     *
     * @throws OAuthException
     */
    private static function attributes(array $metadata): array
    {
        $uris = $metadata['redirect_uris'] ?? null;

        if (!is_array($uris) || $uris === [] || count($uris) > self::MAX_REDIRECT_URIS) {
            throw new OAuthException('invalid_redirect_uri', 'Between 1 and ' . self::MAX_REDIRECT_URIS . ' redirect_uris are required.');
        }

        $accepted = [];
        foreach ($uris as $uri) {
            if (!is_string($uri) || !RedirectUri::isAcceptable($uri)) {
                throw new OAuthException('invalid_redirect_uri', 'Redirect URIs must use https, a local address or the scheme of an app.');
            }

            $accepted[] = $uri;
        }

        $name = $metadata['client_name'] ?? null;
        $name = is_string($name) ? Str::of($name)->replaceMatches('/[\p{C}\s]+/u', ' ')->trim()->limit(60)->toString() : '';

        return [
            'name' => $name === '' ? 'MCP client' : $name,
            'redirect_uris' => $accepted,
        ];
    }
}
