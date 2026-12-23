<?php

namespace LennoxDotZip\McpConnect\Tools;

use App\Models\Server;
use Illuminate\Database\Eloquent\Builder;
use LennoxDotZip\McpConnect\Mcp\Param;
use LennoxDotZip\McpConnect\Mcp\Tool;
use LennoxDotZip\McpConnect\Mcp\ToolContext;
use LennoxDotZip\McpConnect\Mcp\ToolError;

final class ServerTools
{
    private const int PAGE_SIZE = 50;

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
                'What users did on a server recently (activity log), newest first.',
                'servers:read',
                [
                    'server' => Param::server(),
                    'limit' => Param::integer('Number of entries, 25 by default.', 1, 100)->optional(),
                    'page' => Param::integer('Page.', 1)->optional(),
                ],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'GET', '/activity', [
                    'per_page' => $args['limit'] ?? 25,
                    'page' => $args['page'] ?? 1,
                    'sort' => '-timestamp',
                ]),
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
            $term = '%' . addcslashes(mb_strtolower($args['search']), '%_\\') . '%';

            $query->where(function (Builder $query) use ($term) {
                foreach (['servers.name', 'servers.description', 'servers.uuid'] as $column) {
                    $query->orWhereRaw("LOWER($column) LIKE ? ESCAPE '!'", [str_replace('\\', '!', $term)]);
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
}
