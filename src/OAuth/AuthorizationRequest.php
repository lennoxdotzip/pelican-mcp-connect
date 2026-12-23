<?php

namespace Lennoxdotzip\McpConnect\OAuth;

use Lennoxdotzip\McpConnect\Access\Scopes;
use Lennoxdotzip\McpConnect\Access\Settings;
use Lennoxdotzip\McpConnect\Models\Client;

/**
 * A checked request of an application to be signed in.
 */
final readonly class AuthorizationRequest
{
    private function __construct(
        public Client $client,
        public string $redirectUri,
        public string $codeChallenge,
        public Scopes $scopes,
        public ?string $state,
    ) {}

    /**
     * Errors are shown on the page. Nothing is sent to the redirect URI, since an attacker may
     * have registered it just to use the panel as a redirector.
     *
     * @param  array<array-key, mixed>  $query
     *
     * @throws OAuthException
     */
    public static function parse(array $query, ClientRegistry $clients): self
    {
        $text = function (string $key) use ($query): ?string {
            $value = $query[$key] ?? null;

            return is_string($value) && $value !== '' ? $value : null;
        };

        $client = $clients->resolve($text('client_id') ?? throw self::missing('client_id'));
        $redirectUri = $text('redirect_uri') ?? throw self::missing('redirect_uri');

        if (!RedirectUri::isRegistered($redirectUri, $client->redirect_uris)) {
            throw new OAuthException('invalid_request', 'The redirect URI is not registered for this application.');
        }

        if ($text('response_type') !== 'code') {
            throw new OAuthException('unsupported_response_type', 'Only response_type=code is supported.');
        }

        $challenge = $text('code_challenge') ?? throw self::missing('code_challenge');

        if ($text('code_challenge_method') !== 'S256' || !preg_match('/^[A-Za-z0-9_-]{43}$/', $challenge)) {
            throw new OAuthException('invalid_request', 'PKCE with the method S256 is required.');
        }

        self::checkResource($query['resource'] ?? null);

        return new self($client, $redirectUri, $challenge, Scopes::from($text('scope')), $text('state'));
    }

    /**
     * Tokens are only valid for this endpoint, so a request for anything else is a mistake (RFC 8707).
     *
     * @throws OAuthException
     */
    public static function checkResource(mixed $resource): void
    {
        if ($resource === null || $resource === '') {
            return;
        }

        $accepted = [Settings::endpoint(), Settings::panelUrl()];

        if (!is_string($resource) || !in_array(strtolower(rtrim($resource, '/')), array_map(strtolower(...), $accepted), true)) {
            throw new OAuthException('invalid_target', 'This panel only issues tokens for ' . Settings::endpoint() . '. Check that APP_URL of the panel matches the address you use.');
        }
    }

    private static function missing(string $parameter): OAuthException
    {
        return new OAuthException('invalid_request', "The parameter $parameter is missing.");
    }
}
