<?php

namespace App\Integrations\Bpjs\Exceptions;

use RuntimeException;

/** BPJS could not be reached or its response could not be read (not a BPJS business error such as code 201). */
class BpjsException extends RuntimeException
{
    public static function unreadable(string $detail = ''): self
    {
        return new self('Respons BPJS tidak dapat dibaca'.($detail !== '' ? " ({$detail})" : ''));
    }
}
