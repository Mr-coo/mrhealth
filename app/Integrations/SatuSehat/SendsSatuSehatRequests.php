<?php

namespace App\Integrations\SatuSehat;

use App\Enums\IntegrationService;
use App\Integrations\MockTransport;
use App\Integrations\SatuSehat\Mock\SatuSehatMockResponder;
use App\Models\IntegrationLog;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** HTTP plumbing shared by SatuSehatAuth and FhirClient: base URLs, mock transport and the call log. */
trait SendsSatuSehatRequests
{
    /** Base URL of the OAuth ('auth') or FHIR ('fhir') API. */
    protected function baseUrl(string $api): string
    {
        // Mock mode still uses a real-looking URL; MockTransport answers it in-process.
        if (config('satusehat.mode') === 'mock') {
            return rtrim((string) config('app.url'), '/').($api === 'auth' ? '/mock/satusehat/oauth2/v1' : '/mock/satusehat/fhir-r4/v1');
        }

        return rtrim((string) config("satusehat.{$api}_url"), '/');
    }

    /**
     * Send one request and write an IntegrationLog row whatever happens.
     *
     * @param  array  $loggedRequest  what to store as the request: callers leave out credentials
     * @param  ?callable(string): string  $redactResponse  removes secrets from the stored response body
     */
    protected function sendLogged(string $method, string $url, array $options, array $loggedRequest, ?string $token = null, ?callable $redactResponse = null): Response
    {
        $http = Http::acceptJson()->timeout(20);
        if ($token !== null) {
            $http = $http->withToken($token);
        }
        if (config('satusehat.mode') === 'mock') {
            $http = $http->withOptions(['handler' => MockTransport::handler([app(SatuSehatMockResponder::class), 'respond'])]);
        }

        $started = hrtime(true);
        $response = null;
        $error = null;

        try {
            return $response = $http->send($method, $url, $options);
        } catch (\Throwable $e) {
            throw $error = $e;
        } finally {
            $body = $response?->body();
            IntegrationLog::create([
                'service' => IntegrationService::SatuSehat,
                'method' => $method,
                'url' => $url,
                'status_code' => $response?->status(),
                'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
                // Headers are not stored: the Authorization header carries the bearer token.
                'request' => $loggedRequest,
                'response' => $body !== null && $redactResponse !== null ? $redactResponse($body) : $body,
                'ok' => $response?->successful() ?? false,
                'error' => $error?->getMessage() ?? ($response?->successful() ? null : 'HTTP '.$response?->status()),
            ]);
        }
    }
}
