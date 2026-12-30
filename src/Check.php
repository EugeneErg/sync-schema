<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

use stdClass;

/** Tells what does not agree inside a document. {@see Reader} asks it by itself; ask it for a document you have put together. */
final class Check
{
    /**
     * The keywords that say nothing of the value itself.
     *
     * @internal
     */
    public const array NOTES = ['title' => 1, 'description' => 1, 'default' => 1, 'examples' => 1, 'deprecated' => 1, '$comment' => 1];

    /** @var list<Problem> */
    private array $problems = [];

    private function __construct(private readonly Document $document) {}

    /** @return list<Problem> */
    public static function problems(Document $document): array
    {
        $check = new self($document);
        $check->limits($document->limits);

        foreach ($document->types as $name => $type) {
            $check->type($type, $name);
        }

        foreach ($document->reads as $name => $read) {
            $check->read($read, $name);
        }

        foreach ($document->commands as $name => $command) {
            $check->command($command, $name);
        }

        foreach ($document->definitions as $name => $schema) {
            $check->references($schema->data, Pointer::to('/$defs', $name));
        }

        return $check->problems;
    }

    private function limits(Limits $limits): void
    {
        foreach (['page' => $limits->page, 'commands' => $limits->commands, 'retentionDays' => $limits->retentionDays] as $name => $limit) {
            if ($limit < 1) {
                $this->wrong("/limits/{$name}", 'It must be positive.');
            }
        }
    }

    private function type(Type $type, int|string $name): void
    {
        $at = Pointer::to('/types', $name);
        $this->name($at, $name);
        $this->name("{$at}/key/name", $type->key->name);

        if ($type->version !== null) {
            $this->name("{$at}/version/name", $type->version->name);
            $this->references($type->version->schema->data, "{$at}/version/schema");

            if ($type->version->name === $type->key->name) {
                $this->wrong("{$at}/version/name", 'The key has this name already.');
            }
        }

        foreach ($type->fields as $field => $about) {
            $this->field($type, $field, $about, Pointer::to($at, 'fields', $field));
        }
    }

    private function field(Type $type, int|string $name, Field $field, string $at): void
    {
        $this->name($at, $name);

        if ($name === $type->key->name || $name === $type->version?->name) {
            $this->wrong($at, 'It is told as the key or the version already, which always come.');
        }

        if ($field instanceof ValueField) {
            $this->references($field->schema->data, "{$at}/schema");
        } elseif ($field instanceof OneField) {
            $this->hasType($field->type, "{$at}/one");

            if (($this->document->types[$field->type] ?? null)?->hasLookup === false) {
                $this->wrong("{$at}/one", "Records of \"{$field->type}\" cannot be found by a key.");
            }
        } elseif ($field instanceof ManyField) {
            $this->hasType($field->type, "{$at}/many");
            $this->arguments($field->arguments, $at, false);
        }
    }

    private function read(Read $read, int|string $name): void
    {
        $at = Pointer::to('/reads', $name);
        $this->name($at, $name);
        $this->hasType($read->type, "{$at}/returns");
        $this->arguments($read->arguments, $at, false);

        if ($read->key === null) {
            return;
        }

        $key = $read->arguments->keys[$read->key] ?? null;

        if ($read->gives !== Gives::One || !$key instanceof KeyOf || $key->type !== $read->type) {
            $this->wrong("{$at}/key", "It must be an argument that is the key of \"{$read->type}\", and the read must give one record.");
        }
    }

    private function command(Command $command, int|string $name): void
    {
        $at = Pointer::to('/commands', $name);
        $this->name($at, $name);
        $this->arguments($command->arguments, $at, true);

        if ($command->result !== null) {
            $this->references($command->result->data, "{$at}/result");
        }
    }

    private function arguments(Arguments $arguments, string $at, bool $isCommand): void
    {
        $schema = $arguments->schema?->data;
        $properties = $schema instanceof stdClass && ($schema->type ?? null) === 'object' ? $schema->properties ?? null : null;

        if ($schema !== null) {
            $this->references($schema, "{$at}/args");

            if (!$properties instanceof stdClass) {
                $this->wrong("{$at}/args", 'It must describe an object: "type": "object" and "properties".');
            }
        }

        $properties = $properties instanceof stdClass ? get_object_vars($properties) : [];

        foreach ($arguments->keys as $name => $key) {
            $place = Pointer::to($at, 'keys', $name);
            $this->hasType($key->type, $place . ($key instanceof KeyOf ? '/keyOf' : '/newKey'));
            $this->isName($properties, $name, $place, $key instanceof KeyOf);

            if ($key instanceof NewKey && !$isCommand) {
                $this->wrong($place, 'Only a command creates records.');
            }
        }

        foreach ($arguments->files as $index => $name) {
            $this->isName($properties, $name, "{$at}/files/{$index}", true);

            if (!$isCommand) {
                $this->wrong("{$at}/files/{$index}", 'Only a command takes files.');
            }
        }
    }

    /**
     * The name of a record or of a file: a string and nothing more, for a temporary one may be in its place.
     *
     * @param array<array-key, mixed> $properties
     * @param bool                    $mayBeMany  or null, or a list of them
     */
    private function isName(array $properties, int|string $argument, string $at, bool $mayBeMany): void
    {
        if (!isset($properties[$argument])) {
            $this->wrong($at, "There is no such argument in args: \"{$argument}\".");

            return;
        }

        $schema = self::meant($properties[$argument]);

        if ($schema === ['type' => 'string'] || ($mayBeMany && ($this->isNullable($schema, 'string') || $this->isListOfNames($schema)))) {
            return;
        }

        $this->wrong($at, $mayBeMany
            ? "The argument \"{$argument}\" must be a string, or a list of them, with no other rule: a temporary name may be in its place."
            : "The argument \"{$argument}\" must be a string with no other rule: a temporary name is in its place.");
    }

    /** @param array<array-key, mixed> $schema */
    private function isNullable(array $schema, string $type): bool
    {
        return \in_array($schema, [['type' => [$type, 'null']], ['type' => ['null', $type]]], true);
    }

    /** @param array<array-key, mixed> $schema */
    private function isListOfNames(array $schema): bool
    {
        $items = self::meant($schema['items'] ?? null);
        $isList = ($schema['type'] ?? null) === 'array' || $this->isNullable(['type' => $schema['type'] ?? null], 'array');

        return $isList && $items === ['type' => 'string']; // how many there may be is a rule of the list, and not of the names
    }

    /** @return array<array-key, mixed> the schema without the notes */
    private static function meant(mixed $schema): array
    {
        return $schema instanceof stdClass ? array_diff_key(get_object_vars($schema), self::NOTES) : [];
    }

    /** Every "$ref" must lead to a schema of the document. */
    private function references(mixed $schema, string $at): void
    {
        $inner = $schema instanceof stdClass ? get_object_vars($schema) : $schema;

        if (!\is_array($inner)) {
            return;
        }

        $reference = $schema instanceof stdClass ? $inner['$ref'] ?? null : null;

        if (\is_string($reference) && Definitions::find($reference, $this->document->definitions) === null) {
            $this->wrong(Pointer::to($at, '$ref'), "There is no such schema: \"{$reference}\". It must be \"#/\$defs/\" and a name.");
        }

        foreach ($inner as $name => $value) {
            $this->references($value, Pointer::to($at, $name));
        }
    }

    private function hasType(string $type, string $at): void
    {
        if (!isset($this->document->types[$type])) {
            $this->wrong($at, "There is no such type: \"{$type}\".");
        }
    }

    private function name(string $at, int|string $name): void
    {
        if (preg_match('/^[A-Za-z_]\w*$/D', (string) $name) !== 1) {
            $this->wrong($at, "\"{$name}\" must be named with letters, digits and _, and not begin with a digit.");
        }
    }

    private function wrong(string $at, string $message): void
    {
        $this->problems[] = new Problem($at, $message);
    }
}
