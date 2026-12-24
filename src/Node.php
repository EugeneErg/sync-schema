<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

use ArrayObject;
use Closure;
use stdClass;

/**
 * A place in the JSON being read. It gives what is there by its type, and notes what is wrong, so that all of it is told
 * at once.
 *
 * @internal
 */
final readonly class Node
{
    /**
     * @param ArrayObject<string, Problem> $problems of the whole document, each of them once
     * @param mixed                        $value    null when there is nothing
     */
    public function __construct(private ArrayObject $problems, private string $pointer, private mixed $value) {}

    public function at(string $name): self
    {
        return new self($this->problems, Pointer::to($this->pointer, $name), $this->fields()[$name] ?? null);
    }

    public function isThere(): bool
    {
        return $this->value !== null;
    }

    public function text(): string
    {
        if ($this->value === null) {
            $this->wrong('There must be a string.');
        }

        return $this->textOrNull() ?? '';
    }

    public function textOrNull(): ?string
    {
        if ($this->value === null || \is_string($this->value)) {
            return $this->value;
        }

        $this->wrong('It must be a string.');

        return null;
    }

    public function flag(bool $default = false): bool
    {
        if ($this->value === null || \is_bool($this->value)) {
            return $this->value ?? $default;
        }

        $this->wrong('It must be true or false.');

        return $default;
    }

    public function number(int $default): int
    {
        if ($this->value === null || \is_int($this->value)) {
            return $this->value ?? $default;
        }

        $this->wrong('It must be an integer.');

        return $default;
    }

    public function schema(): JsonSchema
    {
        if (\is_bool($this->value) || $this->value instanceof stdClass) {
            return new JsonSchema($this->value);
        }

        $this->wrong('There must be a JSON Schema: an object, true or false.');

        return new JsonSchema(new stdClass());
    }

    /** @return list<string> */
    public function texts(): array
    {
        $texts = [];

        foreach (\is_array($this->value) ? $this->value : [$this->value] as $text) {
            if (\is_string($text) && \is_array($this->value)) {
                $texts[] = $text;
            } elseif ($this->value !== null) {
                $this->wrong('It must be a list of strings.');
            }
        }

        return $texts;
    }

    /**
     * @template T
     *
     * @param Closure(self): T $read
     *
     * @return array<string, T> by the names; nothing when there is nothing
     */
    public function all(Closure $read): array
    {
        $all = [];

        foreach (array_keys($this->fields()) as $name) {
            $name = (string) $name;
            $all[$name] = $read($this->at($name));
        }

        return $all;
    }

    public function wrong(string $message): void
    {
        $this->problems["{$this->pointer} {$message}"] = new Problem($this->pointer, $message);
    }

    /** @return array<array-key, mixed> */
    private function fields(): array
    {
        if ($this->value !== null && !$this->value instanceof stdClass) {
            $this->wrong('It must be an object.');
        }

        return $this->value instanceof stdClass ? get_object_vars($this->value) : [];
    }
}
