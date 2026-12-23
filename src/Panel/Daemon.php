<?php

namespace Lennoxdotzip\McpConnect\Panel;

use App\Models\Server;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Lennoxdotzip\McpConnect\Mcp\ToolError;
use Throwable;

/**
 * For the two things the panel's API does not offer: reading the console and searching files.
 * Callers have to check the user's permission themselves.
 */
final class Daemon
{
    /**
     * A failure of the node becomes a ToolError. Everything else the call throws passes through.
     *
     * @param  Closure(): mixed  $call
     *
     * @throws ToolError|Throwable
     */
    public static function call(Server $server, Closure $call): mixed
    {
        // The same state check the client API makes: not suspended, installing or in transfer.
        if ($server->isInConflictState()) {
            throw new ToolError('The server is suspended, being installed, restored or transferred.');
        }

        try {
            return $call();
        } catch (ConnectionException|RequestException $exception) {
            throw new ToolError(DaemonError::describe($exception) ?? $exception->getMessage());
        }
    }
}
