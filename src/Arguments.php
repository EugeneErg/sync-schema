<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

/** What a read, a command or a list takes. */
final readonly class Arguments
{
    /**
     * @param null|JsonSchema             $schema of the object of arguments, as it goes over the network; null when there are none
     * @param array<string, KeyOf|NewKey> $keys   the arguments that are keys of records, or lists of them, by their names
     * @param list<string>                $files  the arguments that are names of files
     */
    public function __construct(public ?JsonSchema $schema = null, public array $keys = [], public array $files = []) {}
}
