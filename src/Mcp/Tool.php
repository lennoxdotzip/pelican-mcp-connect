<?php

namespace Lennoxdotzip\McpConnect\Mcp;

use Closure;

final readonly class Tool
{
    /**
     * @param  string  $scope  scope a connection needs, e.g. `files:read`; decides whether the tool is listed
     * @param  array<string, Param>  $params
     * @param  Closure(ToolContext, array<string, mixed>): mixed  $handler
     * @param  bool  $destructive  may delete or interrupt something
     */
    public function __construct(
        public string $name,
        public string $title,
        public string $description,
        public string $scope,
        public array $params,
        public Closure $handler,
        public bool $destructive = false,
    ) {}

    public function isReadOnly(): bool
    {
        return str_ends_with($this->scope, ':read');
    }

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $required = array_keys(array_filter($this->params, fn (Param $param) => $param->required));

        return [
            'name' => $this->name,
            'title' => $this->title,
            'description' => $this->description,
            'inputSchema' => array_filter([
                'type' => 'object',
                'properties' => (object) array_map(fn (Param $param) => $param->schema, $this->params),
                'required' => $required,
                'additionalProperties' => false,
            ], fn (mixed $value) => $value !== []),
            'annotations' => [
                'title' => $this->title,
                'readOnlyHint' => $this->isReadOnly(),
                'destructiveHint' => $this->destructive,
                'openWorldHint' => false,
            ],
        ];
    }

    /**
     * @param  array<array-key, mixed>  $arguments
     *
     * @throws ToolError
     */
    public function call(ToolContext $context, array $arguments): mixed
    {
        $checked = [];

        foreach ($arguments as $name => $value) {
            $param = $this->params[$name] ?? null;

            if ($param === null) {
                throw new ToolError("Unknown argument \"$name\". Known arguments: " . (implode(', ', array_keys($this->params)) ?: 'none') . '.');
            }

            if ($value !== null) {
                $checked[(string) $name] = $param->check((string) $name, $value);
            }
        }

        foreach ($this->params as $name => $param) {
            if ($param->required && !array_key_exists($name, $checked)) {
                throw new ToolError("The argument \"$name\" is missing.");
            }
        }

        return ($this->handler)($context, $checked);
    }
}
