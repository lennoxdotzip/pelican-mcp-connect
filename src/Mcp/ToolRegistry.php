<?php

namespace Lennoxdotzip\McpConnect\Mcp;

use Lennoxdotzip\McpConnect\Access\Scopes;
use Lennoxdotzip\McpConnect\McpTools;
use Lennoxdotzip\McpConnect\Tools\AdminTools;
use Lennoxdotzip\McpConnect\Tools\BackupTools;
use Lennoxdotzip\McpConnect\Tools\ConsoleTools;
use Lennoxdotzip\McpConnect\Tools\DatabaseTools;
use Lennoxdotzip\McpConnect\Tools\FileTools;
use Lennoxdotzip\McpConnect\Tools\NetworkTools;
use Lennoxdotzip\McpConnect\Tools\ScheduleTools;
use Lennoxdotzip\McpConnect\Tools\ServerTools;
use Lennoxdotzip\McpConnect\Tools\SettingsTools;
use Lennoxdotzip\McpConnect\Tools\UserTools;

final class ToolRegistry
{
    /** @var array<string, Tool>|null */
    private ?array $tools = null;

    /** @return array<string, Tool> */
    public function all(): array
    {
        if ($this->tools !== null) {
            return $this->tools;
        }

        $this->tools = [];

        $tools = [
            ...ServerTools::tools(),
            ...ConsoleTools::tools(),
            ...FileTools::tools(),
            ...BackupTools::tools(),
            ...DatabaseTools::tools(),
            ...ScheduleTools::tools(),
            ...NetworkTools::tools(),
            ...SettingsTools::tools(),
            ...UserTools::tools(),
            ...AdminTools::tools(),
        ];

        foreach ($tools as $tool) {
            $this->tools[$tool->name] = $tool;
        }

        // Never replace a tool of this plugin: agents and users rely on what it does.
        foreach (McpTools::collect() as $tool) {
            $this->tools[$tool->name] ??= $tool;
        }

        return $this->tools;
    }

    /** @return list<Tool> */
    public function allowedBy(Scopes $scopes): array
    {
        return array_values(array_filter($this->all(), fn (Tool $tool) => $scopes->has($tool->scope)));
    }
}
