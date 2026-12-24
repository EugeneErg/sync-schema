<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

enum KeyType: string
{
    case Integer = 'integer';
    case String = 'string';
}
