<?php

namespace App\Integrations\Bpjs;

/** A BPJS reply: metaData code/message plus the decrypted "response" (null when absent). */
class BpjsResponse
{
    public function __construct(
        public readonly string $code,
        public readonly string $message,
        public readonly ?array $data,
    ) {}

    public function ok(): bool
    {
        return $this->code === '200';
    }
}
