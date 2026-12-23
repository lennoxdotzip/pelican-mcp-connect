<?php

namespace LaGameTV\McpConnect\Filament;

use App\Enums\TablerIcon;
use App\Models\Server;
use App\Models\User;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use LaGameTV\McpConnect\Access\Area;
use LaGameTV\McpConnect\Access\Gatekeeper;
use LaGameTV\McpConnect\Access\Scopes;
use LaGameTV\McpConnect\Access\ServerAccess;
use LaGameTV\McpConnect\Models\Connection;

/**
 * "What may it do, and on which servers?" The same questions on the consent page, for a new
 * token and when a connection is changed later.
 */
final class AccessForm
{
    private const string LANG = 'mcp-connect::access.';

    /** @return list<Component> */
    public static function schema(User $user): array
    {
        $grantable = Gatekeeper::grantable($user);
        $areas = array_filter(Area::cases(), fn (Area $area) => $grantable->has($area->read()));

        $access = [ServerAccess::All, ...($user->can('viewAny', Server::class) ? [ServerAccess::Own] : []), ServerAccess::Selected];
        $texts = fn (string $key): array => collect($access)
            ->mapWithKeys(fn (ServerAccess $case) => [$case->value => trans(self::LANG . "servers.$case->value.$key")])
            ->all();

        return [
            Radio::make('preset')
                ->label(trans(self::LANG . 'preset'))
                ->options(collect(['read', 'manage', 'all', 'custom'])->mapWithKeys(fn (string $preset) => [$preset => trans(self::LANG . "presets.$preset.label")])->all())
                ->descriptions(collect(['read', 'manage', 'all', 'custom'])->mapWithKeys(fn (string $preset) => [$preset => trans(self::LANG . "presets.$preset.description")])->all())
                ->required()
                ->live()
                // Fine-tuning starts from what was chosen before.
                ->afterStateUpdated(fn (Set $set, ?string $state) => $state === 'custom' || $state === null ? null : $set('levels', self::preset($state, $grantable)->levels())),
            Group::make(array_values(array_map(fn (Area $area) => ToggleButtons::make($area->value)
                ->label($area->label())
                ->helperText($area->description())
                ->options(['none' => trans(self::LANG . 'levels.none'), 'read' => trans(self::LANG . 'levels.read'), 'write' => trans(self::LANG . 'levels.write')])
                ->icons(['none' => TablerIcon::Ban, 'read' => TablerIcon::Eye, 'write' => TablerIcon::Pencil])
                ->colors(['none' => 'gray', 'read' => 'info', 'write' => 'warning'])
                ->grouped()
                ->required(), $areas)))
                ->columns(['default' => 1, 'md' => 2])
                ->statePath('levels')
                ->visible(fn (Get $get) => $get('preset') === 'custom'),
            Radio::make('server_access')
                ->label(trans(self::LANG . 'servers.label'))
                ->options($texts('label'))
                ->descriptions($texts('description'))
                ->required()
                ->live(),
            Select::make('server_ids')
                ->label(trans(self::LANG . 'servers.pick'))
                ->multiple()
                ->searchable()
                ->options(fn () => $user->accessibleServers()->orderBy('servers.name')->pluck('servers.name', 'servers.id')->all())
                ->required()
                ->visible(fn (Get $get) => $get('server_access') === ServerAccess::Selected->value),
            Callout::make(trans(self::LANG . 'admin_needs_all'))
                ->warning()
                ->visible(fn (Get $get) => $grantable->has(Area::Admin->read())
                    && $get('server_access') !== ServerAccess::All->value
                    && ($get('preset') === 'all' || ($get('preset') === 'custom' && $get('levels.admin') !== 'none'))),
        ];
    }

    /**
     * @param  list<int>  $serverIds
     * @return array<string, mixed>
     */
    public static function state(User $user, Scopes $scopes, ServerAccess $access = ServerAccess::All, array $serverIds = []): array
    {
        return [
            'preset' => self::presetOf($scopes, Gatekeeper::grantable($user)),
            'levels' => $scopes->levels(),
            'server_access' => $access->value,
            'server_ids' => $serverIds,
        ];
    }

    /**
     * Turns the form into columns of a connection. Never trusts it with more than the user has.
     *
     * @param  array<array-key, mixed>  $data
     * @return array{scopes: list<string>, server_access: ServerAccess, server_ids: list<int>}
     */
    public static function result(User $user, array $data): array
    {
        $grantable = Gatekeeper::grantable($user);
        $preset = is_string($data['preset'] ?? null) ? $data['preset'] : 'custom';
        $levels = is_array($data['levels'] ?? null) ? $data['levels'] : [];
        $scopes = $preset === 'custom' ? Scopes::fromLevels($levels)->intersect($grantable) : self::preset($preset, $grantable);

        // An unknown value must not end up as access to everything.
        $access = ServerAccess::tryFrom((string) ($data['server_access'] ?? '')) ?? ServerAccess::Selected;
        $ids = is_array($data['server_ids'] ?? null) ? $data['server_ids'] : [];

        return [
            'scopes' => $scopes->scopes,
            'server_access' => $access,
            'server_ids' => $access !== ServerAccess::Selected ? [] : $user->accessibleServers()
                ->whereIn('servers.id', $ids)
                ->pluck('servers.id')
                ->map(fn (mixed $id) => (int) $id)
                ->unique()
                ->values()
                ->all(),
        ];
    }

    /** "Manage · 3 servers" */
    public static function summary(Connection $connection): string
    {
        $scopes = $connection->grantedScopes();
        $preset = self::presetOf($scopes, Gatekeeper::grantable($connection->user));

        $access = $preset !== 'custom'
            ? trans(self::LANG . "presets.$preset.label")
            : (implode(', ', array_map(
                fn (Area $area) => $area->label() . ($scopes->has($area->write()) ? '' : ' (' . trans(self::LANG . 'levels.read') . ')'),
                array_filter(Area::cases(), fn (Area $area) => $scopes->has($area->read())),
            )) ?: trans(self::LANG . 'nothing'));

        return $access;
    }

    public static function servers(Connection $connection): string
    {
        return $connection->server_access === ServerAccess::Selected
            ? trans_choice(self::LANG . 'servers.count', count($connection->server_ids))
            : trans(self::LANG . "servers.{$connection->server_access->value}.label");
    }

    private static function preset(string $preset, Scopes $grantable): Scopes
    {
        return match ($preset) {
            'read' => Scopes::presetRead(),
            'manage' => Scopes::presetManage(),
            'all' => $grantable,
            default => Scopes::from([]),
        };
    }

    private static function presetOf(Scopes $scopes, Scopes $grantable): string
    {
        foreach (['read', 'manage', 'all'] as $preset) {
            if ($scopes->equals(self::preset($preset, $grantable))) {
                return $preset;
            }
        }

        return 'custom';
    }
}
