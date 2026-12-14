<?php

namespace App\Integrations\SatuSehat;

use App\Integrations\SatuSehat\Exceptions\SatuSehatException;

/**
 * FHIR R4 REST client for SatuSehat. Returns the decoded JSON on 2xx, throws
 * SatuSehatException on an error answer; network failures stay ConnectionException.
 */
class FhirClient
{
    use SendsSatuSehatRequests;

    public function __construct(private readonly SatuSehatAuth $auth) {}

    public function get(string $path, array $query = []): array
    {
        return $this->send('GET', $path, $query);
    }

    /** POST a resource; a transaction Bundle is posted to the FHIR base URL itself (path "/"). */
    public function post(string $path, array $resource): array
    {
        return $this->send('POST', $path, [], $resource);
    }

    private function send(string $method, string $path, array $query = [], ?array $body = null, bool $retried = false): array
    {
        // An empty path (or "/") is the FHIR base itself, without a trailing slash.
        $url = rtrim($this->baseUrl('fhir').'/'.ltrim($path, '/'), '/');
        if ($query !== []) {
            $url .= '?'.http_build_query($query);
        }

        $response = $this->sendLogged($method, $url, $body === null ? [] : ['json' => $body], ['body' => $body], $this->auth->token());

        // A cached token can be revoked or expire early on the server: fetch a new one and retry once.
        if ($response->status() === 401 && ! $retried) {
            $this->auth->forget();

            return $this->send($method, $path, $query, $body, true);
        }

        $data = $response->json();
        if (! $response->successful()) {
            throw SatuSehatException::fromResponse($response->status(), $data);
        }

        return is_array($data) ? $data : [];
    }
}
