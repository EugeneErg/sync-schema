<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

use stdClass;

/**
 * A JSON Schema 2020-12, as it is: this package looks into it only to follow "$ref" and to compare two of them.
 *
 *     JsonSchema::of(['type' => 'string', 'maxLength' => 200])
 */
final readonly class JsonSchema
{
    /** The keywords that hold schemas by names. */
    private const array MAPS = ['properties' => 1, 'patternProperties' => 1, '$defs' => 1, 'dependentSchemas' => 1];

    /** @param bool|stdClass $data as json_decode() gives it: objects are objects */
    public function __construct(public bool|stdClass $data) {}

    /** @param array<string, mixed>|bool $data with arrays in place of objects */
    public static function of(array|bool $data): self
    {
        return new self(\is_bool($data) ? $data : self::object($data));
    }

    /** @param array<mixed> $schema */
    private static function object(array $schema): stdClass
    {
        $object = new stdClass();

        foreach ($schema as $keyword => $value) {
            $object->{$keyword} = \is_array($value) && isset(self::MAPS[$keyword])
                ? (object) array_map(static fn(mixed $inner): mixed => \is_array($inner) ? self::object($inner) : $inner, $value)
                : self::value($value);
        }

        return $object;
    }

    private static function value(mixed $value): mixed
    {
        return match (true) {
            !\is_array($value) => $value,
            array_is_list($value) => array_map(self::value(...), $value),
            default => self::object($value),
        };
    }
}
