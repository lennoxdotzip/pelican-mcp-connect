<?php

namespace Lennoxdotzip\McpConnect\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Lennoxdotzip\McpConnect\Access\Area;
use Lennoxdotzip\McpConnect\Access\Gatekeeper;
use Lennoxdotzip\McpConnect\Access\Scopes;
use Lennoxdotzip\McpConnect\Access\ServerAccess;
use Lennoxdotzip\McpConnect\Access\Settings;

/**
 * An application that is signed in to a user's account, or a personal token (without a client).
 *
 * @property int $id
 * @property int $user_id
 * @property ?int $client_id
 * @property string $name
 * @property list<string> $scopes
 * @property ServerAccess $server_access
 * @property list<int> $server_ids
 * @property ?string $user_agent
 * @property ?string $last_ip
 * @property ?Carbon $last_used_at
 * @property ?Carbon $expires_at
 * @property ?Carbon $created_at
 * @property User $user
 * @property ?Client $client
 */
final class Connection extends Model
{
    protected $table = 'mcp_connect_connections';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'server_access' => ServerAccess::class,
            'server_ids' => 'array',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return HasMany<Token, $this> */
    public function tokens(): HasMany
    {
        return $this->hasMany(Token::class);
    }

    /**
     * Leaves out sign-ins that were approved but never finished by the application.
     *
     * @param  Builder<self>  $query
     */
    public function scopeEstablished(Builder $query): void
    {
        $query->whereHas('tokens')->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /**
     * The applications that are signed in somewhere, for a subquery.
     *
     * @return Builder<self>
     */
    public static function clientIds(): Builder
    {
        return self::query()->whereNotNull('client_id')->select('client_id');
    }

    public function isPersonalToken(): bool
    {
        return $this->client_id === null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function grantedScopes(): Scopes
    {
        return Scopes::from($this->scopes);
    }

    /** What the connection may do right now, given the user's role and the panel's settings. */
    public function effectiveScopes(): Scopes
    {
        $scopes = $this->grantedScopes()->intersect(Gatekeeper::grantable($this->user));

        // Admin tools reach every server of the panel, which contradicts a restricted connection.
        if ($this->server_access !== ServerAccess::All) {
            $scopes = $scopes->without(Area::Admin);
        }

        return Settings::readOnly() ? $scopes->withoutWrites() : $scopes;
    }
}
