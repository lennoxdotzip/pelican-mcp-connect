<?php

namespace LaGameTV\McpConnect\Mcp;

use LaGameTV\McpConnect\Access\Scopes;
use LaGameTV\McpConnect\McpTools;
use LaGameTV\McpConnect\Tools\AdminTools;
use LaGameTV\McpConnect\Tools\BackupTools;
use LaGameTV\McpConnect\Tools\ConsoleTools;
use LaGameTV\McpConnect\Tools\DatabaseTools;
use LaGameTV\McpConnect\Tools\FileTools;
use LaGameTV\McpConnect\Tools\NetworkTools;
use LaGameTV\McpConnect\Tools\ScheduleTools;
use LaGameTV\McpConnect\Tools\ServerTools;
use LaGameTV\McpConnect\Tools\SettingsTools;
use LaGameTV\McpConnect\Tools\UserTools;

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
