<?php

namespace Lennoxdotzip\McpConnect\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $identifier
 * @property string $name
 * @property list<string> $redirect_uris
 * @property ?Carbon $fetched_at
 * @property ?Carbon $last_used_at
 */
final class Client extends Model
{
    protected $table = 'mcp_connect_clients';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'redirect_uris' => 'array',
            'fetched_at' => 'datetime',
            'last_used_at' => 'datetime',
        ];
    }

    /**
     * Registered, but nobody ever signed in with it.
     *
     * @return Builder<self>
     */
    public static function unused(): Builder
    {
        return self::query()->whereNull('last_used_at')->whereNotIn('id', Connection::clientIds());
    }

    /** Described by a document on the client's own domain, so the domain is known to be its own. */
    public function isVerifiedByDomain(): bool
    {
        return str_starts_with($this->identifier, 'https://');
    }
}
