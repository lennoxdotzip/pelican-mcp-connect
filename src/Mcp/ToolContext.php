<?php

namespace LaGameTV\McpConnect\Mcp;

use App\Models\Server;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use LaGameTV\McpConnect\Access\Scopes;
use LaGameTV\McpConnect\Access\ServerAccess;
use LaGameTV\McpConnect\Access\Settings;
use LaGameTV\McpConnect\Models\Connection;
use LaGameTV\McpConnect\Panel\PanelApi;

/**
 * What a tool works with: the user, the connection's limits and the panel's API.
 */
final readonly class ToolContext
{
    public User $user;

    public Scopes $scopes;

    public function __construct(public Connection $connection, private PanelApi $api)
    {
        $this->user = $connection->user;
        $this->scopes = $connection->effectiveScopes();
    }

    /** @throws ToolError */
    public function requireScope(string $scope): void
    {
        if ($this->scopes->has($scope)) {
            return;
        }

        $reason = match (true) {
            Settings::readOnly() && str_ends_with($scope, ':write') => 'MCP is read-only on this panel.',
            $this->connection->grantedScopes()->has($scope) => "Your role or this connection's server restriction does not allow \"$scope\".",
            default => "This connection was not granted \"$scope\". The user can change that in the panel under Profile > MCP: " . Settings::panelUrl() . '/profile',
        };

        throw new ToolError($reason);
    }

    /**
     * The servers this connection reaches: what the user can open, minus what the connection leaves out.
     *
     * @return Builder<Server>
     */
    public function servers(): Builder
    {
        return match ($this->connection->server_access) {
            ServerAccess::All => $this->user->accessibleServers(),
            ServerAccess::Own => $this->user->directAccessibleServers(),
            ServerAccess::Selected => $this->user->accessibleServers()->whereIn('servers.id', $this->connection->server_ids),
        };
    }

    /** @throws ToolError */
    public function server(string $reference): Server
    {
        $reference = trim($reference);

        $server = $this->servers()
            ->where(fn (Builder $query) => $query->where('servers.uuid', $reference)->orWhere('servers.uuid_short', $reference))
            ->first();

        if ($server instanceof Server) {
            return $server;
        }

        $named = $this->servers()->where('servers.name', $reference)->get();

        if ($named->count() > 1) {
            throw new ToolError("Several servers are called \"$reference\". Use the id: " . $named->pluck('uuid_short')->implode(', '));
        }

        $server = $named->first();

        return $server instanceof Server
            ? $server
            : throw new ToolError("There is no server \"$reference\" that this connection can access. Use list_servers to see them.");
    }

    /**
     * Calls the client API for one server. The panel checks the user's permissions itself.
     *
     * @param  array<string, mixed>  $data  query for GET, otherwise the body
     *
     * @throws ToolError
     */
    public function client(Server $server, string $method, string $path, array $data = []): mixed
    {
        return $this->api->json($method, "/api/client/servers/$server->uuid$path", $method === 'GET' ? $data : [], $method === 'GET' ? [] : $data);
    }

    /**
     * @param  array<string, mixed>  $query
     *
     * @throws ToolError
     */
    public function clientText(Server $server, string $method, string $path, array $query, ?string $content = null): string
    {
        return $this->api->text($method, "/api/client/servers/$server->uuid$path", $query, $content);
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>  $body
     *
     * @throws ToolError
     */
    public function application(string $method, string $path, array $query, array $body): mixed
    {
        return $this->api->json($method, "/api/application$path", $query, $body);
    }
}
