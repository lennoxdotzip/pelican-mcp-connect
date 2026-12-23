<?php

namespace Lennoxdotzip\McpExample;

use Filament\Contracts\Plugin;
use Filament\Panel;

final class McpExamplePlugin implements Plugin
{
    public function getId(): string
    {
        return 'mcp-example';
    }

    public function register(Panel $panel): void {}

    public function boot(Panel $panel): void {}
}
