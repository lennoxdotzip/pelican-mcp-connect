<?php

namespace Lennoxdotzip\McpConnect\Tools;

use App\Models\DatabaseHost;
use App\Models\Node;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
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

    /** Without "include", which can add the passwords of databases. */
    private const array QUERY = ['per_page', 'page', 'filter', 'sort'];

    /**
     * Fields that would hand over an account, or make the panel send a stored secret to another machine.
     *
     * @var array<string, array{class-string<Model>, list<string>}>
     */
    private const array FIXED = [
        'users' => [User::class, ['email']],
        'nodes' => [Node::class, ['fqdn', 'scheme', 'daemon_connect']],
        'database-hosts' => [DatabaseHost::class, ['host', 'port']],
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
                Lists take per_page, page, sort and filter[name]=… in query.
                TEXT,
                'admin:read',
                [
                    'path' => Param::string('Path, e.g. /nodes/1/allocations.'),
                    'query' => Param::object('Query parameters, e.g. {"per_page": 50, "filter": {"name": "lobby"}}.')->optional(),
                ],
                function (ToolContext $context, array $args): mixed {
                    $path = '/' . trim($args['path'], '/ ');
                    self::check(self::READ, $path);
                    $query = $args['query'] ?? [];
                    $unknown = array_diff(array_keys($query), self::QUERY);

                    if ($unknown !== []) {
                        throw new ToolError('Not available in query: ' . implode(', ', $unknown) . '. Use ' . implode(', ', self::QUERY) . '.');
                    }

                    return $context->application('GET', $path, $query, []);
                },
            ),
            new Tool(
                'admin_write',
                'Change admin data',
                <<<'TEXT'
                Changes something through Pelican's application API (admin area). Uses numeric ids. Missing or wrong fields are named in the error. Paths:
                POST /users {email, username}, /nodes, /nodes/{id}/allocations {ip, ports: ["25565-25570"]}, /servers {name, user, egg, environment: {}, limits: {memory, swap, disk, io, cpu}, feature_limits: {databases, allocations, backups}, allocation: {default}}, /servers/{id}/suspend|unsuspend|reinstall|transfer, /servers/{id}/databases, /database-hosts, /mounts, /mounts/{id}/eggs|nodes|servers.
                PATCH /users/{id}, /nodes/{id}, /servers/{id}/details {name, user, description}, /servers/{id}/build, /servers/{id}/startup, /database-hosts/{id}, /mounts/{id}. Read the current values first, most fields are required. The email of a user and the address of a node or database host can only be changed in the panel, so send them unchanged.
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
                    self::checkBody($args['method'], $path, $body);

                    return $context->application($args['method'], $path, [], $body);
                },
                destructive: true,
            ),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $body
     *
     * @throws ToolError
     */
    private static function checkBody(string $method, string $path, array $body): void
    {
        // The panel also reads it from the body, and answers with the password of a new database.
        if (array_key_exists('include', $body)) {
            throw new ToolError('"include" is not available here.');
        }

        if (preg_match('#^/users(/|$)#D', $path) && array_key_exists('password', $body)) {
            throw new ToolError('Passwords of users cannot be set through MCP. New users get an email to choose one.');
        }

        if ($method !== 'PATCH' || !preg_match('#^/([a-z-]+)/(\d+)$#D', $path, $match) || !isset(self::FIXED[$match[1]])) {
            return;
        }

        [$model, $fields] = self::FIXED[$match[1]];
        $current = $model::query()->find((int) $match[2]);

        foreach ($fields as $field) {
            $value = $body[$field] ?? null;

            // Most of these fields are required, so the current value has to be accepted.
            if (array_key_exists($field, $body) && (!is_scalar($value) || (string) $value !== (string) $current?->getAttribute($field))) {
                throw new ToolError("\"$field\" can only be changed in the panel. Send the current value, or leave it out.");
            }
        }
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
