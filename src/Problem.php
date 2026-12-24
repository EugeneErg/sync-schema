<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

/** What is wrong, and where. */
final readonly class Problem
{
    /** @param string $pointer a JSON Pointer into the document: /commands/renameBook/args */
    public function __construct(public string $pointer, public string $message) {}

    public function text(): string
    {
        return ($this->pointer === '' ? '' : "{$this->pointer}: ") . $this->message;
    }
}
