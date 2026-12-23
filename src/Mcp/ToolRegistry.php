<?php

namespace LennoxDotZip\McpConnect\Mcp;

use LennoxDotZip\McpConnect\Access\Scopes;
use LennoxDotZip\McpConnect\McpTools;
use LennoxDotZip\McpConnect\Tools\AdminTools;
use LennoxDotZip\McpConnect\Tools\BackupTools;
use LennoxDotZip\McpConnect\Tools\ConsoleTools;
use LennoxDotZip\McpConnect\Tools\DatabaseTools;
use LennoxDotZip\McpConnect\Tools\FileTools;
use LennoxDotZip\McpConnect\Tools\NetworkTools;
use LennoxDotZip\McpConnect\Tools\ScheduleTools;
use LennoxDotZip\McpConnect\Tools\ServerTools;
use LennoxDotZip\McpConnect\Tools\SettingsTools;
use LennoxDotZip\McpConnect\Tools\UserTools;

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
