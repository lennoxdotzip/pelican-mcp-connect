<?php

namespace LennoxDotZip\McpConnect\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Only the hash of a token is stored.
 *
 * @property int $id
 * @property int $connection_id
 * @property string $type
 * @property string $hash
 * @property ?Carbon $expires_at
 * @property ?Carbon $used_at
 * @property ?Connection $connection
 */
final class Token extends Model
{
    public const string ACCESS = 'access';

    public const string REFRESH = 'refresh';

    public const string PERSONAL = 'personal';

    protected $table = 'mcp_connect_tokens';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Connection, $this> */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(Connection::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
