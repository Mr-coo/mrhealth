<?php

namespace App\Integrations\SatuSehat\Exceptions;

use RuntimeException;

/**
 * SatuSehat answered with an error (HTTP 4xx/5xx, usually an OperationOutcome).
 * Network failures are not wrapped: they stay ConnectionException so the queue retries them.
 */
class SatuSehatException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $status = null, public readonly mixed $body = null)
    {
        parent::__construct($message);
    }

    /** Build the exception from an error response, using the OperationOutcome text when there is one. */
    public static function fromResponse(int $status, mixed $body): self
    {
        $issue = is_array($body) ? ($body['issue'][0] ?? null) : null;
        $text = is_array($issue) ? ($issue['details']['text'] ?? $issue['diagnostics'] ?? $issue['code'] ?? null) : null;

        return new self('SatuSehat menolak permintaan (HTTP '.$status.')'.($text ? ': '.$text : ''), $status, $body);
    }
}
