<?php

/**
 * Fills a fresh panel for the end-to-end tests. Runs inside the panel's container.
 * Prints the ids the tests need as JSON.
 */

use App\Models\Allocation;
use App\Models\Egg;
use App\Models\Node;
use App\Models\Plugin;
use App\Models\Role;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use App\Services\Helpers\PluginService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Start over, so that the tests can run again on the same panel.
Schema::disableForeignKeyConstraints();
foreach (['mcp_connect_clients', 'mcp_connect_connections', 'activity_logs', 'subusers', 'schedules', 'backups', 'allocations', 'servers', 'egg_variables', 'eggs', 'nodes', 'users'] as $table) {
    // PostgreSQL has no switch for foreign keys, but truncates with everything that refers to it.
    DB::getDriverName() === 'pgsql' ? DB::table($table)->truncate() : DB::table($table)->delete();
}
Schema::enableForeignKeyConstraints();
Role::query()->where('name', 'MCP')->delete();
Cache::flush();

// A test turns it off for a moment.
app(PluginService::class)->enablePlugin(Plugin::query()->findOrFail('minecraft-resourcepack-provider'));

$user = fn (string $name): User => User::query()->create([
    'uuid' => Str::uuid()->toString(),
    'username' => $name,
    'email' => "$name@example.com",
    'password' => Hash::make('password-for-tests'),
    'language' => 'en',
    'timezone' => 'UTC',
]);

$role = function (string $name, array $permissions): Role {
    $role = Role::query()->create(['name' => $name, 'guard_name' => 'web']);
    $role->syncPermissions(array_map(fn (string $permission) => Permission::findOrCreate($permission, 'web'), $permissions));

    return $role;
};

$root = $user('root');
$root->syncRoles(Role::getRootAdmin());
$member = $user('member');
$member->syncRoles($role('MCP', ['use mcp', 'createTokens mcp']));
$user('outsider');

$node = Node::query()->create([
    'name' => 'Test node',
    'fqdn' => 'host.docker.internal',
    'scheme' => 'http',
    'daemon_listen' => (int) $argv[1],
    'daemon_connect' => (int) $argv[1],
    'daemon_sftp' => 2022,
    'daemon_base' => '/var/lib/pelican/volumes',
    'memory' => 0,
    'disk' => 0,
    'cpu' => 0,
    'daemon_token_id' => Str::random(16),
    'daemon_token' => Str::random(64),
    'upload_size' => 256,
]);

$egg = Egg::query()->create([
    'uuid' => Str::uuid()->toString(),
    'name' => 'Paper',
    'author' => 'test@example.com',
    'tags' => ['minecraft'],
    'docker_images' => ['Java 21' => 'ghcr.io/pelican-eggs/yolks:java_21'],
    'startup_commands' => ['Default' => 'java -jar server.jar'],
    'config_stop' => 'stop',
    'config_startup' => '{}',
    'config_logs' => '{}',
    'config_files' => '{}',
]);
$egg->variables()->create([
    'name' => 'Version',
    'description' => '',
    'env_variable' => 'MINECRAFT_VERSION',
    'default_value' => 'latest',
    'user_viewable' => true,
    'user_editable' => true,
    'rules' => ['required', 'string', 'max:20'],
]);

$server = function (string $name, User $owner, int $port) use ($node, $egg): Server {
    $allocation = Allocation::query()->create(['node_id' => $node->id, 'ip' => '10.0.0.1', 'port' => $port]);
    $uuid = Str::uuid()->toString();
    $server = Server::query()->create([
        'uuid' => $uuid,
        'uuid_short' => substr($uuid, 0, 8),
        'name' => $name,
        'description' => '',
        'owner_id' => $owner->id,
        'node_id' => $node->id,
        'allocation_id' => $allocation->id,
        'egg_id' => $egg->id,
        'memory' => 1024,
        'swap' => 0,
        'disk' => 1024,
        'io' => 500,
        'cpu' => 100,
        'startup' => 'java -jar server.jar',
        'image' => array_values($egg->docker_images)[0],
        'skip_scripts' => false,
        'database_limit' => 2,
        'allocation_limit' => 2,
        'backup_limit' => 2,
        'status' => null,
        'installed_at' => now(),
    ]);
    $allocation->update(['server_id' => $server->id]);

    return $server;
};

$lobby = $server('Lobby', $member, 25565);
$survival = $server('Survival', $member, 25566);
$foreign = $server('Foreign', $root, 25567);
$shared = $server('Shared', $root, 25568);
Subuser::query()->create(['user_id' => $member->id, 'server_id' => $shared->id, 'permissions' => ['websocket.connect', 'file.read']]);

echo json_encode([
    'lobby' => $lobby->uuid_short,
    'lobbyId' => $lobby->id,
    'survival' => $survival->uuid_short,
    'foreign' => $foreign->uuid_short,
    'shared' => $shared->uuid_short,
    'node' => $node->id,
    'memberId' => $member->id,
    'uuids' => [$lobby->uuid, $survival->uuid, $foreign->uuid, $shared->uuid],
    'tokenId' => $node->daemon_token_id,
]);
