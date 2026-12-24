<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

use Closure;
use JsonException;
use LogicException;
use stdClass;

/** The document as JSON: the same document is always the same text, whatever the order it was put together in. */
final class Writer
{
    // The closures are not self::type(...): when an exception goes through such ones, PHP 8.3.6 reads freed memory.

    /** @throws JsonException */
    public static function write(Document $document): string
    {
        return json_encode(array_filter([
            'protocol' => $document->protocol,
            'types' => self::all($document->types, static fn(Type $type): array => self::type($type)),
            'reads' => self::all($document->reads, self::read(...)),
            'commands' => self::all($document->commands, self::command(...)),
            'limits' => ['page' => $document->limits->page, 'commands' => $document->limits->commands, 'retentionDays' => $document->limits->retentionDays],
            '$defs' => $document->definitions === [] ? null : self::all($document->definitions, static fn(JsonSchema $schema): bool|stdClass => $schema->data),
        ], static fn(mixed $value): bool => $value !== null), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION) . "\n";
    }

    /** @return array<string, mixed> */
    private static function type(Type $type): array
    {
        $written = self::told([
            'description' => $type->description,
            'deprecated' => $type->isDeprecated,
            'key' => ['name' => $type->key->name, 'type' => $type->key->type->value],
            'version' => $type->version === null ? null : ['name' => $type->version->name, 'schema' => $type->version->schema->data],
            'fields' => self::all($type->fields, static fn(Field $field): array => self::field($field)),
        ]);

        return $type->hasLookup ? $written : [...$written, 'lookup' => false];
    }

    /** @return array<string, mixed> */
    private static function field(Field $field): array
    {
        $kind = match (true) {
            $field instanceof ValueField => ['schema' => $field->schema],
            $field instanceof OneField => ['one' => $field->type],
            $field instanceof ManyField => ['many' => $field->type, 'paged' => $field->isPaged, ...self::arguments($field->arguments)],
            default => throw new LogicException($field::class . ' is no field of the standard.'),
        };

        return self::told([
            ...$kind,
            'hidden' => $field->isHidden,
            'description' => $field->description,
            'deprecated' => $field->isDeprecated,
        ]);
    }

    /** @return array<string, mixed> */
    private static function read(Read $read): array
    {
        return self::told([
            'description' => $read->description,
            'deprecated' => $read->isDeprecated,
            'returns' => $read->type,
            'list' => $read->gives !== Gives::One,
            'paged' => $read->gives === Gives::Page,
            ...self::arguments($read->arguments),
            'key' => $read->key,
        ]);
    }

    /** @return array<string, mixed>|stdClass */
    private static function command(Command $command): array|stdClass
    {
        $written = self::told([
            'description' => $command->description,
            'deprecated' => $command->isDeprecated,
            ...self::arguments($command->arguments),
            'result' => $command->result,
            'anyVersion' => $command->anyVersion,
            'replaceable' => $command->isReplaceable,
            'rejects' => $command->rejections === [] ? null : self::all($command->rejections, static fn(string $meaning): string => $meaning),
        ]);

        return $written === [] ? new stdClass() : $written; // PHP would write a list
    }

    /** @return array<string, mixed> */
    private static function arguments(Arguments $arguments): array
    {
        return [
            'args' => $arguments->schema,
            'keys' => $arguments->keys === [] ? null : self::all($arguments->keys, static fn(KeyOf|NewKey $key): array => self::told($key instanceof KeyOf
                ? ['keyOf' => $key->type, 'reference' => $key->isReference]
                : ['newKey' => $key->type, 'fromClient' => $key->isFromClient])),
            'files' => $arguments->files === [] ? null : $arguments->files,
        ];
    }

    /**
     * What is null or false is not written: a reader takes it so.
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private static function told(array $values): array
    {
        $told = [];

        foreach ($values as $name => $value) {
            if ($value instanceof JsonSchema) {
                $told[$name] = $value->data;
            } elseif ($value !== null && $value !== false) {
                $told[$name] = $value;
            }
        }

        return $told;
    }

    /**
     * @template T
     *
     * @param array<string, T>  $all
     * @param Closure(T): mixed $write
     */
    private static function all(array $all, Closure $write): stdClass
    {
        ksort($all, SORT_STRING);

        return (object) array_map($write, $all);
    }
}
