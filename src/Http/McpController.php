<?php

namespace Lennoxdotzip\McpConnect\Http;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Lennoxdotzip\McpConnect\Access\Gatekeeper;
use Lennoxdotzip\McpConnect\Access\Settings;
use Lennoxdotzip\McpConnect\Mcp\McpServer;
use Lennoxdotzip\McpConnect\Mcp\RpcError;
use Lennoxdotzip\McpConnect\Mcp\ToolContext;
use Lennoxdotzip\McpConnect\Models\Connection;
use Lennoxdotzip\McpConnect\OAuth\RedirectUri;
use Lennoxdotzip\McpConnect\OAuth\TokenService;
use Lennoxdotzip\McpConnect\Panel\PanelApi;
use Lennoxdotzip\McpConnect\Support\CurrentConnection;

final readonly class McpController
{
    private const int FAILED_LOGINS_PER_MINUTE = 60;

    public function __construct(
        private Application $app,
        private McpServer $server,
        private TokenService $tokens,
        private CurrentConnection $current,
    ) {}

    public function __invoke(Request $request): JsonResponse|Response
    {
        if (!self::originIsAcceptable($request)) {
            return self::error(null, new RpcError(RpcError::INVALID_REQUEST, 'This origin is not allowed.', 403));
        }

        $connection = $this->authenticate($request);

        if (!$connection instanceof Connection) {
            return $connection;
        }

        // The panel keeps no session here, so there is no stream to open and nothing to delete.
        if (!$request->isMethod('POST')) {
            return new Response('', 405, ['Allow' => 'POST']);
        }

        $id = null;

        try {
            $message = json_decode($request->getContent(), true);

            if (!is_array($message)) {
                throw new RpcError(RpcError::PARSE_ERROR, 'The body is not valid JSON.');
            }

            if (($message['jsonrpc'] ?? null) !== '2.0' || !is_string($message['method'] ?? null)) {
                // Answers to requests of the server, which never sends any.
                if (($message['jsonrpc'] ?? null) === '2.0' && (array_key_exists('result', $message) || array_key_exists('error', $message))) {
                    return new Response('', 202);
                }

                throw new RpcError(RpcError::INVALID_REQUEST, 'This is not a JSON-RPC request.');
            }

            if (!array_key_exists('id', $message)) {
                return new Response('', 202);
            }

            if (!is_string($message['id']) && !is_int($message['id'])) {
                throw new RpcError(RpcError::INVALID_REQUEST, 'The id must be a string or a number.');
            }

            $id = $message['id'];
            $context = new ToolContext($connection, new PanelApi($this->app, $connection->user));
            $result = $this->server->handle($message, $request, $context);

            return self::json(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result === [] ? (object) [] : $result]);
        } catch (RpcError $error) {
            return self::error($id, $error);
        }
    }

    private function authenticate(Request $request): Connection|JsonResponse
    {
        $token = $request->bearerToken();
        $connection = $token === null || $token === '' ? null : $this->tokens->authenticate($token);

        if ($connection === null) {
            if ($token !== null && $token !== '') {
                // Only failures are limited. Behind a proxy that the panel does not trust, everyone has
                // the same address, and nobody may lock out those with a valid token.
                $failures = 'mcp-connect:failed:' . $request->ip();

                if (RateLimiter::tooManyAttempts($failures, self::FAILED_LOGINS_PER_MINUTE)) {
                    return self::throttled(RateLimiter::availableIn($failures));
                }

                RateLimiter::hit($failures);
            }

            $header = 'Bearer resource_metadata="' . Settings::panelUrl() . '/.well-known/oauth-protected-resource/' . Settings::PATH . '"'
                . ($token === null || $token === '' ? '' : ', error="invalid_token"');

            return self::error(null, new RpcError(RpcError::INVALID_REQUEST, 'Sign in to the panel first.', 401))
                ->header('WWW-Authenticate', $header);
        }

        if (!Gatekeeper::canUse($connection->user)) {
            return self::error(null, new RpcError(RpcError::INVALID_REQUEST, 'Your role does not allow MCP on this panel.', 403));
        }

        $limit = "mcp-connect:requests:$connection->id";

        if (RateLimiter::tooManyAttempts($limit, Settings::rateLimit())) {
            return self::throttled(RateLimiter::availableIn($limit));
        }

        RateLimiter::hit($limit);

        // One write per minute is enough to show when and from where it was used.
        if ($connection->last_used_at === null || $connection->last_used_at->lt(now()->subMinute()) || $connection->last_ip !== $request->ip()) {
            $connection->update([
                'last_used_at' => now(),
                'last_ip' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 250) ?: null,
            ]);
        }

        $this->current->set($connection);

        return $connection;
    }

    /**
     * Other websites have no business here. Applications that are not a browser send no origin.
     */
    private static function originIsAcceptable(Request $request): bool
    {
        $origin = $request->header('Origin');

        return $origin === null || RedirectUri::isLoopback($origin)
            || strcasecmp($origin, $request->getSchemeAndHttpHost()) === 0
            || str_starts_with(strtolower(Settings::panelUrl() . '/'), strtolower($origin) . '/');
    }

    private static function throttled(int $seconds): JsonResponse
    {
        return self::error(null, new RpcError(RpcError::INVALID_REQUEST, "Too many requests. Try again in $seconds seconds.", 429))
            ->header('Retry-After', (string) max(1, $seconds));
    }

    private static function error(string|int|null $id, RpcError $error): JsonResponse
    {
        return self::json([
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => array_filter([
                'code' => $error->getCode(),
                'message' => $error->getMessage(),
                'data' => $error->data,
            ], fn (mixed $value) => $value !== []),
        ], $error->status);
    }

    /** @param  array<string, mixed>  $data */
    private static function json(array $data, int $status = 200): JsonResponse
    {
        return (new JsonResponse($data, $status, ['Cache-Control' => 'no-store']))
            ->setEncodingOptions(JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
