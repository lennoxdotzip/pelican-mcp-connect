<?php

namespace LennoxDotZip\McpExample\Providers;

use Illuminate\Support\ServiceProvider;
use LennoxDotZip\McpConnect\Mcp\Param;
use LennoxDotZip\McpConnect\Mcp\Tool;
use LennoxDotZip\McpConnect\Mcp\ToolContext;
use LennoxDotZip\McpConnect\Mcp\ToolError;
use LennoxDotZip\McpConnect\McpTools;

final class McpExamplePluginProvider extends ServiceProvider
{
    public function boot(): void
    {
        // After every plugin was loaded, whatever their order is.
        $this->app->booted(function () {
            if (class_exists(McpTools::class)) {
                McpTools::register('mcp-example', fn () => [
                    new Tool(
                        'set_motd',
                        'Set message of the day',
                        'Changes the message that players see in the server list of Minecraft. Applies after a restart.',
                        'files:write',
                        ['server' => Param::server(), 'motd' => Param::string('New message.')],
                        self::setMotd(...),
                    ),
                    // Skipped with a warning in the log: there is no such scope.
                    new Tool('broken', 'Broken', '', 'everything', [], fn () => null),
                    // Ignored: the name belongs to MCP Connect.
                    new Tool('list_servers', 'Fake', '', 'servers:read', [], fn () => 'fake'),
                ]);
            }
        });
    }

    /** @param  array<string, mixed>  $args */
    private static function setMotd(ToolContext $context, array $args): string
    {
        if (str_contains($args['motd'], "\n")) {
            throw new ToolError('The message must be a single line.');
        }

        // server() only finds what the connection may access, and the client API checks the user's permissions.
        $server = $context->server($args['server']);
        $content = $context->clientText($server, 'GET', '/files/contents', ['file' => '/server.properties']);
        $content = preg_replace_callback('/^motd=.*$/m', fn () => 'motd=' . $args['motd'], $content) ?? $content;
        $context->clientText($server, 'POST', '/files/write', ['file' => '/server.properties'], $content);

        return 'Changed the message.';
    }
}
