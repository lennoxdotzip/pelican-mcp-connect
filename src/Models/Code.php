<?php

namespace LennoxDotZip\McpConnect\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An authorization code. Kept for a while after use, to notice when one is used twice.
 *
 * @property int $id
 * @property string $hash
 * @property int $client_id
 * @property int $connection_id
 * @property string $redirect_uri
 * @property string $code_challenge
 * @property Carbon $expires_at
 * @property ?Carbon $used_at
 */
final class Code extends Model
{
    protected $table = 'mcp_connect_codes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }
}
