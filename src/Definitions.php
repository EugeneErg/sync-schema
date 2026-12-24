<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

/** @internal */
final class Definitions
{
    /**
     * @param array<string, JsonSchema> $definitions
     *
     * @return null|JsonSchema what a "$ref" leads to; null when there is no such thing
     */
    public static function find(string $reference, array $definitions): ?JsonSchema
    {
        return str_starts_with($reference, '#/$defs/') ? $definitions[strtr(substr($reference, 8), ['~1' => '/', '~0' => '~'])] ?? null : null;
    }
}
