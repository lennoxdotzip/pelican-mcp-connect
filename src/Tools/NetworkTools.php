<?php

namespace Lennoxdotzip\McpConnect\Tools;

use Lennoxdotzip\McpConnect\Mcp\Param;
use Lennoxdotzip\McpConnect\Mcp\Tool;
use Lennoxdotzip\McpConnect\Mcp\ToolContext;

final class NetworkTools
{
    /** @return list<Tool> */
    public static function tools(): array
    {
        $allocation = Param::integer('Id of the allocation from list_allocations.', 1);
        $path = fn (array $args): string => '/network/allocations/' . Path::segment($args['allocation']);

        return [
            new Tool(
                'list_allocations',
                'List ports',
                'Lists the addresses and ports of a server.',
                'network:read',
                ['server' => Param::server()],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'GET', '/network/allocations'),
            ),
            new Tool(
                'add_allocation',
                'Add port',
                'Assigns another free port to a server. The panel picks it.',
                'network:write',
                ['server' => Param::server()],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'POST', '/network/allocations'),
            ),
            new Tool(
                'set_allocation_note',
                'Set note of port',
                'Sets the note of a port, e.g. what it is used for.',
                'network:write',
                ['server' => Param::server(), 'allocation' => $allocation, 'note' => Param::string('Note. Empty to remove it.')],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'POST', $path($args), ['notes' => $args['note'] === '' ? null : $args['note']]),
            ),
            new Tool(
                'set_primary_allocation',
                'Set primary port',
                'Makes a port the primary one. Applies after a restart, and players need the new address.',
                'network:write',
                ['server' => Param::server(), 'allocation' => $allocation],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'POST', $path($args) . '/primary'),
                destructive: true,
            ),
            new Tool(
                'remove_allocation',
                'Remove port',
                'Takes a port away from a server.',
                'network:write',
                ['server' => Param::server(), 'allocation' => $allocation],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'DELETE', $path($args)),
                destructive: true,
            ),
        ];
    }
}
