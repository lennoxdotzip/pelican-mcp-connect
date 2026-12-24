<?php

namespace Lennoxdotzip\McpConnect\Filament;

use App\Enums\TablerIcon;
use App\Filament\Components\Tables\Columns\DateTimeColumn;
use App\Models\ActivityLog;
use App\Models\ActivityLogSubject;
use App\Models\Server;
use App\Models\User;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\PaginationMode;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Tables\TableComponent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Lennoxdotzip\McpConnect\Access\Gatekeeper;
use Lennoxdotzip\McpConnect\Support\CurrentConnection;

/**
 * What the agents of the signed-in user did, on all servers. The panel itself only has a log for
 * each server, and one of everything for admins.
 */
final class AgentActivity extends TableComponent
{
    private const string LANG = 'mcp-connect::activity.';

    private const string AGENT = 'properties->' . CurrentConnection::PROPERTY;

    public function mount(): void
    {
        abort_unless(Gatekeeper::canUse(user()), 403);
    }

    /** Access can be taken away while the page is open. */
    public function hydrate(): void
    {
        $this->mount();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => self::activity()->with('subjects.subject'))
            ->queryStringIdentifier('agents')
            ->defaultSort('timestamp', 'desc')
            ->paginated([10, 25, 50])
            ->paginationMode(PaginationMode::Simple)
            ->columns([
                TextColumn::make('event')
                    ->label(trans('server/activity.event'))
                    ->html()
                    ->wrap()
                    ->description(fn (string $state) => $state)
                    ->formatStateUsing(fn (ActivityLog $activityLog) => $activityLog->getLabel()),
                TextColumn::make('agent')
                    ->label(trans(self::LANG . 'agent'))
                    ->icon(TablerIcon::Robot)
                    ->state(fn (ActivityLog $activityLog) => $activityLog->properties->get(CurrentConnection::PROPERTY))
                    ->grow(false),
                TextColumn::make('server')
                    ->label(trans(self::LANG . 'server'))
                    ->state(fn (ActivityLog $activityLog) => self::server($activityLog)?->name)
                    ->placeholder('–')
                    ->grow(false),
                DateTimeColumn::make('timestamp')
                    ->label(trans('server/activity.timestamp'))
                    ->since()
                    ->sortable()
                    ->grow(false),
            ])
            ->filters([
                SelectFilter::make('agent')
                    ->label(trans(self::LANG . 'agent'))
                    // From the log, so that agents that are not connected any more can be chosen too.
                    ->options(fn () => self::activity()->select(self::AGENT . ' as agent')->distinct()->toBase()->pluck('agent', 'agent')->sort()->all())
                    ->query(fn (Builder $query, array $data) => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $query) => $query->where(self::AGENT, $data['value']),
                    )),
            ])
            ->emptyStateIcon(TablerIcon::Robot)
            ->emptyStateHeading(trans(self::LANG . 'empty'));
    }

    public function render(): string
    {
        return '<div>{{ $this->table }}</div>';
    }

    private static function activity(): Builder
    {
        $user = user();
        abort_unless($user instanceof User, 403);

        $serverType = (new Server())->getMorphClass();

        return ActivityLog::query()
            ->whereMorphedTo('actor', $user)
            ->whereNotNull(self::AGENT)
            ->whereNotIn('activity_logs.event', ActivityLog::DISABLED_EVENTS)
            // Nothing about servers the user has no access to any more. Deleted ones stay.
            ->whereNotExists(fn (QueryBuilder $query) => $query
                ->from('activity_log_subjects as server_subjects')
                ->join('servers as subject_servers', 'subject_servers.id', '=', 'server_subjects.subject_id')
                ->whereColumn('server_subjects.activity_log_id', 'activity_logs.id')
                ->where('server_subjects.subject_type', $serverType)
                ->whereNotIn('subject_servers.id', $user->accessibleServers()->pluck('servers.id')));
    }

    private static function server(ActivityLog $activityLog): ?Server
    {
        $server = $activityLog->subjects
            ->map(fn (ActivityLogSubject $subject) => $subject->subject)
            ->first(fn ($subject) => $subject instanceof Server);

        return $server instanceof Server ? $server : null;
    }
}
