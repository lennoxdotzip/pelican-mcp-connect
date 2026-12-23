<?php

namespace Lennoxdotzip\McpConnect\Tools;

use Lennoxdotzip\McpConnect\Mcp\ToolError;

final class Path
{
    /**
     * An id as part of an API address. Anything that could lead to another address is refused.
     *
     * @throws ToolError
     */
    public static function segment(string|int $id): string
    {
        return preg_match('/^[A-Za-z0-9-]{1,64}$/D', (string) $id) ? (string) $id : throw new ToolError("\"$id\" is not a valid id.");
    }
}
