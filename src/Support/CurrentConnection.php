<?php

namespace Lennoxdotzip\McpConnect\Support;

use App\Models\ActivityLog;
use Lennoxdotzip\McpConnect\Models\Connection;

/**
 * Remembers through which connection the current request came, so that the activity log can tell
 * what the user did from what an agent did for them.
 */
final class CurrentConnection
{
    public const string PROPERTY = 'mcp';

    private ?Connection $connection = null;

    public function set(Connection $connection): void
    {
        $this->connection = $connection;
    }

    public function label(ActivityLog $activity): void
    {
        if ($this->connection !== null) {
            // Tools that do not go through the panel's API have no signed-in user, which would show as "System".
            if ($activity->actor_id === null) {
                $activity->actor()->associate($this->connection->user);
            }

            $activity->properties = collect($activity->properties)->put(self::PROPERTY, $this->connection->name);
        }
    }
}
