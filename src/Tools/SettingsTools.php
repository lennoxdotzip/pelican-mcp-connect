<?php

namespace LennoxDotZip\McpConnect\Tools;

use LennoxDotZip\McpConnect\Mcp\Param;
use LennoxDotZip\McpConnect\Mcp\Tool;
use LennoxDotZip\McpConnect\Mcp\ToolContext;

final class SettingsTools
{
    /** @return list<Tool> */
    public static function tools(): array
    {
        return [
            new Tool(
                'get_startup',
                'Show startup settings',
                'The startup command of a server and its variables, e.g. the game version.',
                'settings:read',
                ['server' => Param::server()],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'GET', '/startup'),
            ),
            new Tool(
                'set_startup_variable',
                'Set startup variable',
                'Changes a startup variable. Applies after a restart.',
                'settings:write',
                [
                    'server' => Param::server(),
                    'variable' => Param::string('Name of the variable (env_variable from get_startup).'),
                    'value' => Param::string('New value.'),
                ],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'PUT', '/startup/variable', ['key' => $args['variable'], 'value' => $args['value']]),
                destructive: true,
            ),
            new Tool(
                'set_docker_image',
                'Set Docker image',
                'Changes the Docker image, e.g. for another Java version. Only images offered by the egg are allowed. Applies after a restart.',
                'settings:write',
                ['server' => Param::server(), 'image' => Param::string('Image.')],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'PUT', '/settings/docker-image', ['docker_image' => $args['image']]),
                destructive: true,
            ),
            new Tool(
                'rename_server',
                'Rename server',
                'Changes the name or the description of a server in the panel.',
                'settings:write',
                [
                    'server' => Param::server(),
                    'name' => Param::string('New name.')->optional(),
                    'description' => Param::string('New description.')->optional(),
                ],
                function (ToolContext $context, array $args): null {
                    $server = $context->server($args['server']);

                    if (isset($args['name'])) {
                        $context->client($server, 'POST', '/settings/rename', ['name' => $args['name']]);
                    }

                    if (isset($args['description'])) {
                        $context->client($server, 'POST', '/settings/description', ['description' => $args['description']]);
                    }

                    return null;
                },
            ),
            new Tool(
                'reinstall_server',
                'Reinstall server',
                'Stops the server and runs the install script of its egg again. This can delete or overwrite files. Create a backup first and ask the user.',
                'settings:write',
                ['server' => Param::server()],
                function (ToolContext $context, array $args): string {
                    $context->client($context->server($args['server']), 'POST', '/settings/reinstall');

                    return 'The reinstallation was started.';
                },
                destructive: true,
            ),
        ];
    }
}
