# Extending

Your plugin can offer its own tools to agents. They only exist while your plugin is enabled, and MCP Connect
stays optional: without it, nothing happens.

Register them in a service provider of your plugin:

```php
use Lennoxdotzip\McpConnect\Mcp\Param;
use Lennoxdotzip\McpConnect\Mcp\Tool;
use Lennoxdotzip\McpConnect\Mcp\ToolContext;
use Lennoxdotzip\McpConnect\Mcp\ToolError;
use Lennoxdotzip\McpConnect\McpTools;

public function boot(): void
{
    // After every plugin was loaded, whatever their order is.
    $this->app->booted(function () {
        if (class_exists(McpTools::class)) {
            McpTools::register('my-plugin', fn () => [
                new Tool(
                    'set_motd',
                    'Set message of the day',
                    'Changes the message players see in the server list. Applies after a restart.',
                    'files:write',
                    ['server' => Param::server(), 'motd' => Param::string('New message.')],
                    self::setMotd(...),
                ),
            ]);
        }
    });
}
```

`tests/fixtures/mcp-example` is a complete plugin that does this.

## The tool

| Argument | Meaning |
|---|---|
| name | `a-z`, `0-9`, `_` and `-`, up to 64 characters. Names of built-in tools can't be replaced. |
| title | Short name for people. |
| description | Tells the agent what the tool does and when to use it. |
| scope | What a connection needs: `servers`, `console`, `files`, `backups`, `databases`, `schedules`, `network`, `settings`, `users` or `admin`, followed by `:read` or `:write`. Everything that changes something is `:write`. |
| params | `Param::server()`, `string()`, `integer()`, `boolean()`, `strings()`, `object()`, each with `->optional()`. They are checked before your code runs. |
| handler | Gets a `ToolContext` and the arguments. Returns text or anything that can become JSON. |
| destructive | `true` if the tool can delete or interrupt something. Agents may ask the user first. |

A tool with an invalid name or scope is left out, with a warning in the panel's log.

## The context

- `$context->server($args['server'])` finds a server. It only returns servers that the user and this
  connection may access, so always use it instead of a query of your own.
- `$context->client($server, 'POST', '/command', ['command' => 'say hi'])` calls the panel's client API as the
  user. The panel checks the permissions. `clientText()` does the same for plain text such as file contents.
- `$context->user` is the user. **If you do something without the client API, check the permission yourself**,
  for example `$context->user->can(SubuserPermission::FileUpdate, $server)`.
- `throw new ToolError('…')` tells the agent what went wrong. The text of other exceptions is not shown.

Entries you write with the panel's `Activity` facade automatically name the user and the agent.
