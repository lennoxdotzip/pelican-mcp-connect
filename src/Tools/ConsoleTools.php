<?php

namespace Lennoxdotzip\McpConnect\Tools;

use App\Enums\SubuserPermission;
use App\Models\Server;
use App\Repositories\Daemon\DaemonServerRepository;
use Lennoxdotzip\McpConnect\Mcp\Param;
use Lennoxdotzip\McpConnect\Mcp\Tool;
use Lennoxdotzip\McpConnect\Mcp\ToolContext;
use Lennoxdotzip\McpConnect\Mcp\ToolError;
use Lennoxdotzip\McpConnect\Panel\Daemon;

final class ConsoleTools
{
    /** The daemon does not return more. */
    private const int MAX_LINES = 100;

    /** @return list<Tool> */
    public static function tools(): array
    {
        return [
            new Tool(
                'read_console',
                'Read console',
                'The latest console output of a server. For older output read the log files, e.g. /logs/latest.log.',
                'console:read',
                [
                    'server' => Param::server(),
                    'lines' => Param::integer('Number of lines, 100 by default.', 1, self::MAX_LINES)->optional(),
                ],
                fn (ToolContext $context, array $args) => implode("\n", self::lines($context, $context->server($args['server']), $args['lines'] ?? self::MAX_LINES)) ?: '(The console is empty.)',
            ),
            new Tool(
                'send_command',
                'Send console command',
                'Runs a command in the console of a running server and returns what the console prints afterwards.',
                'console:write',
                [
                    'server' => Param::server(),
                    'command' => Param::string('Command as typed into the console, without a leading slash for Minecraft.'),
                    'wait_seconds' => Param::integer('How long to collect output, 2 by default. 0 returns at once.', 0, 10)->optional(),
                ],
                self::send(...),
                destructive: true,
            ),
        ];
    }

    /** @param  array<string, mixed>  $args */
    private static function send(ToolContext $context, array $args): string
    {
        $server = $context->server($args['server']);
        $wait = $args['wait_seconds'] ?? 2;
        $readable = $wait > 0 && $context->user->can(SubuserPermission::WebsocketConnect, $server);

        $before = $readable ? self::lines($context, $server, self::MAX_LINES) : [];
        $context->client($server, 'POST', '/command', ['command' => $args['command']]);

        if (!$readable) {
            return 'The command was sent.';
        }

        sleep($wait);
        $new = self::newLines($before, self::lines($context, $server, self::MAX_LINES));

        return $new === [] ? "The command was sent. The console printed nothing within $wait seconds." : "Console output since the command:\n" . implode("\n", $new);
    }

    /** @return list<string> */
    private static function lines(ToolContext $context, Server $server, int $count): array
    {
        if (!$context->user->can(SubuserPermission::WebsocketConnect, $server)) {
            throw new ToolError('The user may not see the console of this server.');
        }

        $response = Daemon::call($server, fn () => resolve(DaemonServerRepository::class)
            ->setServer($server)
            ->getHttpClient()
            ->timeout(10)
            ->get("/api/servers/$server->uuid/logs", ['size' => $count])
            ->throw()
            ->json('data'));

        $lines = is_array($response) ? array_values(array_filter($response, is_string(...))) : [];

        // Colours and cursor movements only cost tokens.
        return array_map(fn (string $line) => rtrim((string) preg_replace('/\x1b(?:\[[0-9;?>=]*[A-Za-z]|\][^\x07\x1b]*(?:\x07|\x1b\\\\)|[@-_])|\r/', '', $line)), $lines);
    }

    /**
     * The lines of $after that follow the end of $before. Both are windows on the same log.
     *
     * @param  list<string>  $before
     * @param  list<string>  $after
     * @return list<string>
     */
    public static function newLines(array $before, array $after): array
    {
        for ($overlap = min(count($before), count($after)); $overlap > 0; $overlap--) {
            if (array_slice($before, -$overlap) === array_slice($after, 0, $overlap)) {
                return array_slice($after, $overlap);
            }
        }

        return $after;
    }
}
