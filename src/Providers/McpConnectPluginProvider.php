<?php

namespace Lennoxdotzip\McpConnect\Providers;

use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\FileLoader;
use Lennoxdotzip\McpConnect\Access\Gatekeeper;
use Lennoxdotzip\McpConnect\Console\Commands\PruneCommand;
use Lennoxdotzip\McpConnect\Filament\ActivityTables;
use Lennoxdotzip\McpConnect\Filament\AgentActivity;
use Lennoxdotzip\McpConnect\Filament\Pages\Authorize;
use Lennoxdotzip\McpConnect\Filament\ProfileTab;
use Lennoxdotzip\McpConnect\Integrations\ResourcePackTools;
use Lennoxdotzip\McpConnect\McpTools;
use Lennoxdotzip\McpConnect\Models\Connection;
use Lennoxdotzip\McpConnect\Support\CurrentConnection;
use Livewire\Livewire;
use Throwable;

final class McpConnectPluginProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CurrentConnection::class);

        // An exception here would make the panel disable the plugin, or not start at all.
        self::attempt('add the role permissions', function () {
            Role::registerCustomPermissions([Gatekeeper::MODEL => Gatekeeper::PERMISSIONS]);
            Role::registerCustomModelIcon(Gatekeeper::MODEL, 'tabler-robot');
        });

        self::attempt('add the profile tab', ProfileTab::register(...));
        self::attempt('extend the activity logs', ActivityTables::register(...));
    }

    public function boot(): void
    {
        self::attempt('start', function () {
            Livewire::component('mcp-connect-authorize', Authorize::class);
            Livewire::component('mcp-connect-agent-activity', AgentActivity::class);

            // First, so that the other plugin can replace these with its own tools one day.
            McpTools::register(ResourcePackTools::PLUGIN, ResourcePackTools::tools(...));

            // Texts of the plugin's events for the activity log of the panel.
            $loader = $this->app->make('translator')->getLoader();
            if ($loader instanceof FileLoader) {
                $loader->addPath(dirname(__DIR__, 2) . '/resources/lang');
            }

            ActivityLog::creating(function (ActivityLog $activity) {
                $this->app->make(CurrentConnection::class)->label($activity);
            });

            // A new password signs out every other device, so it ends browser sign-ins of agents too.
            // Personal tokens stay, like API keys do.
            User::updated(function (User $user) {
                if ($user->wasChanged('password')) {
                    Connection::query()->where('user_id', $user->id)->whereNotNull('client_id')->delete();
                }
            });

            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->command(PruneCommand::class)->daily()->withoutOverlapping();
            });
        });
    }

    private static function attempt(string $task, callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable $exception) {
            try {
                logger()->error("[mcp-connect] Could not $task: " . $exception->getMessage());
            } catch (Throwable) {
            }
        }
    }
}
