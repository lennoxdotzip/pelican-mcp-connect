<?php

namespace Lennoxdotzip\McpConnect\Access;

use App\Enums\TablerIcon;

/**
 * The areas a connection can be granted. Each one has a read and a write scope.
 */
enum Area: string
{
    case Servers = 'servers';
    case Console = 'console';
    case Files = 'files';
    case Backups = 'backups';
    case Databases = 'databases';
    case Schedules = 'schedules';
    case Network = 'network';
    case Settings = 'settings';
    case Users = 'users';
    case Admin = 'admin';

    public function read(): string
    {
        return $this->value . ':read';
    }

    public function write(): string
    {
        return $this->value . ':write';
    }

    public function label(): string
    {
        return trans('mcp-connect::access.areas.' . $this->value . '.label');
    }

    public function description(): string
    {
        return trans('mcp-connect::access.areas.' . $this->value . '.description');
    }

    public function icon(): TablerIcon
    {
        return match ($this) {
            self::Servers => TablerIcon::BrandDocker,
            self::Console => TablerIcon::Terminal2,
            self::Files => TablerIcon::Files,
            self::Backups => TablerIcon::FileZip,
            self::Databases => TablerIcon::Database,
            self::Schedules => TablerIcon::Clock,
            self::Network => TablerIcon::Network,
            self::Settings => TablerIcon::Settings,
            self::Users => TablerIcon::Users,
            self::Admin => TablerIcon::ShieldLock,
        };
    }
}
