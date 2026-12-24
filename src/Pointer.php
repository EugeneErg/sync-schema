<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

/** @internal */
final class Pointer
{
    public static function to(string $around, int|string ...$names): string
    {
        foreach ($names as $name) {
            $around .= '/' . strtr((string) $name, ['~' => '~0', '/' => '~1']);
        }

        return $around;
    }
}
