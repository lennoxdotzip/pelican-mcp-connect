<?php

namespace Lennoxdotzip\McpConnect;

use Closure;
use Lennoxdotzip\McpConnect\Access\Area;
use Lennoxdotzip\McpConnect\Mcp\Tool;
use Throwable;

/**
 * Lets other plugins offer their own tools to agents:
 *
 *     $this->app->booted(function () {
 *         if (class_exists(McpTools::class)) {
 *             McpTools::register('my-plugin', fn () => [new Tool(…)]);
 *         }
 *     });
 *
 * The tools only exist while that plugin is enabled. They follow the same rules as the built-in
 * ones: the scope of a tool decides which connections see it. See docs/extending.md.
 */
final class McpTools
{
    /** @var array<string, Closure(): iterable<Tool>> */
    private static array $sources = [];

    /**
     * @param  string  $plugin  id of the plugin; registering again replaces its tools
     * @param  Closure(): iterable<Tool>  $tools  only called when an agent asks for tools
     */
    public static function register(string $plugin, Closure $tools): void
    {
        self::$sources[$plugin] = $tools;
    }

    /**
     * A plugin with a mistake loses its tools, but must not take the others down.
     *
     * @return list<Tool>
     */
    public static function collect(): array
    {
        $result = [];

        foreach (self::$sources as $plugin => $source) {
            try {
                foreach ($source() as $tool) {
                    if (self::isValid($tool)) {
                        $result[] = $tool;
                    } else {
                        logger()->warning("[mcp-connect] A tool of the plugin \"$plugin\" has an invalid name or scope: $tool->name");
                    }
                }
            } catch (Throwable $exception) {
                logger()->error("[mcp-connect] The tools of the plugin \"$plugin\" could not be loaded: " . $exception->getMessage());
            }
        }

        return $result;
    }

    /** A tool with an unknown scope could never be granted, so its author should hear about it. */
    private static function isValid(Tool $tool): bool
    {
        [$area, $level] = array_pad(explode(':', $tool->scope, 2), 2, '');

        return preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $tool->name) === 1
            && Area::tryFrom($area) !== null
            && in_array($level, ['read', 'write'], true);
    }
}
