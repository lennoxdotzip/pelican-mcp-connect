<?php

namespace LennoxDotZip\McpConnect\Access;

/**
 * A set of scopes such as `files:read`. The write scope of an area always includes reading it.
 */
final readonly class Scopes
{
    /** @param  list<string>  $scopes */
    private function __construct(public array $scopes) {}

    /** Drops everything that is not a known scope. */
    public static function from(mixed $scopes): self
    {
        if (is_string($scopes)) {
            $scopes = preg_split('/\s+/', $scopes, flags: PREG_SPLIT_NO_EMPTY) ?: [];
        }

        $scopes = is_array($scopes) ? $scopes : [];
        $result = [];

        foreach (Area::cases() as $area) {
            $write = in_array($area->write(), $scopes, true);

            if ($write || in_array($area->read(), $scopes, true)) {
                $result[] = $area->read();
            }

            if ($write) {
                $result[] = $area->write();
            }
        }

        return new self($result);
    }

    /**
     * @param  array<array-key, mixed>  $levels  area => none|read|write, as used by the forms
     */
    public static function fromLevels(array $levels): self
    {
        $scopes = [];
        foreach (Area::cases() as $area) {
            $level = $levels[$area->value] ?? null;
            if ($level === 'read' || $level === 'write') {
                $scopes[] = $area->value . ':' . $level;
            }
        }

        return self::from($scopes);
    }

    public static function all(): self
    {
        return self::from(array_map(fn (Area $area) => $area->write(), Area::cases()));
    }

    /** Look at everything, change nothing. */
    public static function presetRead(): self
    {
        return self::from(array_map(
            fn (Area $area) => $area->read(),
            array_filter(Area::cases(), fn (Area $area) => $area !== Area::Admin),
        ));
    }

    /** Run the servers, without handing out access to others and without the admin area. */
    public static function presetManage(): self
    {
        return self::from(array_map(
            fn (Area $area) => $area === Area::Users ? $area->read() : $area->write(),
            array_filter(Area::cases(), fn (Area $area) => $area !== Area::Admin),
        ));
    }

    public function has(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }

    public function intersect(self $other): self
    {
        return self::from(array_intersect($this->scopes, $other->scopes));
    }

    public function without(Area $area): self
    {
        return self::from(array_diff($this->scopes, [$area->read(), $area->write()]));
    }

    public function withoutWrites(): self
    {
        return self::from(array_filter($this->scopes, fn (string $scope) => str_ends_with($scope, ':read')));
    }

    public function isEmpty(): bool
    {
        return $this->scopes === [];
    }

    public function equals(self $other): bool
    {
        return $this->scopes === $other->scopes;
    }

    /** @return array<string, string> area => none|read|write */
    public function levels(): array
    {
        $levels = [];
        foreach (Area::cases() as $area) {
            $levels[$area->value] = match (true) {
                $this->has($area->write()) => 'write',
                $this->has($area->read()) => 'read',
                default => 'none',
            };
        }

        return $levels;
    }

    public function toString(): string
    {
        return implode(' ', $this->scopes);
    }
}
