<?php

namespace LennoxDotZip\McpConnect\Filament\Pages;

use App\Enums\TablerIcon;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use LennoxDotZip\McpConnect\Access\Gatekeeper;
use LennoxDotZip\McpConnect\Filament\AccessForm;
use LennoxDotZip\McpConnect\Filament\ProfileTab;
use LennoxDotZip\McpConnect\Models\Connection;

/**
 * All connections of all users, for admins who look after them.
 */
final class Connections extends Page implements HasTable
{
    use InteractsWithTable;

    private const string LANG = 'mcp-connect::admin.';

    protected static string|\BackedEnum|null $navigationIcon = 'tabler-robot';

    protected static ?string $slug = 'mcp-connections';

    public static function canAccess(): bool
    {
        return Gatekeeper::canManageConnections(user());
    }

    public static function getNavigationLabel(): string
    {
        return trans(self::LANG . 'title');
    }

    public static function getNavigationGroup(): string
    {
        return trans('admin/dashboard.advanced');
    }

    public function getTitle(): string
    {
        return trans(self::LANG . 'title');
    }

    public function getSubheading(): string
    {
        return trans(self::LANG . 'description');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Connection::query()->established()->with(['user', 'client']))
            ->defaultSort('last_used_at', 'desc')
            ->columns([
                TextColumn::make('user.username')
                    ->label(trans(self::LANG . 'user'))
                    ->icon(TablerIcon::User)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->label(trans(self::LANG . 'name'))
                    ->description(fn (Connection $connection) => $connection->isPersonalToken() ? trans('mcp-connect::profile.token.badge') : null)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('access')
                    ->label(trans(self::LANG . 'access'))
                    ->state(fn (Connection $connection) => AccessForm::summary($connection))
                    ->description(fn (Connection $connection) => AccessForm::servers($connection))
                    ->wrap(),
                TextColumn::make('last_used_at')
                    ->label(trans(self::LANG . 'last_used'))
                    ->since()
                    ->placeholder(trans('mcp-connect::profile.never_used'))
                    ->description(fn (Connection $connection) => $connection->last_ip)
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label(trans(self::LANG . 'created'))
                    ->since()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                Action::make('disconnect')
                    ->label(trans('mcp-connect::profile.disconnect'))
                    ->tooltip(trans('mcp-connect::profile.disconnect'))
                    ->icon(TablerIcon::PlugConnectedX)
                    ->iconButton()
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(trans('mcp-connect::profile.disconnect_description'))
                    ->action(function (Connection $record) {
                        $actor = user();
                        abort_unless($actor instanceof User && Gatekeeper::canManageConnections($actor), 403);

                        $record->delete();
                        ProfileTab::log('user:mcp.connection-delete', $actor, $record);

                        Notification::make()->title(trans('mcp-connect::profile.disconnected'))->success()->send();
                    }),
            ])
            ->emptyStateIcon(TablerIcon::Robot)
            ->emptyStateHeading(trans(self::LANG . 'empty'));
    }
}
