<?php

namespace LennoxDotZip\McpConnect\Access;

final class Settings
{
    public const string PLUGIN_ID = 'mcp-connect';

    /** Endpoint path. Also the path of the OAuth issuer, so nothing collides with other plugins. */
    public const string PATH = 'mcp';

    public static function openToEveryone(): bool
    {
        return config(self::PLUGIN_ID . '.access') === 'everyone';
    }

    public static function readOnly(): bool
    {
        return filter_var(config(self::PLUGIN_ID . '.read_only'), FILTER_VALIDATE_BOOLEAN);
    }

    public static function accessTokenMinutes(): int
    {
        return self::integer('access_token_minutes', 60, 5, 1440);
    }

    public static function idleDays(): int
    {
        return self::integer('idle_days', 90, 1, 365);
    }

    public static function rateLimit(): int
    {
        return self::integer('rate_limit', 180, 10, 6000);
    }

    public static function endpoint(): string
    {
        return self::panelUrl() . '/' . self::PATH;
    }

    public static function panelUrl(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    private static function integer(string $key, int $default, int $min, int $max): int
    {
        $value = config(self::PLUGIN_ID . '.' . $key);

        return is_numeric($value) ? max($min, min($max, (int) $value)) : $default;
    }
}
