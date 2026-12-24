<?php

namespace Lennoxdotzip\McpConnect;

use App\Contracts\Plugins\HasPluginSettings;
use App\Http\Middleware\RequireTwoFactorAuthentication;
use App\Traits\EnvironmentWriterTrait;
use Filament\Contracts\Plugin;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Panel;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;
use Lennoxdotzip\McpConnect\Access\Settings;
use Lennoxdotzip\McpConnect\Filament\Pages\Authorize;
use Lennoxdotzip\McpConnect\Filament\Pages\Connections;

final class McpConnectPlugin implements HasPluginSettings, Plugin
{
    use EnvironmentWriterTrait;

    public function getId(): string
    {
        return Settings::PLUGIN_ID;
    }

    public function register(Panel $panel): void
    {
        if ($panel->getId() === 'admin') {
            $panel->pages([Connections::class]);
        }

        if ($panel->getId() === 'app') {
            // Behind the panel's own login, including two-factor authentication.
            $panel->authenticatedRoutes(fn () => Route::get(Settings::PATH . '/authorize', Authorize::class)
                ->middleware(RequireTwoFactorAuthentication::class)
                ->name('mcp-connect.authorize'));
        }
    }

    public function boot(Panel $panel): void {}

    /** @return array<string, mixed> */
    public function getSettingsFormData(): array
    {
        return [
            'access' => Settings::openToEveryone() ? 'everyone' : 'roles',
            'read_only' => Settings::readOnly(),
            'access_token_minutes' => Settings::accessTokenMinutes(),
            'idle_days' => Settings::idleDays(),
            'rate_limit' => Settings::rateLimit(),
        ];
    }

    public function getSettingsForm(): array
    {
        return [
            Radio::make('access')
                ->label(self::trans('access.label'))
                ->options(['roles' => self::trans('access.roles'), 'everyone' => self::trans('access.everyone')])
                ->descriptions(['roles' => self::trans('access.roles_help'), 'everyone' => self::trans('access.everyone_help')])
                ->required(),
            Toggle::make('read_only')
                ->label(self::trans('read_only.label'))
                ->helperText(self::trans('read_only.help')),
            TextInput::make('idle_days')
                ->label(self::trans('idle_days.label'))
                ->helperText(self::trans('idle_days.help'))
                ->suffix(self::trans('days'))
                ->integer()
                ->minValue(1)
                ->maxValue(365)
                ->required(),
            TextInput::make('access_token_minutes')
                ->label(self::trans('access_token_minutes.label'))
                ->helperText(self::trans('access_token_minutes.help'))
                ->suffix(self::trans('minutes'))
                ->integer()
                ->minValue(5)
                ->maxValue(1440)
                ->required(),
            TextInput::make('rate_limit')
                ->label(self::trans('rate_limit.label'))
                ->helperText(self::trans('rate_limit.help'))
                ->integer()
                ->minValue(10)
                ->maxValue(6000)
                ->required(),
        ];
    }

    /** @param  array<mixed, mixed>  $data */
    public function saveSettings(array $data): void
    {
        // Some panels manage their .env elsewhere, and since 1.0.1 there is a setting for that.
        if (config('panel.env_read_only') || !is_writable(App::environmentFilePath())) {
            Notification::make()->title(self::trans('not_saved'))->body(self::trans('env_read_only'))->danger()->send();

            return;
        }

        $this->writeToEnvironment([
            'MCP_CONNECT_ACCESS' => ($data['access'] ?? null) === 'everyone' ? 'everyone' : 'roles',
            'MCP_CONNECT_READ_ONLY' => ($data['read_only'] ?? false) ? 'true' : 'false',
            'MCP_CONNECT_IDLE_DAYS' => (string) (int) ($data['idle_days'] ?? 90),
            'MCP_CONNECT_ACCESS_TOKEN_MINUTES' => (string) (int) ($data['access_token_minutes'] ?? 60),
            'MCP_CONNECT_RATE_LIMIT' => (string) (int) ($data['rate_limit'] ?? 180),
        ]);

        Notification::make()->title(self::trans('saved'))->success()->send();
    }

    private static function trans(string $key): string
    {
        return trans('mcp-connect::settings.' . $key);
    }
}
