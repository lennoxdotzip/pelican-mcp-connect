<?php

namespace Lennoxdotzip\McpConnect\OAuth;

final class RedirectUri
{
    private const array FORBIDDEN_SCHEMES = ['javascript', 'data', 'vbscript', 'file', 'blob', 'about', 'view-source', 'ftp', 'ws', 'wss'];

    /**
     * https anywhere, http only to the user's own machine, and the private schemes of desktop apps.
     */
    public static function isAcceptable(mixed $uri): bool
    {
        if (!is_string($uri) || strlen($uri) > 500 || preg_match('/[^\x21-\x7e]|["<>\\\\]/', $uri) || str_contains($uri, '#')) {
            return false;
        }

        if (!preg_match('/^([a-z][a-z0-9+.-]*):/i', $uri, $match)) {
            return false;
        }

        $scheme = strtolower($match[1]);

        if ($scheme === 'https' || $scheme === 'http') {
            $parts = parse_url($uri);
            $host = is_array($parts) ? ($parts['host'] ?? '') : '';

            // Plain ASCII, so that the consent page can't show a name that only looks like another one.
            return preg_match('/^([a-z0-9._-]+|\[[0-9a-f:.]+\])$/iD', $host) && !isset($parts['user']) && ($scheme === 'https' || self::isLoopback($uri));
        }

        return !in_array($scheme, self::FORBIDDEN_SCHEMES, true);
    }

    /**
     * Exact comparison, except that native apps may listen on any port of the local machine (RFC 8252, 7.3).
     *
     * @param  list<string>  $registered
     */
    public static function isRegistered(string $uri, array $registered): bool
    {
        if (in_array($uri, $registered, true)) {
            return true;
        }

        if (!self::isAcceptable($uri) || !self::isLoopback($uri)) {
            return false;
        }

        foreach ($registered as $candidate) {
            if (self::isLoopback($candidate) && self::withoutPort($candidate) === self::withoutPort($uri)) {
                return true;
            }
        }

        return false;
    }

    public static function isLoopback(string $uri): bool
    {
        return in_array(strtolower((string) parse_url($uri, PHP_URL_HOST)), ['localhost', '127.0.0.1', '[::1]'], true);
    }

    /** What the user should see on the consent page: where the sign-in is sent to. */
    public static function display(string $uri): string
    {
        $scheme = strtolower((string) parse_url($uri, PHP_URL_SCHEME));

        return $scheme === 'https' || $scheme === 'http' ? (string) parse_url($uri, PHP_URL_HOST) : $scheme . '://';
    }

    /** @param  array<string, ?string>  $query */
    public static function append(string $uri, array $query): string
    {
        $query = http_build_query(array_filter($query, fn (?string $value) => $value !== null), encoding_type: PHP_QUERY_RFC3986);

        return $uri . (str_contains($uri, '?') ? '&' : '?') . $query;
    }

    private static function withoutPort(string $uri): string
    {
        $parts = parse_url($uri);
        $parts = is_array($parts) ? $parts : [];

        return strtolower(($parts['scheme'] ?? '') . '://' . ($parts['host'] ?? '')) . ($parts['path'] ?? '/') . '?' . ($parts['query'] ?? '');
    }
}
