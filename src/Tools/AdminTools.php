<?php

namespace Lennoxdotzip\McpConnect\Tools;

use Lennoxdotzip\McpConnect\Mcp\Param;
use Lennoxdotzip\McpConnect\Mcp\Tool;
use Lennoxdotzip\McpConnect\Mcp\ToolContext;
use Lennoxdotzip\McpConnect\Mcp\ToolError;

/**
 * The application API behind two tools instead of eighty, limited to a list of addresses.
 *
 * Left out on purpose: the configuration of nodes (contains their token), plugins (run code on the
 * panel), webhooks, and changes to roles or to who has them (an agent could give itself rights).
 */
final class AdminTools
{
    private const array READ = [
        '/users(/\d+)?',
        '/nodes(/\d+(/allocations)?|/deployable)?',
        '/servers(/\d+(/databases(/\d+)?)?)?',
        '/eggs(/\d+(/export)?)?',
        '/database-hosts(/\d+)?',
        '/mounts(/\d+(/(eggs|nodes|servers))?)?',
        '/roles(/\d+)?',
    ];

    private const array WRITE = [
        'POST' => [
            '/(users|nodes|servers|database-hosts|mounts)',
            '/nodes/\d+/allocations',
            '/servers/\d+/(suspend|unsuspend|reinstall|transfer|transfer/cancel)',
            '/servers/\d+/databases(/\d+/reset-password)?',
            '/mounts/\d+/(eggs|nodes|servers)',
        ],
        'PATCH' => [
            '/(users|nodes|database-hosts|mounts)/\d+',
            '/servers/\d+/(details|build|startup)',
        ],
        'DELETE' => [
            '/(users|nodes|servers|eggs|database-hosts|mounts)/\d+',
            '/nodes/\d+/allocations/\d+',
            '/servers/\d+/databases/\d+',
            '/servers/\d+/force',
            '/mounts/\d+/(eggs|nodes|servers)/\d+',
        ],
    ];

    /** @return list<Tool> */
    public static function tools(): array
    {
        return [
            new Tool(
                'admin_read',
                'Read admin data',
                <<<'TEXT'
                Reads from Pelican's application API (admin area). Uses numeric ids, not the ids of list_servers. Paths:
                /users, /nodes, /servers, /eggs, /database-hosts, /mounts, /roles, each also with /{id}; /nodes/{id}/allocations, /nodes/deployable, /servers/{id}/databases, /eggs/{id}/export, /mounts/{id}/eggs|nodes|servers.
                Lists take per_page, page, filter[name]=… and include=… in query.
                TEXT,
                'admin:read',
                [
                    'path' => Param::string('Path, e.g. /nodes/1/allocations.'),
                    'query' => Param::object('Query parameters, e.g. {"per_page": 50, "filter": {"name": "lobby"}}.')->optional(),
                ],
                function (ToolContext $context, array $args): mixed {
                    $path = '/' . trim($args['path'], '/ ');
                    self::check(self::READ, $path);

                    return $context->application('GET', $path, $args['query'] ?? [], []);
                },
            ),
            new Tool(
                'admin_write',
                'Change admin data',
                <<<'TEXT'
                Changes something through Pelican's application API (admin area). Uses numeric ids. Missing or wrong fields are named in the error. Paths:
                POST /users {email, username}, /nodes, /nodes/{id}/allocations {ip, ports: ["25565-25570"]}, /servers {name, user, egg, environment: {}, limits: {memory, swap, disk, io, cpu}, feature_limits: {databases, allocations, backups}, allocation: {default}}, /servers/{id}/suspend|unsuspend|reinstall|transfer, /servers/{id}/databases, /database-hosts, /mounts, /mounts/{id}/eggs|nodes|servers.
                PATCH /users/{id}, /nodes/{id}, /servers/{id}/details {name, user, description}, /servers/{id}/build, /servers/{id}/startup, /database-hosts/{id}, /mounts/{id}. Read the current values first, most fields are required.
                DELETE the same with /{id}; /servers/{id}/force deletes a server even if its node does not answer.
                TEXT,
                'admin:write',
                [
                    'method' => Param::string('Method.', ['POST', 'PATCH', 'DELETE']),
                    'path' => Param::string('Path, e.g. /servers/12/build.'),
                    'body' => Param::object('Fields to send.')->optional(),
                ],
                function (ToolContext $context, array $args): mixed {
                    $path = '/' . trim($args['path'], '/ ');
                    self::check(self::WRITE[$args['method']], $path);
                    $body = $args['body'] ?? [];

                    if ($args['method'] === 'PATCH' && str_starts_with($path, '/users/') && array_key_exists('password', $body)) {
                        throw new ToolError('Passwords of users cannot be changed through MCP.');
                    }

                    return $context->application($args['method'], $path, [], $body);
                },
                destructive: true,
            ),
        ];
    }

    /** @param  list<string>  $patterns */
    private static function check(array $patterns, string $path): void
    {
        foreach ($patterns as $pattern) {
            if (preg_match("#^$pattern$#D", $path)) {
                return;
            }
        }

        throw new ToolError("\"$path\" is not available here. See the description of this tool for the paths that are.");
    }
}
