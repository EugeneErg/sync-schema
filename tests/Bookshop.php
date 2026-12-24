<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema\Tests;

use JsonException;
use RuntimeException;
use stdClass;

/** The example of the standard, and what comes of it when something is changed. */
final class Bookshop
{
    public static function json(): string
    {
        $json = file_get_contents(__DIR__ . '/bookshop.json');

        return $json === false ? throw new RuntimeException('There is no example.') : $json;
    }

    /**
     * @param array<string, mixed> $changes by the pointers; null removes, arrays with names become objects
     *
     * @throws JsonException
     */
    public static function with(array $changes): string
    {
        $root = json_decode(self::json(), flags: JSON_THROW_ON_ERROR);

        foreach ($changes as $pointer => $value) {
            $names = explode('/', substr($pointer, 1));
            $last = array_pop($names);
            $place = $root;

            foreach ($names as $name) {
                if (!$place instanceof stdClass) {
                    throw new RuntimeException("Nothing at {$pointer}.");
                }

                $place->{$name} ??= new stdClass();
                $place = $place->{$name};
            }

            if (!$place instanceof stdClass) {
                throw new RuntimeException("Nothing at {$pointer}.");
            }

            if ($value === null) {
                unset($place->{$last});
            } else {
                $place->{$last} = json_decode(json_encode($value, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);
            }
        }

        return json_encode($root, JSON_THROW_ON_ERROR);
    }
}
