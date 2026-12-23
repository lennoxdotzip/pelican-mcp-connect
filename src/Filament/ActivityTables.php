<?php

namespace Lennoxdotzip\McpConnect\Filament;

use App\Enums\TablerIcon;
use App\Filament\Admin\Resources\Activities\ActivityResource as AdminActivityResource;
use App\Filament\Server\Resources\Activities\ActivityResource as ServerActivityResource;
use App\Models\ActivityLog;
use Filament\Support\Enums\IconPosition;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Lennoxdotzip\McpConnect\Support\CurrentConnection;

/**
 * Shows in the panel's activity logs, of a server and of the whole panel, what an agent did.
 */
final class ActivityTables
{
    private const string COLUMN = 'properties->' . CurrentConnection::PROPERTY;

    public static function register(): void
    {
        ServerActivityResource::modifyTable(self::extend(...));
        AdminActivityResource::modifyTable(self::extend(...));
    }

    private static function extend(Table $table): Table
    {
        $user = $table->getColumn('user');

        // A robot next to the name of the user. The panel shows the IP address on hover, so that stays.
        if ($user instanceof TextColumn) {
            $user
                ->icon(fn (ActivityLog $activityLog) => self::agent($activityLog) === null ? null : TablerIcon::Robot)
                ->iconPosition(IconPosition::After)
                ->tooltip(fn (ActivityLog $activityLog) => implode(' · ', array_filter([
                    self::agent($activityLog) === null ? null : trans('mcp-connect::activity.tooltip', ['name' => self::agent($activityLog)]),
                    $activityLog->getIp(),
                ])));
        }

        return $table
            ->pushFilters([
                TernaryFilter::make('mcp')
                    ->label('MCP')
                    ->placeholder(trans('mcp-connect::activity.all'))
                    ->trueLabel(trans('mcp-connect::activity.only'))
                    ->falseLabel(trans('mcp-connect::activity.without'))
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull(self::COLUMN),
                        false: fn (Builder $query) => $query->whereNull(self::COLUMN),
                    ),
            ]);
    }

    private static function agent(ActivityLog $activityLog): ?string
    {
        $name = $activityLog->properties->get(CurrentConnection::PROPERTY);

        return is_string($name) ? $name : null;
    }
}
