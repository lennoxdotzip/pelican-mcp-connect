<?php

namespace Lennoxdotzip\McpConnect\Tools;

use App\Enums\SubuserPermission;
use Lennoxdotzip\McpConnect\Mcp\Param;
use Lennoxdotzip\McpConnect\Mcp\Tool;
use Lennoxdotzip\McpConnect\Mcp\ToolContext;

final class UserTools
{
    /** @return list<Tool> */
    public static function tools(): array
    {
        $user = Param::string('UUID of the user from list_subusers.');
        $known = implode(', ', array_map(fn (SubuserPermission $permission) => $permission->value, SubuserPermission::cases()));

        return [
            new Tool(
                'list_subusers',
                'List users of server',
                'Lists who else has access to a server, and with which permissions.',
                'users:read',
                ['server' => Param::server()],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'GET', '/users'),
            ),
            new Tool(
                'invite_subuser',
                'Invite user to server',
                'Gives someone access to a server. They get an e-mail; an account is created if needed. Only do this when the user asked for it.',
                'users:write',
                [
                    'server' => Param::server(),
                    'email' => Param::string('E-mail address.'),
                    'permissions' => Param::strings("Permissions: $known"),
                ],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'POST', '/users', ['email' => $args['email'], 'permissions' => $args['permissions']]),
                destructive: true,
            ),
            new Tool(
                'update_subuser',
                'Change permissions of user',
                'Replaces the permissions someone has on a server. What is not in the list is taken away.',
                'users:write',
                ['server' => Param::server(), 'user' => $user, 'permissions' => Param::strings('All permissions the user should have; see invite_subuser.')],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'POST', '/users/' . Path::segment($args['user']), ['permissions' => $args['permissions']]),
                destructive: true,
            ),
            new Tool(
                'remove_subuser',
                'Remove user from server',
                'Takes away someone\'s access to a server.',
                'users:write',
                ['server' => Param::server(), 'user' => $user],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'DELETE', '/users/' . Path::segment($args['user'])),
                destructive: true,
            ),
        ];
    }
}
