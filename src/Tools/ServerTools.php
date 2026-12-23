<?php

namespace Lennoxdotzip\McpConnect\Tools;

use App\Models\Server;
use Illuminate\Database\Eloquent\Builder;
use Lennoxdotzip\McpConnect\Mcp\Param;
use Lennoxdotzip\McpConnect\Mcp\Tool;
use Lennoxdotzip\McpConnect\Mcp\ToolContext;
use Lennoxdotzip\McpConnect\Mcp\ToolError;
use Lennoxdotzip\McpConnect\Support\CurrentConnection;

final class ServerTools
{
    private const int PAGE_SIZE = 50;

    /** The area that details of an activity belong to, by the part of the event after "server:". */
    private const array ACTIVITY_AREAS = [
        'power' => 'servers',
        'crashed' => 'servers',
        'console' => 'console',
        'file' => 'files',
        'files' => 'files',
        'sftp' => 'files',
        'resource-pack' => 'files',
        'backup' => 'backups',
        'database' => 'databases',
        'schedule' => 'schedules',
        'task' => 'schedules',
        'allocation' => 'network',
        'settings' => 'settings',
        'startup' => 'settings',
        'mount' => 'settings',
        'reinstall' => 'settings',
        'subuser' => 'users',
    ];

    /** @return list<Tool> */
    public static function tools(): array
    {
        return [
            new Tool(
                'list_servers',
                'List servers',
                'Lists the servers this connection can access, with id, name, node, address and current state. Start here.',
                'servers:read',
                [
                    'search' => Param::string('Only servers whose name, description or id contains this text.')->optional(),
                    'page' => Param::integer('Page, 50 servers each.', 1)->optional(),
                ],
                self::list(...),
            ),
            new Tool(
                'get_server',
                'Show server',
                'Details of a server: state, live resource usage, limits, addresses and Docker image.',
                'servers:read',
                ['server' => Param::server()],
                self::get(...),
            ),
            new Tool(
                'get_server_activity',
                'Show server activity',
                'What users did on a server recently (activity log), newest first. Details, such as a console command, are left out if this connection does not have their area.',
                'servers:read',
                [
                    'server' => Param::server(),
                    'limit' => Param::integer('Number of entries, 25 by default.', 1, 100)->optional(),
                    'page' => Param::integer('Page.', 1)->optional(),
                ],
                self::activity(...),
            ),
            new Tool(
                'power_server',
                'Start or stop server',
                'Sends a power signal. The state changes a moment later; check it with get_server. Use kill only if stop does not work, since unsaved data is lost.',
                'servers:write',
                [
                    'server' => Param::server(),
                    'signal' => Param::string('Power signal.', ['start', 'stop', 'restart', 'kill']),
                ],
                function (ToolContext $context, array $args): string {
                    $server = $context->server($args['server']);
                    $context->client($server, 'POST', '/power', ['signal' => $args['signal']]);
                    // The panel remembers the state for a few seconds, which would now be wrong.
                    cache()->forget("servers.$server->uuid.status");

                    return "Sent \"{$args['signal']}\" to $server->name.";
                },
                destructive: true,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private static function list(ToolContext $context, array $args): array
    {
        $query = $context->servers()->with(['node', 'allocation', 'egg']);

        if (isset($args['search'])) {
            $term = '%' . preg_replace('/[!%_]/', '!$0', mb_strtolower($args['search'])) . '%';

            $query->where(function (Builder $query) use ($term) {
                foreach (['servers.name', 'servers.description', 'servers.uuid'] as $column) {
                    $query->orWhereRaw("LOWER($column) LIKE ? ESCAPE '!'", [$term]);
                }
            });
        }

        $page = $args['page'] ?? 1;
        $servers = $query->orderBy('servers.name')->orderBy('servers.id')->limit(self::PAGE_SIZE + 1)->offset(($page - 1) * self::PAGE_SIZE)->get();
        $more = $servers->count() > self::PAGE_SIZE;
        $servers = $servers->take(self::PAGE_SIZE);

        Server::preloadDaemonDetails($servers);

        return array_filter([
            'servers' => $servers->map(fn (Server $server) => array_filter([
                'id' => $server->uuid_short,
                'name' => $server->name,
                'state' => $server->condition->value,
                'game' => $server->egg->name,
                'node' => $server->node->name,
                'address' => $server->allocation?->address,
                'description' => $server->description,
                'owner' => $server->owner_id === $context->user->id ? null : $server->user->username,
            ], fn (mixed $value) => $value !== null && $value !== ''))->values()->all(),
            'next_page' => $more ? $page + 1 : null,
        ], fn (mixed $value) => $value !== null);
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<array-key, mixed>
     */
    private static function get(ToolContext $context, array $args): array
    {
        $server = $context->server($args['server']);
        $details = $context->client($server, 'GET', '/');
        $details = is_array($details) ? $details : [];

        // The startup command and variables belong to another area and may contain secrets.
        if (!$context->scopes->has('settings:read')) {
            unset($details['invocation'], $details['relationships']['variables']);
        }

        if (!$context->scopes->has('network:read')) {
            unset($details['relationships']['allocations']);
        }

        unset($details['meta']);

        try {
            $details['live'] = $context->client($server, 'GET', '/resources');
        } catch (ToolError $error) {
            $details['live'] = $error->getMessage();
        }

        return $details;
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<array-key, mixed>
     */
    private static function activity(ToolContext $context, array $args): array
    {
        $result = $context->client($context->server($args['server']), 'GET', '/activity', [
            'per_page' => $args['limit'] ?? 25,
            'page' => $args['page'] ?? 1,
            'sort' => '-timestamp',
        ]);
        $result = is_array($result) ? $result : [];

        // Otherwise the log would show what the other tools refuse, like console commands or startup values.
        $redact = function (mixed $entry) use ($context): mixed {
            if (!is_array($entry) || !is_array($entry['properties'] ?? null)) {
                return $entry;
            }

            preg_match('/^server:([a-z-]+)/', (string) ($entry['event'] ?? ''), $match);
            $area = self::ACTIVITY_AREAS[$match[1] ?? ''] ?? null;

            // Changes by admins cover every setting of the server.
            if (!$context->scopes->has(($area ?? 'admin') . ':read')) {
                $entry['properties'] = array_intersect_key($entry['properties'], [CurrentConnection::PROPERTY => true]);
            }

            return $entry;
        };

        if (is_array($result['items'] ?? null)) {
            $result['items'] = array_map($redact, $result['items']);

            return $result;
        }

        return array_map($redact, $result);
    }
}
