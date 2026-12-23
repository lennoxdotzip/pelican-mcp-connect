<?php

namespace LennoxDotZip\McpConnect\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use LennoxDotZip\McpConnect\Access\Settings;
use LennoxDotZip\McpConnect\Models\Client;
use LennoxDotZip\McpConnect\Models\Code;
use LennoxDotZip\McpConnect\Models\Connection;
use LennoxDotZip\McpConnect\Models\Token;

final class PruneCommand extends Command
{
    protected $signature = 'mcp-connect:prune';

    protected $description = 'Removes expired MCP tokens, sign-ins and applications.';

    public function handle(): int
    {
        Token::query()->where('expires_at', '<', now())->delete();
        Code::query()->where('expires_at', '<', now()->subDay())->delete();

        // Personal tokens that ran out, and sign-ins that were not finished or not used for long.
        $connections = Connection::query()
            ->where('created_at', '<', now()->subDay())
            ->where(fn (Builder $query) => $query->where('expires_at', '<', now())->orWhereDoesntHave('tokens'))
            ->delete();

        // Applications remember their registration, so it is kept longer than the last sign-in.
        $clients = Client::query()
            ->where(fn (Builder $query) => $query->whereNull('last_used_at')->orWhere('last_used_at', '<', now()->subDays(Settings::idleDays() + 90)))
            ->whereNotIn('id', Connection::query()->whereNotNull('client_id')->select('client_id'))
            ->delete();

        $this->info("Removed $connections connections and $clients applications.");

        return self::SUCCESS;
    }
}
