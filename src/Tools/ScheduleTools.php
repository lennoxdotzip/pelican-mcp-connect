<?php

namespace Lennoxdotzip\McpConnect\Tools;

use Lennoxdotzip\McpConnect\Mcp\Param;
use Lennoxdotzip\McpConnect\Mcp\Tool;
use Lennoxdotzip\McpConnect\Mcp\ToolContext;
use Lennoxdotzip\McpConnect\Mcp\ToolError;

final class ScheduleTools
{
    /** Fields of the cron expression and what the panel's answers call them. */
    private const array CRON = ['minute', 'hour', 'day_of_month', 'month', 'day_of_week'];

    /** @return list<Tool> */
    public static function tools(): array
    {
        $schedule = Param::integer('Id of the schedule from list_schedules.', 1);
        $task = Param::integer('Id of the task from list_schedules.', 1);

        $fields = [
            'minute' => Param::string('Cron field, e.g. 0, */15 or *.'),
            'hour' => Param::string('Cron field.'),
            'day_of_month' => Param::string('Cron field, * by default.')->optional(),
            'month' => Param::string('Cron field, * by default.')->optional(),
            'day_of_week' => Param::string('Cron field, 0 is Sunday, * by default.')->optional(),
            'active' => Param::boolean('Whether it runs, true by default.')->optional(),
            'only_when_online' => Param::boolean('Skip it while the server is offline, false by default.')->optional(),
        ];

        $taskFields = [
            'action' => Param::string('command (console command), power (start, stop, restart or kill), backup, delete_files.'),
            'payload' => Param::string('The command, the power signal, files a backup leaves out, or files to delete (one per line).')->optional(),
            'delay_seconds' => Param::integer('Seconds to wait after the task before it, 0 by default.', 0, 900)->optional(),
            'position' => Param::integer('Position in the schedule. At the end by default.', 1)->optional(),
            'continue_on_failure' => Param::boolean('Run the following tasks even if this one fails.')->optional(),
        ];

        return [
            new Tool(
                'list_schedules',
                'List schedules',
                'Lists the schedules of a server with their tasks.',
                'schedules:read',
                ['server' => Param::server()],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'GET', '/schedules'),
            ),
            new Tool(
                'create_schedule',
                'Create schedule',
                'Creates a schedule. It does nothing until it has tasks; add them with add_schedule_task. Times are in the time zone of the panel.',
                'schedules:write',
                ['server' => Param::server(), 'name' => Param::string('Name.'), ...$fields],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'POST', '/schedules', self::body($args)),
            ),
            new Tool(
                'update_schedule',
                'Change schedule',
                'Changes a schedule. What you leave out stays as it is.',
                'schedules:write',
                ['server' => Param::server(), 'schedule' => $schedule, 'name' => Param::string('Name.')->optional(), ...array_map(fn (Param $param) => $param->optional(), $fields)],
                self::update(...),
            ),
            new Tool(
                'run_schedule',
                'Run schedule now',
                'Runs the tasks of a schedule right away.',
                'schedules:write',
                ['server' => Param::server(), 'schedule' => $schedule],
                function (ToolContext $context, array $args): string {
                    $context->client($context->server($args['server']), 'POST', '/schedules/' . Path::segment($args['schedule']) . '/execute');

                    return 'The schedule was started.';
                },
                destructive: true,
            ),
            new Tool(
                'delete_schedule',
                'Delete schedule',
                'Deletes a schedule with its tasks.',
                'schedules:write',
                ['server' => Param::server(), 'schedule' => $schedule],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'DELETE', '/schedules/' . Path::segment($args['schedule'])),
                destructive: true,
            ),
            new Tool(
                'add_schedule_task',
                'Add task to schedule',
                'Adds a task to a schedule.',
                'schedules:write',
                ['server' => Param::server(), 'schedule' => $schedule, ...$taskFields],
                fn (ToolContext $context, array $args) => self::saveTask($context, $args, '/tasks'),
            ),
            new Tool(
                'update_schedule_task',
                'Change task of schedule',
                'Replaces a task of a schedule. Give all fields that should not have their default value.',
                'schedules:write',
                ['server' => Param::server(), 'schedule' => $schedule, 'task' => $task, ...$taskFields],
                fn (ToolContext $context, array $args) => self::saveTask($context, $args, '/tasks/' . Path::segment($args['task'])),
            ),
            new Tool(
                'delete_schedule_task',
                'Delete task of schedule',
                'Removes a task from a schedule.',
                'schedules:write',
                ['server' => Param::server(), 'schedule' => $schedule, 'task' => $task],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'DELETE', '/schedules/' . Path::segment($args['schedule']) . '/tasks/' . Path::segment($args['task'])),
                destructive: true,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private static function body(array $args): array
    {
        return [
            'name' => $args['name'],
            'is_active' => $args['active'] ?? true,
            'only_when_online' => $args['only_when_online'] ?? false,
            ...array_combine(self::CRON, array_map(fn (string $field) => $args[$field] ?? '*', self::CRON)),
        ];
    }

    /** @param  array<string, mixed>  $args */
    private static function update(ToolContext $context, array $args): mixed
    {
        $server = $context->server($args['server']);
        $path = '/schedules/' . Path::segment($args['schedule']);

        // The API replaces the whole schedule, so what the agent left out has to be filled in.
        $current = $context->client($server, 'GET', $path);

        if (!is_array($current) || !is_array($current['cron'] ?? null)) {
            throw new ToolError('The schedule could not be read.');
        }

        return $context->client($server, 'POST', $path, self::body([
            'name' => $current['name'],
            'active' => $current['is_active'],
            'only_when_online' => $current['only_when_online'],
            ...$current['cron'],
            ...$args,
        ]));
    }

    /**
     * A schedule must not be a way around the areas the connection was not granted.
     *
     * @param  array<string, mixed>  $args
     */
    private static function saveTask(ToolContext $context, array $args, string $path): mixed
    {
        $scopes = match ($args['action']) {
            'command' => ['console:write'],
            'power' => ['servers:write'],
            'backup' => ['backups:write'],
            'delete_files' => ['files:write'],
            // Added by another plugin, so it could do anything.
            default => ['console:write', 'servers:write', 'files:write', 'settings:write'],
        };

        foreach ($scopes as $scope) {
            $context->requireScope($scope);
        }

        return $context->client($context->server($args['server']), 'POST', '/schedules/' . Path::segment($args['schedule']) . $path, array_filter([
            'action' => $args['action'],
            'payload' => $args['payload'] ?? '',
            'time_offset' => $args['delay_seconds'] ?? 0,
            'sequence_id' => $args['position'] ?? null,
            'continue_on_failure' => $args['continue_on_failure'] ?? false,
        ], fn (mixed $value) => $value !== null));
    }
}
