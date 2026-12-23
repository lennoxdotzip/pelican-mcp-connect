<?php

namespace LennoxDotZip\McpConnect\Support;

use App\Models\ActivityLog;
use LennoxDotZip\McpConnect\Models\Connection;

/**
 * Remembers through which connection the current request came, so that the activity log can tell
 * what the user did from what an agent did for them.
 */
final class CurrentConnection
{
    private ?Connection $connection = null;

    public function set(Connection $connection): void
    {
        $this->connection = $connection;
    }

    public function label(ActivityLog $activity): void
    {
        if ($this->connection !== null) {
            $activity->properties = collect($activity->properties)->put('mcp', $this->connection->name);
        }
    }
}
