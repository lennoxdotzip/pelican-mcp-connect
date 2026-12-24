<?php

namespace Lennoxdotzip\McpConnect\Filament;

use App\Enums\TablerIcon;
use App\Enums\TabPosition;
use App\Facades\Activity;
use App\Filament\Pages\Auth\EditProfile;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Lennoxdotzip\McpConnect\Access\Gatekeeper;
use Lennoxdotzip\McpConnect\Access\Scopes;
use Lennoxdotzip\McpConnect\Access\Settings;
use Lennoxdotzip\McpConnect\Models\Connection;
use Lennoxdotzip\McpConnect\OAuth\TokenService;

/**
 * "MCP" on the profile page: how to connect an agent, what is connected, and what each may do.
 *
 * The profile page is one form that is saved to the user. Everything here acts right away
 * instead, and no field is part of what gets saved.
 */
final class ProfileTab
{
    private const string CONNECTIONS = 'mcp_connections';

    private const string SHOW_TOKEN = 'exclude_mcp_show_token';

    private const string LANG = 'mcp-connect::profile.';

    /** Throws if the panel does not offer custom profile tabs any more; the provider logs that. */
    public static function register(): void
    {
        EditProfile::registerCustomTabs(TabPosition::After, self::make());
    }

    private static function make(): Tab
    {
        // Closures, because the tab is created before translations and the user are available.
        return Tab::make('mcp')
            ->label(fn () => trans(self::LANG . 'tab'))
            ->icon('tabler-robot')
            ->visible(fn () => Gatekeeper::canUse(user()) && !config('panel.demo'))
            ->schema(fn () => user() === null ? [] : [
                self::connectSection(),
                self::connectionsSection(user()),
                self::activitySection(),
            ]);
    }

    private static function connectSection(): Section
    {
        $endpoint = Settings::endpoint();

        return Section::make(trans(self::LANG . 'connect.heading'))
            ->description(trans(self::LANG . 'connect.description'))
            ->icon(TablerIcon::PlugConnected)
            ->inlineLabel(false)
            ->collapsible()
            ->schema([
                Callout::make(trans(self::LANG . 'connect.read_only'))
                    ->info()
                    ->visible(Settings::readOnly()),
                TextInput::make('mcp_endpoint')
                    ->label(trans(self::LANG . 'connect.endpoint'))
                    ->helperText(trans(self::LANG . 'connect.endpoint_help'))
                    ->formatStateUsing(fn () => $endpoint)
                    ->readOnly()
                    ->dehydrated(false)
                    ->hintCopy(), // @phpstan-ignore method.notFound (macro of the panel)
                TextInput::make('mcp_command')
                    ->label('Claude Code')
                    ->helperText(trans(self::LANG . 'connect.command_help'))
                    ->formatStateUsing(fn () => "claude mcp add --transport http --scope user pelican $endpoint")
                    ->readOnly()
                    ->dehydrated(false)
                    ->hintCopy(), // @phpstan-ignore method.notFound (macro of the panel)
            ]);
    }

    private static function connectionsSection(User $user): Section
    {
        return Section::make(trans(self::LANG . 'connections.heading'))
            ->description(trans(self::LANG . 'connections.description'))
            ->icon(TablerIcon::Robot)
            ->inlineLabel(false)
            ->collapsible()
            ->headerActions([self::createTokenAction($user)])
            ->registerActions([self::showTokenAction()])
            ->schema([
                Repeater::make(self::CONNECTIONS)
                    ->hiddenLabel()
                    ->inlineLabel(false)
                    ->addable(false)
                    ->reorderable(false)
                    ->dehydrated(false)
                    ->afterStateHydrated(fn (Repeater $component) => $component->state(self::state($user)))
                    ->visible(fn (Get $get) => filled($get(self::CONNECTIONS)))
                    ->grid(['default' => 1, 'xl' => 2])
                    ->itemLabel(fn (array $state) => self::itemLabel($state))
                    ->extraItemActions([self::editAction($user)])
                    ->deleteAction(fn (Action $action) => self::configureDisconnectAction($action, $user))
                    ->schema([
                        TextEntry::make('meta')
                            ->hiddenLabel()
                            ->inlineLabel(false)
                            ->state(fn (Get $get) => self::meta($get)),
                    ]),
                TextEntry::make('mcp_no_connections')
                    ->hiddenLabel()
                    ->inlineLabel(false)
                    ->color('gray')
                    ->state(trans(self::LANG . 'connections.empty'))
                    ->visible(fn (Get $get) => blank($get(self::CONNECTIONS))),
            ]);
    }

    private static function activitySection(): Section
    {
        return Section::make(trans('mcp-connect::activity.heading'))
            ->description(trans('mcp-connect::activity.description'))
            ->icon(TablerIcon::History)
            ->inlineLabel(false)
            ->collapsible()
            ->schema([Livewire::make(AgentActivity::class)]);
    }

    private static function createTokenAction(User $user): Action
    {
        return Action::make('exclude_mcp_create_token')
            ->label(trans(self::LANG . 'token.create'))
            ->icon(TablerIcon::Key)
            ->visible(fn () => Gatekeeper::canCreateTokens(user()))
            ->modalHeading(trans(self::LANG . 'token.create'))
            ->modalDescription(trans(self::LANG . 'token.description'))
            ->modalWidth(Width::TwoExtraLarge)
            ->modalSubmitActionLabel(trans(self::LANG . 'token.submit'))
            ->fillForm(fn () => ['expires_in' => '90', ...AccessForm::state($user, Scopes::presetManage())])
            ->schema(fn () => [
                TextInput::make('name')
                    ->label(trans(self::LANG . 'name'))
                    ->placeholder(trans(self::LANG . 'token.name_placeholder'))
                    ->maxLength(60)
                    ->required(),
                Select::make('expires_in')
                    ->label(trans(self::LANG . 'token.expires'))
                    ->options(collect(['30', '90', '365', 'never'])->mapWithKeys(fn (string $key) => [$key => trans(self::LANG . "token.expires_options.$key")])->all())
                    ->selectablePlaceholder(false)
                    ->required(),
                ...AccessForm::schema($user),
            ])
            ->action(function (array $data, Section $component, EditProfile $livewire, TokenService $tokens) use ($user) {
                abort_unless(Gatekeeper::canCreateTokens($user), 403);

                $token = DB::transaction(function () use ($data, $user, $tokens) {
                    $days = (int) $data['expires_in'];
                    $connection = Connection::query()->create([
                        'user_id' => $user->id,
                        'name' => $data['name'],
                        'expires_at' => $days > 0 ? now()->addDays($days) : null,
                        ...AccessForm::result($user, $data),
                    ]);
                    self::log('user:mcp.token-create', $user, $connection);

                    return $tokens->createPersonalToken($connection);
                });

                self::refresh($livewire, $user);

                $livewire->replaceMountedAction(self::SHOW_TOKEN, ['token' => $token], ['schemaComponent' => $component->getKey()]);
            });
    }

    /**
     * The token exists in readable form only once, so this dialog closes by its button and nothing else.
     */
    private static function showTokenAction(): Action
    {
        return Action::make(self::SHOW_TOKEN)
            ->modalIcon(TablerIcon::Key)
            ->modalHeading(trans(self::LANG . 'token.created'))
            ->modalDescription(trans(self::LANG . 'token.created_help'))
            ->modalWidth(Width::ExtraLarge)
            ->closeModalByClickingAway(false)
            ->closeModalByEscaping(false)
            ->modalCloseButton(false)
            ->modalAutofocus(false)
            ->modalCancelAction(false)
            ->modalSubmitActionLabel(trans(self::LANG . 'token.done'))
            ->fillForm(fn (array $arguments) => ['token' => $arguments['token'] ?? null])
            ->schema([
                TextInput::make('token')
                    ->label(trans(self::LANG . 'token.badge'))
                    ->password()
                    ->revealable()
                    ->copyable()
                    ->readOnly()
                    // Not a password of this website, so browsers should not offer to save it.
                    ->autocomplete('off')
                    ->extraInputAttributes(['data-1p-ignore' => true, 'data-lpignore' => 'true', 'data-bwignore' => true]),
            ])
            ->action(fn () => null);
    }

    private static function editAction(User $user): Action
    {
        return Action::make('edit')
            ->iconButton()
            ->icon(TablerIcon::Pencil)
            ->color('gray')
            ->tooltip(trans(self::LANG . 'edit'))
            ->modalHeading(trans(self::LANG . 'edit'))
            ->modalDescription(trans(self::LANG . 'edit_description'))
            ->modalWidth(Width::TwoExtraLarge)
            ->fillForm(function (array $arguments, Repeater $component) use ($user) {
                $connection = self::find($user, $arguments, $component);

                return $connection === null ? [] : [
                    'name' => $connection->name,
                    ...AccessForm::state($user, $connection->grantedScopes(), $connection->server_access, $connection->server_ids),
                ];
            })
            ->schema(fn () => [
                TextInput::make('name')
                    ->label(trans(self::LANG . 'name'))
                    ->maxLength(60)
                    ->required(),
                ...AccessForm::schema($user),
            ])
            ->action(function (array $data, array $arguments, Repeater $component, EditProfile $livewire) use ($user) {
                $connection = self::find($user, $arguments, $component);

                if ($connection === null || !Gatekeeper::canUse($user)) {
                    return;
                }

                $connection->update(['name' => $data['name'], ...AccessForm::result($user, $data)]);
                self::log('user:mcp.connection-update', $user, $connection);
                self::refresh($livewire, $user);

                Notification::make()->title(trans(self::LANG . 'saved'))->success()->send();
            });
    }

    private static function configureDisconnectAction(Action $action, User $user): Action
    {
        return $action
            ->icon(TablerIcon::PlugConnectedX)
            ->tooltip(trans(self::LANG . 'disconnect'))
            ->requiresConfirmation()
            ->modalIcon(TablerIcon::PlugConnectedX)
            ->modalHeading(trans(self::LANG . 'disconnect'))
            ->modalDescription(trans(self::LANG . 'disconnect_description'))
            ->modalSubmitActionLabel(trans(self::LANG . 'disconnect'))
            ->action(function (array $arguments, Repeater $component, EditProfile $livewire) use ($user) {
                $connection = self::find($user, $arguments, $component);

                if ($connection !== null) {
                    $connection->delete();
                    self::log('user:mcp.connection-delete', $user, $connection);
                }

                self::refresh($livewire, $user);

                Notification::make()->title(trans(self::LANG . 'disconnected'))->success()->send();
            });
    }

    /** @param  array<string, mixed>  $arguments */
    private static function find(User $user, array $arguments, Repeater $component): ?Connection
    {
        $id = $component->getRawState()[$arguments['item'] ?? '']['id'] ?? null;

        return Connection::query()->where('user_id', $user->id)->whereKey($id)->first();
    }

    private static function refresh(EditProfile $livewire, User $user): void
    {
        $livewire->data[self::CONNECTIONS] = self::state($user);
    }

    public static function log(string $event, User $user, Connection $connection): void
    {
        Activity::event($event)
            ->actor($user)
            ->subject($user)
            ->property(['name' => $connection->name, 'scopes' => $connection->grantedScopes()->toString()])
            ->log();
    }

    /** @return array<string, array<string, mixed>> */
    private static function state(User $user): array
    {
        $timezone = $user->timezone ?? config('app.timezone');

        return Connection::query()
            ->established()
            ->with(['client', 'user'])
            ->where('user_id', $user->id)
            ->orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->get()
            ->mapWithKeys(fn (Connection $connection) => ["connection-$connection->id" => [
                'id' => $connection->id,
                'name' => $connection->name,
                'is_token' => $connection->isPersonalToken(),
                'access' => AccessForm::summary($connection),
                'servers' => AccessForm::servers($connection),
                'last_used' => $connection->last_used_at === null
                    ? trans(self::LANG . 'never_used')
                    : trans(self::LANG . 'last_used', ['time' => $connection->last_used_at->diffForHumans()]),
                'last_used_full' => $connection->last_used_at?->timezone($timezone)->format('M j, Y g:ia'),
                'ip' => $connection->last_ip,
                'user_agent' => $connection->user_agent,
                'created' => trans(self::LANG . 'connected', ['time' => $connection->created_at?->diffForHumans() ?? '']),
                'expires' => $connection->expires_at === null ? null : trans(self::LANG . 'expires', ['time' => $connection->expires_at->diffForHumans()]),
            ]])
            ->all();
    }

    /** @param  array<string, mixed>  $state */
    private static function itemLabel(array $state): HtmlString
    {
        $isToken = (bool) ($state['is_token'] ?? false);

        $badge = $isToken
            ? Blade::render('<x-filament::badge color="gray" size="sm">{{ $label }}</x-filament::badge>', ['label' => trans(self::LANG . 'token.badge')])
            : '';

        return new HtmlString(
            '<span class="flex items-center gap-2 min-w-0">'
            . self::icon($isToken ? TablerIcon::Key : TablerIcon::Robot, 'h-5 w-5 shrink-0 text-gray-500 dark:text-gray-400')
            . '<span class="truncate">' . e($state['name'] ?? '') . '</span>'
            . $badge
            . '</span>'
        );
    }

    /** One wrapping line of details, as for the signed-in devices of the panel. */
    private static function meta(Get $get): HtmlString
    {
        $parts = array_filter([
            [TablerIcon::ShieldCheck, $get('access'), null],
            [TablerIcon::Server, $get('servers'), null],
            [TablerIcon::Clock, $get('last_used'), $get('last_used_full')],
            [TablerIcon::World, $get('ip'), $get('user_agent')],
            [TablerIcon::PlugConnected, $get('created'), null],
            [TablerIcon::CalendarOff, $get('expires'), null],
        ], fn (array $part) => filled($part[1]));

        $html = array_map(fn (array $part) => sprintf(
            '<span class="inline-flex items-center gap-1 min-w-0 break-all"%s>%s<span>%s</span></span>',
            $part[2] ? ' title="' . e($part[2]) . '"' : '',
            self::icon($part[0], 'h-4 w-4 shrink-0'),
            e($part[1]),
        ), $parts);

        return new HtmlString('<span class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-gray-500 dark:text-gray-400">' . implode('', $html) . '</span>');
    }

    private static function icon(BackedEnum $icon, string $class): string
    {
        return svg((string) $icon->value, $class)->toHtml();
    }
}
