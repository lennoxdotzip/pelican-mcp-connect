<?php

namespace Lennoxdotzip\McpConnect\Mcp;

/**
 * A tool argument: its JSON schema, and the check of what the agent sent.
 */
final readonly class Param
{
    /** @param  array<string, mixed>  $schema */
    private function __construct(public array $schema, public bool $required) {}

    /** The server argument that nearly every tool has. */
    public static function server(): self
    {
        return self::string('Server: its id from list_servers (8 characters), full UUID or exact name.');
    }

    /** @param  list<string>|null  $enum */
    public static function string(string $description, ?array $enum = null): self
    {
        return new self(array_filter(['type' => 'string', 'description' => $description, 'enum' => $enum]), true);
    }

    public static function integer(string $description, ?int $min = null, ?int $max = null): self
    {
        $schema = ['type' => 'integer', 'description' => $description, 'minimum' => $min, 'maximum' => $max];

        return new self(array_filter($schema, fn (mixed $value) => $value !== null), true);
    }

    public static function boolean(string $description): self
    {
        return new self(['type' => 'boolean', 'description' => $description], true);
    }

    public static function strings(string $description): self
    {
        return new self(['type' => 'array', 'description' => $description, 'items' => ['type' => 'string'], 'minItems' => 1], true);
    }

    public static function object(string $description): self
    {
        return new self(['type' => 'object', 'description' => $description, 'additionalProperties' => true], true);
    }

    public function optional(): self
    {
        return new self($this->schema, false);
    }

    /** @throws ToolError */
    public function check(string $name, mixed $value): mixed
    {
        // Some models send numbers and booleans as text.
        if ($this->schema['type'] === 'integer' && (is_string($value) || is_float($value)) && filter_var($value, FILTER_VALIDATE_INT) !== false) {
            $value = (int) $value;
        } elseif ($this->schema['type'] === 'boolean' && ($value === 'true' || $value === 'false')) {
            $value = $value === 'true';
        }

        $valid = match ($this->schema['type']) {
            'string' => is_string($value),
            'integer' => is_int($value),
            'boolean' => is_bool($value),
            'array' => is_array($value) && array_is_list($value) && $value !== [] && array_filter($value, fn (mixed $item) => !is_string($item)) === [],
            default => is_array($value) && ($value === [] || !array_is_list($value)),
        };

        if (!$valid) {
            throw new ToolError("The argument \"$name\" must be " . ($this->schema['type'] === 'array' ? 'a list of strings' : "of type {$this->schema['type']}") . '.');
        }

        if (isset($this->schema['enum']) && !in_array($value, $this->schema['enum'], true)) {
            throw new ToolError("The argument \"$name\" must be one of: " . implode(', ', $this->schema['enum']) . '.');
        }

        if (is_int($value) && ($value < ($this->schema['minimum'] ?? $value) || $value > ($this->schema['maximum'] ?? $value))) {
            throw new ToolError("The argument \"$name\" must be between " . ($this->schema['minimum'] ?? '-∞') . ' and ' . ($this->schema['maximum'] ?? '∞') . '.');
        }

        return $value;
    }
}
