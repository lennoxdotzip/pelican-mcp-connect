<?php

namespace LennoxDotZip\McpConnect\Panel;

use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Throwable;

/**
 * Finds out what a node said. The panel hides it behind "an unexpected error", but an agent has to
 * know whether a file is missing or the node is down.
 */
final class DaemonError
{
    public static function describe(?Throwable $exception): ?string
    {
        for (; $exception !== null; $exception = $exception->getPrevious()) {
            if ($exception instanceof FileNotFoundException) {
                return 'The file does not exist.';
            }

            if ($exception instanceof ConnectionException) {
                return 'The node of this server does not answer.';
            }

            if ($exception instanceof RequestException) {
                $message = $exception->response->json('error');

                return 'The node answered: ' . (is_string($message) ? $message : 'error ' . $exception->response->status());
            }
        }

        return null;
    }
}
