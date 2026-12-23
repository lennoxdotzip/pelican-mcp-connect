<?php

namespace LennoxDotZip\McpConnect\Tools;

use LennoxDotZip\McpConnect\Mcp\Param;
use LennoxDotZip\McpConnect\Mcp\Tool;
use LennoxDotZip\McpConnect\Mcp\ToolContext;

final class DatabaseTools
{
    /** @return list<Tool> */
    public static function tools(): array
    {
        $database = Param::integer('Id of the database from list_databases.', 1);

        return [
            new Tool(
                'list_databases',
                'List databases',
                'Lists the databases of a server with host and user name.',
                'databases:read',
                [
                    'server' => Param::server(),
                    'with_passwords' => Param::boolean('Include the passwords. Only ask for them if you need them.')->optional(),
                ],
                function (ToolContext $context, array $args): mixed {
                    $passwords = $args['with_passwords'] ?? false;

                    if ($passwords) {
                        $context->requireScope('databases:write');
                    }

                    return $context->client($context->server($args['server']), 'GET', '/databases', $passwords ? ['include' => 'password'] : []);
                },
            ),
            new Tool(
                'create_database',
                'Create database',
                'Creates a database with its own user and password.',
                'databases:write',
                [
                    'server' => Param::server(),
                    'name' => Param::string('Name, 3 to 48 letters, numbers, dashes or underscores. The panel puts a prefix in front.'),
                    'allowed_from' => Param::string('Address that may connect, % (any) by default.')->optional(),
                ],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'POST', '/databases', [
                    'database' => $args['name'],
                    'remote' => $args['allowed_from'] ?? '%',
                ]),
            ),
            new Tool(
                'rotate_database_password',
                'Change database password',
                'Gives the user of a database a new password. Applications with the old one lose their connection.',
                'databases:write',
                ['server' => Param::server(), 'database' => $database],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'POST', '/databases/' . Path::segment($args['database']) . '/rotate-password'),
                destructive: true,
            ),
            new Tool(
                'delete_database',
                'Delete database',
                'Deletes a database with all of its data. This cannot be undone and is not covered by backups of the server.',
                'databases:write',
                ['server' => Param::server(), 'database' => $database],
                fn (ToolContext $context, array $args) => $context->client($context->server($args['server']), 'DELETE', '/databases/' . Path::segment($args['database'])),
                destructive: true,
            ),
        ];
    }
}
