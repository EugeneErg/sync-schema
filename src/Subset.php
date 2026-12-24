<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

use stdClass;

/**
 * Whether every value that one schema allows is allowed by another one too. It knows the keywords that say the most, and
 * of the others only whether they are the same: what cannot be told is told to be a difference.
 *
 * @internal
 */
final class Subset
{
    private const array LOWER = ['minLength' => 1, 'minItems' => 1, 'minProperties' => 1];
    private const array UPPER = ['maxLength' => 1, 'maxItems' => 1, 'maxProperties' => 1];

    /** The keywords that say something of one type of values only. */
    private const array ABOUT = [
        'minLength' => 'string', 'maxLength' => 'string', 'pattern' => 'string', 'format' => 'string',
        'minItems' => 'array', 'maxItems' => 'array', 'items' => 'array', 'uniqueItems' => 'array',
        'minProperties' => 'object', 'maxProperties' => 'object', 'properties' => 'object', 'additionalProperties' => 'object', 'required' => 'object',
        'minimum' => 'number', 'exclusiveMinimum' => 'number', 'maximum' => 'number', 'exclusiveMaximum' => 'number', 'multipleOf' => 'number',
    ];

    /** @var array<string, string> the pairs being compared, for a schema that holds itself */
    private array $inside = [];

    /**
     * @param array<string, JsonSchema> $narrowDefinitions
     * @param array<string, JsonSchema> $wideDefinitions
     */
    public function __construct(private readonly array $narrowDefinitions, private readonly array $wideDefinitions) {}

    /**
     * @param mixed $narrow a schema whose values come
     * @param mixed $wide   the schema they must fit
     *
     * @return list<array{string, string}> where a value may not fit, and why
     */
    public function differences(mixed $narrow, mixed $wide, string $at = ''): array
    {
        $pair = serialize([$narrow, $wide]);

        if (isset($this->inside[$pair])) {
            return [];
        }

        $this->inside[$pair] = $pair;
        $narrow = self::followed($narrow, $this->narrowDefinitions);
        $wide = self::followed($wide, $this->wideDefinitions);
        $differences = match (true) {
            $narrow === false => [],
            $wide === false => [[$at, 'nothing is allowed there now']],
            default => $this->compare($narrow, $wide, $at),
        };
        unset($this->inside[$pair]);

        return $differences;
    }

    /**
     * @param array<array-key, mixed> $narrow
     * @param array<array-key, mixed> $wide
     *
     * @return list<array{string, string}>
     */
    private function compare(array $narrow, array $wide, string $at): array
    {
        $alternatives = $narrow['anyOf'] ?? null;

        if (\is_array($alternatives)) { // each of them may come
            unset($narrow['anyOf']);
            $differences = [];

            foreach ($alternatives as $one) {
                $alternative = self::followed($one, $this->narrowDefinitions);
                $differences = [...$differences, ...$alternative === false ? [] : $this->compare(self::both($alternative, $narrow), $wide, $at)];
            }

            return $differences;
        }

        $differences = [];
        $values = $this->values($narrow);

        foreach ($wide as $keyword => $rule) {
            $own = $narrow[$keyword] ?? null;
            $differences = [...$differences, ...match (true) {
                !$this->isAbout($keyword, $narrow['type'] ?? null) => [],
                $keyword === 'type' => $this->types($narrow, $values, $rule, $at),
                $keyword === 'enum', $keyword === 'const' => $this->enum($values, $this->values($wide) ?? [], $at),
                isset(self::LOWER[$keyword]) => self::told(self::isAtMost($rule, $own), $at, "{$keyword}: ", $own, $rule),
                isset(self::UPPER[$keyword]) => self::told(self::isAtMost($own, $rule), $at, "{$keyword}: ", $own, $rule),
                $keyword === 'minimum', $keyword === 'exclusiveMinimum' => self::told($this->isAbove($narrow, $keyword, $rule), $at, "{$keyword}: ", $own, $rule),
                $keyword === 'maximum', $keyword === 'exclusiveMaximum' => self::told($this->isBelow($narrow, $keyword, $rule), $at, "{$keyword}: ", $own, $rule),
                $keyword === 'items' => $this->differences($narrow['items'] ?? true, $rule, "{$at}/items"),
                $keyword === 'properties' => $this->properties($narrow, self::fields($rule), $at),
                $keyword === 'additionalProperties' => $this->others($narrow, self::fields($wide['properties'] ?? null), $rule, $at),
                $keyword === 'required' => $this->required($narrow, $rule, $at),
                $keyword === 'anyOf' && \is_array($rule) => $this->some($narrow, $rule, $at),
                default => self::told(self::whole($own, $this->narrowDefinitions) === self::whole($rule, $this->wideDefinitions), $at, "{$keyword}: ", $own, $rule),
            }];
        }

        return $differences;
    }

    /** Whether a value of these types may be what the keyword speaks of. */
    private function isAbout(int|string $keyword, mixed $types): bool
    {
        $about = self::ABOUT[$keyword] ?? null;

        return $about === null || $types === null || \in_array($about, (array) $types, true) || ($about === 'number' && \in_array('integer', (array) $types, true));
    }

    /**
     * It must fit one of them; of several types, each by itself.
     *
     * @param array<array-key, mixed> $narrow
     * @param array<array-key, mixed> $alternatives
     *
     * @return list<array{string, string}>
     */
    private function some(array $narrow, array $alternatives, string $at): array
    {
        $strange = [];

        foreach (\is_array($narrow['type'] ?? null) ? $narrow['type'] : [$narrow['type'] ?? null] as $type) {
            $one = (object) ($type === null ? $narrow : [...$narrow, 'type' => $type]);

            foreach ($alternatives as $alternative) {
                if ($this->differences($one, $alternative) === []) {
                    continue 2;
                }
            }

            $strange[] = [$at, 'anyOf: ' . (\is_string($type) ? $type : 'it') . ' fits none of them'];
        }

        return $strange;
    }

    /**
     * @param array<array-key, mixed> $narrow
     * @param null|array<mixed>       $values
     *
     * @return list<array{string, string}>
     */
    private function types(array $narrow, ?array $values, mixed $rule, string $at): array
    {
        $allowed = array_flip(self::texts($rule));
        $own = isset($narrow['type'])
            ? self::texts($narrow['type'])
            : ($values === null ? ['any'] : array_unique(array_map(self::typeOf(...), $values)));
        $strange = array_filter($own, static fn(string $type): bool => !isset($allowed[$type]) && !($type === 'integer' && isset($allowed['number'])));

        return $strange === [] ? [] : [[$at, 'type: ' . implode(', ', $strange) . ' is not among ' . implode(', ', array_keys($allowed))]];
    }

    /**
     * @param null|array<mixed> $values
     * @param array<mixed>      $allowed
     *
     * @return list<array{string, string}>
     */
    private function enum(?array $values, array $allowed, string $at): array
    {
        $texts = array_map(json_encode(...), $allowed);
        $strange = $values === null ? ['any'] : array_diff(array_map(json_encode(...), $values), $texts);

        return $strange === [] ? [] : [[$at, 'enum: ' . implode(', ', $strange) . ' is not among ' . implode(', ', $texts)]];
    }

    /**
     * @param array<array-key, mixed> $narrow
     * @param array<array-key, mixed> $fields
     *
     * @return list<array{string, string}>
     */
    private function properties(array $narrow, array $fields, string $at): array
    {
        $own = self::fields($narrow['properties'] ?? null);
        $differences = [];

        foreach ($fields as $name => $schema) {
            $differences = [...$differences, ...$this->differences($own[$name] ?? $narrow['additionalProperties'] ?? true, $schema, Pointer::to($at, 'properties', $name))];
        }

        return $differences;
    }

    /**
     * The fields that are not named.
     *
     * @param array<array-key, mixed> $narrow
     * @param array<array-key, mixed> $named  by the wide one
     *
     * @return list<array{string, string}>
     */
    private function others(array $narrow, array $named, mixed $rule, string $at): array
    {
        $differences = $this->differences($narrow['additionalProperties'] ?? true, $rule, "{$at}/additionalProperties");

        foreach (array_diff_key(self::fields($narrow['properties'] ?? null), $named) as $name => $schema) {
            $differences = [...$differences, ...$this->differences($schema, $rule, Pointer::to($at, 'properties', $name))];
        }

        return $differences;
    }

    /**
     * @param array<array-key, mixed> $narrow
     *
     * @return list<array{string, string}>
     */
    private function required(array $narrow, mixed $rule, string $at): array
    {
        $differences = [];

        foreach (array_diff(self::texts($rule), self::texts($narrow['required'] ?? [])) as $name) {
            $differences[] = [Pointer::to($at, 'properties', $name), 'it may be left out, and must not be'];
        }

        return $differences;
    }

    /** @param array<array-key, mixed> $narrow */
    private function isAbove(array $narrow, string $keyword, mixed $limit): bool
    {
        [$with, $without] = [$narrow['minimum'] ?? null, $narrow['exclusiveMinimum'] ?? null];

        return self::isAtMost($limit, $without) || ($keyword === 'minimum' ? self::isAtMost($limit, $with) : self::isLess($limit, $with));
    }

    /** @param array<array-key, mixed> $narrow */
    private function isBelow(array $narrow, string $keyword, mixed $limit): bool
    {
        [$with, $without] = [$narrow['maximum'] ?? null, $narrow['exclusiveMaximum'] ?? null];

        return self::isAtMost($without, $limit) || ($keyword === 'maximum' ? self::isAtMost($with, $limit) : self::isLess($with, $limit));
    }

    private static function isAtMost(mixed $one, mixed $another): bool
    {
        return (\is_int($one) || \is_float($one)) && (\is_int($another) || \is_float($another)) && $one <= $another;
    }

    private static function isLess(mixed $one, mixed $another): bool
    {
        return self::isAtMost($one, $another) && !self::isAtMost($another, $one);
    }

    /** @return list<array{string, string}> */
    private static function told(bool $isInside, string $at, string $what, mixed $own, mixed $rule): array
    {
        return $isInside ? [] : [[$at, $what . ($own === null ? 'nothing' : json_encode($own, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . ' is not within ' . json_encode($rule, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]];
    }

    /**
     * @param array<array-key, mixed> $schema
     *
     * @return null|array<mixed> null when there is no list of values
     */
    private function values(array $schema): ?array
    {
        return match (true) {
            \array_key_exists('const', $schema) => [$schema['const']],
            \is_array($schema['enum'] ?? null) => $schema['enum'],
            default => null,
        };
    }

    private static function typeOf(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            \is_bool($value) => 'boolean',
            \is_int($value) => 'integer',
            \is_float($value) => 'number',
            \is_string($value) => 'string',
            \is_array($value) => 'array',
            default => 'object',
        };
    }

    /** @return list<string> the strings of a list, or the only one */
    private static function texts(mixed $value): array
    {
        $texts = [];

        foreach ((array) $value as $text) {
            if (\is_string($text)) {
                $texts[] = $text;
            }
        }

        return $texts;
    }

    /** @return array<array-key, mixed> */
    private static function fields(mixed $object): array
    {
        return $object instanceof stdClass ? get_object_vars($object) : [];
    }

    /**
     * The keywords of a schema without the notes, and those of what its "$ref" leads to.
     *
     * @param array<string, JsonSchema> $definitions
     * @param array<string, string>     $met
     *
     * @return array<array-key, mixed>|false false allows nothing
     */
    private static function followed(mixed $schema, array $definitions, array $met = []): array|false
    {
        if ($schema === false) {
            return false;
        }

        $keywords = array_diff_key(self::fields($schema), Check::NOTES);
        $reference = $keywords['$ref'] ?? null;

        if (!\is_string($reference)) {
            return $keywords;
        }

        unset($keywords['$ref']);
        $target = isset($met[$reference]) ? [] : self::followed(Definitions::find($reference, $definitions)->data ?? true, $definitions, [...$met, $reference => $reference]);

        return $target === false ? false : self::both($keywords, $target);
    }

    /**
     * Two schemas that both hold. A keyword of both cannot be told by one name, so the second is only compared as it is.
     *
     * @param array<array-key, mixed> $one
     * @param array<array-key, mixed> $another
     *
     * @return array<array-key, mixed>
     */
    private static function both(array $one, array $another): array
    {
        foreach ($another as $keyword => $rule) {
            $one[isset($one[$keyword]) && $one[$keyword] !== $rule ? "{$keyword} too" : $keyword] = $rule;
        }

        return $one;
    }

    /**
     * One text for equal schemas: with what the references lead to, and without the notes and the order.
     *
     * @param array<string, JsonSchema> $definitions
     * @param array<string, string>     $met
     */
    private static function whole(mixed $value, array $definitions, array $met = []): string
    {
        if ($value instanceof stdClass && \is_string($reference = $value->{'$ref'} ?? null)) {
            if (isset($met[$reference])) {
                return $reference;
            }

            $met[$reference] = $reference;
            $value = (object) self::followed($value, $definitions);
        }

        if (!\is_array($value) && !$value instanceof stdClass) {
            return serialize($value);
        }

        $isList = \is_array($value);
        $inner = $isList ? $value : array_diff_key(get_object_vars($value), Check::NOTES);
        $texts = array_map(static fn(mixed $one): string => self::whole($one, $definitions, $met), $inner);

        if (!$isList) {
            ksort($texts, SORT_STRING);
        }

        return serialize([$isList, $texts]);
    }
}
