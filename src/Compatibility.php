<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

use Closure;
use stdClass;

/**
 * Tells what of a new version of a server breaks a front made for the old one: it asks for what is gone, gets what it is
 * not ready for, or sends what is no longer taken.
 */
final class Compatibility
{
    /** @var list<Problem> */
    private array $breaks = [];

    private function __construct(private readonly Subset $taken, private readonly Subset $given) {}

    /** @return list<Problem> by the places in the old document */
    public static function breaks(Document $old, Document $new): array
    {
        $compatibility = new self(
            new Subset($old->definitions, $new->definitions), // what the old front sends must fit the new server
            new Subset($new->definitions, $old->definitions), // what the new server gives must fit the old front
        );

        if ($old->protocol !== $new->protocol) {
            $compatibility->broken('/protocol', "It was {$old->protocol} and is {$new->protocol}.");
        }

        foreach (['commands' => [$old->limits->commands, $new->limits->commands], 'retentionDays' => [$old->limits->retentionDays, $new->limits->retentionDays]] as $name => [$was, $is]) {
            if ($is < $was) {
                $compatibility->broken("/limits/{$name}", "It was {$was} and is {$is}.");
            }
        }

        $compatibility->each($old->types, $new->types, '/types', $compatibility->type(...));
        $compatibility->each($old->reads, $new->reads, '/reads', $compatibility->read(...));
        $compatibility->each($old->commands, $new->commands, '/commands', $compatibility->command(...));

        return $compatibility->breaks;
    }

    private function type(Type $old, Type $new, string $at): void
    {
        if ($old->key->name !== $new->key->name || $old->key->type !== $new->key->type) {
            $this->broken("{$at}/key", 'It is another key.');
        }

        if ($old->hasLookup && !$new->hasLookup) {
            $this->broken("{$at}/lookup", 'Its records can no longer be found by a key.');
        }

        if ($old->version !== null && $old->version->name !== $new->version?->name) {
            $this->broken("{$at}/version", 'It is gone.');
        } elseif ($old->version !== null && $new->version !== null) {
            $this->given($old->version->schema, $new->version->schema, "{$at}/version/schema");
        }

        $this->each($old->fields, $new->fields, "{$at}/fields", $this->field(...));
    }

    private function field(Field $old, Field $new, string $at): void
    {
        if (!$old->isHidden && $new->isHidden) {
            $this->broken($at, 'It may be hidden now.');
        }

        if ($old instanceof ValueField && $new instanceof ValueField) {
            $this->given($old->schema, $new->schema, "{$at}/schema");
        } elseif ($old instanceof ManyField && $new instanceof ManyField && $old->type === $new->type && $old->isPaged === $new->isPaged) {
            $this->arguments($old->arguments, $new->arguments, $at);
        } elseif (!$old instanceof OneField || !$new instanceof OneField || $old->type !== $new->type) {
            $this->broken($at, 'It is of another kind: a value, one record, a list and pages are selected in different ways.');
        }
    }

    private function read(Read $old, Read $new, string $at): void
    {
        if ($old->type !== $new->type || $old->gives !== $new->gives) {
            $this->broken($at, 'It gives something else.');
        }

        $this->arguments($old->arguments, $new->arguments, $at);
    }

    private function command(Command $old, Command $new, string $at): void
    {
        $this->arguments($old->arguments, $new->arguments, $at);

        if ($old->isReplaceable && !$new->isReplaceable) {
            $this->broken("{$at}/replaceable", 'Commands that were not sent would still be replaced, and lost.');
        }

        if ($old->result !== null) {
            $this->given($old->result, $new->result ?? JsonSchema::of(['type' => 'null']), "{$at}/result");
        }
    }

    private function arguments(Arguments $old, Arguments $new, string $at): void
    {
        $none = JsonSchema::of(['type' => 'object', 'additionalProperties' => false]);

        foreach ($this->taken->differences(($old->schema ?? $none)->data, ($new->schema ?? $none)->data) as [$place, $why]) {
            $this->broken("{$at}/args{$place}", "What was taken is not: {$why}.");
        }

        foreach ($old->keys as $name => $key) {
            $now = $new->keys[$name] ?? null;
            $isSame = $key instanceof KeyOf
                ? $now instanceof KeyOf && $now->type === $key->type && ($now->isReference || !$key->isReference)
                : $now instanceof NewKey && $now->type === $key->type && $now->isFromClient === $key->isFromClient;

            if (!$isSame) {
                $this->broken(Pointer::to($at, 'keys', $name), 'The client treats it as another key.');
            }
        }

        // a new key or a new file among the arguments that were there; a new argument is told by its schema
        $properties = $old->schema?->data instanceof stdClass ? $old->schema->data->properties ?? null : null;
        $were = $properties instanceof stdClass ? get_object_vars($properties) : [];

        foreach (array_keys(array_diff_key($new->keys, $old->keys)) as $name) {
            if (isset($were[$name])) {
                $this->broken(Pointer::to($at, 'args', 'properties', $name), 'It is a key now.');
            }
        }

        foreach ([...array_diff($old->files, $new->files), ...array_intersect(array_diff($new->files, $old->files), array_keys($were))] as $name) {
            $this->broken(Pointer::to($at, 'args', 'properties', $name), 'It was a file and is not, or is a file now.');
        }
    }

    private function given(JsonSchema $old, JsonSchema $new, string $at): void
    {
        foreach ($this->given->differences($new->data, $old->data) as [$place, $why]) {
            $this->broken($at . $place, "The front is not ready for it: {$why}.");
        }
    }

    /**
     * @template T of object
     *
     * @param array<string, T>            $old
     * @param array<string, T>            $new
     * @param Closure(T, T, string): void $compare
     */
    private function each(array $old, array $new, string $around, Closure $compare): void
    {
        foreach ($old as $name => $one) {
            $at = Pointer::to($around, $name);

            if (isset($new[$name])) {
                $compare($one, $new[$name], $at);
            } else {
                $this->broken($at, 'It is gone.');
            }
        }
    }

    private function broken(string $at, string $message): void
    {
        $this->breaks[] = new Problem($at, $message);
    }
}
