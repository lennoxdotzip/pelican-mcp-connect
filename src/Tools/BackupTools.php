<?php

namespace LennoxDotZip\McpConnect\Tools;

use LennoxDotZip\McpConnect\Mcp\Param;
use LennoxDotZip\McpConnect\Mcp\Tool;
use LennoxDotZip\McpConnect\Mcp\ToolContext;

final class BackupTools
{
    /** @return list<Tool> */
    public static function tools(): array
    {
        $backup = Param::string('UUID of the backup from list_backups.');

        return [
            new Tool(
                'list_backups',
                'List backups',
                'Lists the backups of a server. A backup without completed_at is still running.',
                'backups:read',
                ['server' => Param::server(), 'page' => Param::integer('Page.', 1)->optional()],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'GET', '/backups', ['per_page' => 50, 'page' => $args['page'] ?? 1]),
            ),
            new Tool(
                'get_backup_download_url',
                'Get backup download link',
                'A link to download a backup. It works once and only for a few minutes.',
                'backups:read',
                ['server' => Param::server(), 'backup' => $backup],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'GET', '/backups/' . Path::segment($args['backup']) . '/download'),
            ),
            new Tool(
                'create_backup',
                'Create backup',
                'Starts a backup. It runs in the background; list_backups shows when it is done.',
                'backups:write',
                [
                    'server' => Param::server(),
                    'name' => Param::string('Name. A name with the date is used by default.')->optional(),
                    'ignored' => Param::string('Files to leave out, one per line as in .gitignore.')->optional(),
                    'locked' => Param::boolean('Protect the backup from being deleted.')->optional(),
                ],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'POST', '/backups', array_filter([
                    'name' => $args['name'] ?? null,
                    'ignored' => $args['ignored'] ?? null,
                    'is_locked' => $args['locked'] ?? null,
                ], fn (mixed $value) => $value !== null)),
            ),
            new Tool(
                'restore_backup',
                'Restore backup',
                'Stops the server and restores a backup over its files. Newer changes to these files are lost.',
                'backups:write',
                [
                    'server' => Param::server(),
                    'backup' => $backup,
                    'delete_other_files' => Param::boolean('Also delete every file that is not in the backup.'),
                ],
                function (ToolContext $context, array $args): string {
                    $context->client($context->server($args['server']), 'POST', '/backups/' . Path::segment($args['backup']) . '/restore', ['truncate' => $args['delete_other_files']]);

                    return 'The restore was started.';
                },
                destructive: true,
            ),
            new Tool(
                'delete_backup',
                'Delete backup',
                'Deletes a backup. This cannot be undone.',
                'backups:write',
                ['server' => Param::server(), 'backup' => $backup],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'DELETE', '/backups/' . Path::segment($args['backup'])),
                destructive: true,
            ),
            new Tool(
                'toggle_backup_lock',
                'Lock or unlock backup',
                'Switches the lock of a backup. A locked backup cannot be deleted.',
                'backups:write',
                ['server' => Param::server(), 'backup' => $backup],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'POST', '/backups/' . Path::segment($args['backup']) . '/lock'),
            ),
        ];
    }
}
