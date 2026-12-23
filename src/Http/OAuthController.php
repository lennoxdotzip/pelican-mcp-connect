<?php

namespace Lennoxdotzip\McpConnect\Http;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Lennoxdotzip\McpConnect\Access\Scopes;
use Lennoxdotzip\McpConnect\Access\Settings;
use Lennoxdotzip\McpConnect\OAuth\AuthorizationRequest;
use Lennoxdotzip\McpConnect\OAuth\ClientRegistry;
use Lennoxdotzip\McpConnect\OAuth\OAuthException;
use Lennoxdotzip\McpConnect\OAuth\TokenService;

/**
 * The parts of the sign-in that applications talk to. The user only sees the Authorize page.
 */
final readonly class OAuthController
{
    private const int REGISTRATIONS_PER_MINUTE = 20;

    public function __construct(private ClientRegistry $clients, private TokenService $tokens) {}

    /** RFC 9728 */
    public function protectedResource(): JsonResponse
    {
        return new JsonResponse([
            'resource' => Settings::endpoint(),
            'authorization_servers' => [Settings::endpoint()],
            'scopes_supported' => Scopes::all()->scopes,
            'bearer_methods_supported' => ['header'],
            'resource_name' => config('app.name', 'Pelican'),
        ]);
    }

    /** RFC 8414 */
    public function authorizationServer(): JsonResponse
    {
        $base = Settings::endpoint();

        return new JsonResponse([
            'issuer' => $base,
            'authorization_endpoint' => "$base/authorize",
            'token_endpoint' => "$base/token",
            'registration_endpoint' => "$base/register",
            'revocation_endpoint' => "$base/revoke",
            'scopes_supported' => Scopes::all()->scopes,
            'response_types_supported' => ['code'],
            'response_modes_supported' => ['query'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'revocation_endpoint_auth_methods_supported' => ['none'],
            'code_challenge_methods_supported' => ['S256'],
            'client_id_metadata_document_supported' => true,
            'authorization_response_iss_parameter_supported' => true,
        ]);
    }

    public function register(Request $request): JsonResponse
    {
        return $this->handle(function () use ($request) {
            self::limitRegistrations($request);
            $client = $this->clients->register($request->json()->all());

            return new JsonResponse([
                'client_id' => $client->identifier,
                'client_id_issued_at' => now()->getTimestamp(),
                'client_name' => $client->name,
                'redirect_uris' => $client->redirect_uris,
                'grant_types' => ['authorization_code', 'refresh_token'],
                'response_types' => ['code'],
                'token_endpoint_auth_method' => 'none',
            ], 201);
        });
    }

    public function token(Request $request): JsonResponse
    {
        return $this->handle(function () use ($request) {
            $clientId = self::parameter($request, 'client_id');
            AuthorizationRequest::checkResource($request->post('resource'));

            return new JsonResponse(match ($request->post('grant_type')) {
                'authorization_code' => $this->tokens->exchangeCode(
                    self::parameter($request, 'code'),
                    $clientId,
                    self::parameter($request, 'redirect_uri'),
                    self::parameter($request, 'code_verifier'),
                ),
                'refresh_token' => $this->tokens->refresh(self::parameter($request, 'refresh_token'), $clientId),
                default => throw new OAuthException('unsupported_grant_type', 'Use authorization_code or refresh_token.'),
            });
        });
    }

    public function revoke(Request $request): JsonResponse
    {
        return $this->handle(function () use ($request) {
            $clientId = $request->post('client_id');
            $this->tokens->revoke(self::parameter($request, 'token'), is_string($clientId) ? $clientId : null);

            return new JsonResponse((object) []);
        });
    }

    /** @param  Closure(): JsonResponse  $callback */
    private function handle(Closure $callback): JsonResponse
    {
        try {
            $response = $callback();
        } catch (OAuthException $exception) {
            $response = new JsonResponse([
                'error' => $exception->error,
                'error_description' => $exception->getMessage(),
            ], $exception->status);
        }

        return $response->header('Cache-Control', 'no-store');
    }

    /** @throws OAuthException */
    private static function limitRegistrations(Request $request): void
    {
        $address = (string) inet_pton((string) $request->ip());

        // With IPv6, one connection to the internet has at least a whole /64 network. Addresses that
        // start with zeros are IPv4 in another notation.
        if (strlen($address) === 16 && !str_starts_with($address, str_repeat("\0", 8))) {
            $address = substr($address, 0, 8);
        }

        $key = 'mcp-connect:register:' . bin2hex($address);

        if (RateLimiter::tooManyAttempts($key, self::REGISTRATIONS_PER_MINUTE)) {
            throw new OAuthException('temporarily_unavailable', 'Too many requests. Try again in a minute.', 429);
        }

        RateLimiter::hit($key);
    }

    /** @throws OAuthException */
    private static function parameter(Request $request, string $key): string
    {
        $value = $request->post($key);

        return is_string($value) && $value !== '' ? $value : throw new OAuthException('invalid_request', "The parameter $key is missing.");
    }
}
