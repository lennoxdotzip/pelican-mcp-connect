<?php

namespace LennoxDotZip\McpConnect\Access;

use App\Models\User;

/**
 * Decides which MCP features a user has. Asked again on every request, so taking a permission
 * away from a role also stops connections that already exist.
 */
final class Gatekeeper
{
    public const string MODEL = 'mcp';

    public const string USE = 'use';

    public const string CREATE_TOKENS = 'createTokens';

    public const string ADMIN_TOOLS = 'adminTools';

    public const string MANAGE_CONNECTIONS = 'manageConnections';

    /** @var list<string> */
    public const array PERMISSIONS = [self::USE, self::CREATE_TOKENS, self::ADMIN_TOOLS, self::MANAGE_CONNECTIONS];

    public static function canUse(?User $user): bool
    {
        return $user !== null && (Settings::openToEveryone() || self::has($user, self::USE));
    }

    public static function canCreateTokens(?User $user): bool
    {
        return $user !== null && self::canUse($user) && (Settings::openToEveryone() || self::has($user, self::CREATE_TOKENS));
    }

    public static function canUseAdminTools(?User $user): bool
    {
        return $user !== null && self::canUse($user) && self::has($user, self::ADMIN_TOOLS);
    }

    public static function canManageConnections(?User $user): bool
    {
        return $user !== null && self::has($user, self::MANAGE_CONNECTIONS);
    }

    /** What the user could grant at most. */
    public static function grantable(User $user): Scopes
    {
        return self::canUseAdminTools($user) ? Scopes::all() : Scopes::all()->without(Area::Admin);
    }

    private static function has(User $user, string $permission): bool
    {
        return $user->can($permission . ' ' . self::MODEL);
    }
}
