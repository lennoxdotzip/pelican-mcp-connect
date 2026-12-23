<?php

namespace LennoxDotZip\McpConnect\Panel;

use App\Facades\LogTarget;
use App\Models\User;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as TextResponse;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Facade;
use LennoxDotZip\McpConnect\Mcp\ToolError;
use Symfony\Component\HttpFoundation\Response;

/**
 * Calls the panel's own API inside the current process, as the signed-in user.
 *
 * This way the plugin needs no rules of its own: subuser permissions, roles, node restrictions,
 * validation, limits and the activity log are the ones the panel always applies.
 */
final readonly class PanelApi
{
    public function __construct(private Application $app, private User $user) {}

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>  $body
     *
     * @throws ToolError
     */
    public function json(string $method, string $path, array $query = [], array $body = []): mixed
    {
        $content = $method === 'GET' ? null : (string) json_encode((object) $body, JSON_UNESCAPED_UNICODE);
        $response = $this->send($method, $path, $query, $content, 'application/json');
        $text = (string) $response->getContent();

        if ($text === '' || $response->getStatusCode() === 204) {
            return null;
        }

        return self::flatten(json_decode($text, true));
    }

    /**
     * @param  array<string, mixed>  $query
     *
     * @throws ToolError
     */
    public function text(string $method, string $path, array $query = [], ?string $content = null): string
    {
        return (string) $this->send($method, $path, $query, $content, 'text/plain')->getContent();
    }

    /**
     * @param  array<string, mixed>  $query
     *
     * @throws ToolError
     */
    private function send(string $method, string $path, array $query, ?string $content, string $type): Response
    {
        $outer = $this->app->make('request');

        $uri = $outer->getSchemeAndHttpHost() . $path . ($query === [] ? '' : '?' . http_build_query($query));

        // No cookies, origin or referer: the panel must treat this as an API call, not as a browser.
        $request = Request::create($uri, $method, server: [
            'REMOTE_ADDR' => $outer->ip() ?? '127.0.0.1',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_USER_AGENT' => (string) $outer->userAgent(),
            'CONTENT_TYPE' => $type,
        ], content: $content);

        Auth::guard('web')->setUser($this->user);

        try {
            $this->swapRequest($request);
            $response = $this->app->make(Router::class)->dispatch($request);
        } finally {
            $this->swapRequest($outer);
            LogTarget::reset();
        }

        if ($response->getStatusCode() >= 400) {
            throw new ToolError(self::errorMessage($response));
        }

        return $response;
    }

    private function swapRequest(Request $request): void
    {
        $this->app->instance('request', $request);
        Facade::clearResolvedInstance('request');
    }

    private static function errorMessage(Response $response): string
    {
        $exception = $response instanceof JsonResponse || $response instanceof TextResponse ? $response->exception : null;
        $daemon = DaemonError::describe($exception);

        if ($daemon !== null) {
            return $daemon;
        }

        $body = json_decode((string) $response->getContent(), true);
        $errors = is_array($body) && is_array($body['errors'] ?? null) ? $body['errors'] : [];
        $details = [];

        foreach ($errors as $error) {
            $detail = is_array($error) && is_string($error['detail'] ?? null) ? $error['detail'] : null;
            $field = is_array($error) ? ($error['meta']['source_field'] ?? null) : null;

            if ($detail !== null) {
                $details[] = is_string($field) ? "$field: $detail" : $detail;
            }
        }

        $status = $response->getStatusCode();

        return "The panel answered with $status: " . (implode(' ', $details) ?: match ($status) {
            403 => 'The user does not have permission for this.',
            404 => 'Not found.',
            default => Response::$statusTexts[$status] ?? 'Unknown error.',
        });
    }

    /**
     * Removes the wrapping of the API format ({object, attributes}, {object: list, data}), which
     * would only cost the agent tokens.
     */
    private static function flatten(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        if (isset($value['object']) && is_array($value['attributes'] ?? null)) {
            $attributes = $value['attributes'];

            if (is_array($value['meta'] ?? null)) {
                $attributes['meta'] = $value['meta'];
            }

            return self::flatten($attributes);
        }

        if (($value['object'] ?? null) === 'list' && is_array($value['data'] ?? null)) {
            $items = array_map(self::flatten(...), $value['data']);
            $pagination = $value['meta']['pagination'] ?? null;

            return is_array($pagination) && ($pagination['total_pages'] ?? 1) > 1
                ? ['items' => $items, 'page' => $pagination['current_page'] ?? 1, 'total_pages' => $pagination['total_pages'], 'total' => $pagination['total'] ?? count($items)]
                : $items;
        }

        return array_map(self::flatten(...), $value);
    }
}
