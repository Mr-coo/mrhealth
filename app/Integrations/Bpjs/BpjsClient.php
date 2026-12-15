<?php

namespace App\Integrations\Bpjs;

use App\Enums\IntegrationService;
use App\Integrations\Bpjs\Exceptions\BpjsException;
use App\Integrations\Bpjs\Mock\BpjsMockResponder;
use App\Integrations\MockTransport;
use App\Models\IntegrationLog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Signed HTTP client for BPJS VClaim and Antrean RS.
 *
 * Every call: sign the request, send it, decrypt the "response" field and write
 * an IntegrationLog row. BPJS business errors (code 201 and friends) come back
 * as a BpjsResponse with ok() false; only transport or decryption failures throw.
 */
class BpjsClient
{
    public function __construct(
        public readonly IntegrationService $service,
        private readonly string $consId,
        private readonly string $secret,
        private readonly string $userKey,
        private readonly string $baseUrl,
        private readonly string $mode,
    ) {}

    /** Client for VClaim or Antrean RS using config/bpjs.php. */
    public static function for(IntegrationService $service): self
    {
        $mode = (string) config('bpjs.mode');
        $segment = $service === IntegrationService::BpjsAntrean ? 'antrean' : 'vclaim';

        // Mock mode still uses a real-looking URL; MockTransport answers it in-process.
        $baseUrl = $mode === 'mock'
            ? rtrim((string) config('app.url'), '/')."/mock/bpjs/{$segment}"
            : (string) config("bpjs.{$segment}_url");

        return new self(
            $service,
            (string) config('bpjs.cons_id'),
            (string) config('bpjs.secret'),
            (string) config('bpjs.user_key'),
            $baseUrl,
            $mode,
        );
    }

    public function get(string $path): BpjsResponse
    {
        return $this->send('GET', $path);
    }

    public function post(string $path, array $body): BpjsResponse
    {
        return $this->send('POST', $path, $body);
    }

    public function put(string $path, array $body): BpjsResponse
    {
        return $this->send('PUT', $path, $body);
    }

    public function delete(string $path, array $body): BpjsResponse
    {
        return $this->send('DELETE', $path, $body);
    }

    private function send(string $method, string $path, ?array $body = null): BpjsResponse
    {
        // X-timestamp: UTC epoch seconds. The same value is part of the
        // signature and of the response decryption key.
        $timestamp = (string) now()->utc()->timestamp;
        $headers = [
            'X-cons-id' => $this->consId,
            'X-timestamp' => $timestamp,
            'X-signature' => BpjsCrypto::signature($this->consId, $this->secret, $timestamp),
            'user_key' => $this->userKey,
            // VClaim documents x-www-form-urlencoded for POST but accepts JSON.
            'Content-Type' => 'application/json',
        ];
        $url = rtrim($this->baseUrl, '/').'/'.ltrim($path, '/');

        $started = hrtime(true);
        $httpResponse = null;
        $result = null;
        $envelope = null;
        $error = null;

        try {
            $httpResponse = $this->http($headers)->send($method, $url, $body === null ? [] : ['json' => $body]);
            [$result, $envelope] = $this->parse($httpResponse, $timestamp);

            return $result;
        } catch (ConnectionException $e) {
            throw $error = new BpjsException('BPJS tidak dapat dihubungi', previous: $e);
        } catch (\Throwable $e) {
            throw $error = $e;
        } finally {
            // Runs on success and on any failure, so every call leaves a log row.
            IntegrationLog::create([
                'service' => $this->service,
                'method' => $method,
                'url' => $url,
                'status_code' => $httpResponse?->status(),
                'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
                // Signature and user key are credentials: never stored.
                'request' => [
                    'headers' => array_diff_key($headers, ['X-signature' => true, 'user_key' => true]),
                    'body' => $body,
                ],
                'response' => $envelope !== null ? json_encode($envelope) : $httpResponse?->body(),
                'ok' => $result?->ok() ?? false,
                'error' => $error?->getMessage() ?? ($result?->ok() ? null : "{$result?->code}: {$result?->message}"),
            ]);
        }
    }

    private function http(array $headers): PendingRequest
    {
        $http = Http::withHeaders($headers)->timeout($this->service === IntegrationService::BpjsAntrean ? (int) config('bpjs.antrean_timeout', 5) : (int) config('bpjs.vclaim_timeout', 15));

        if ($this->mode === 'mock') {
            $http = $http->withOptions([
                'handler' => MockTransport::handler([app(BpjsMockResponder::class), 'respond']),
            ]);
        }

        return $http;
    }

    /**
     * Read the BPJS envelope and decrypt its "response" field.
     *
     * @return array{0: BpjsResponse, 1: array} the response, and the envelope as
     *                                           received with "response" decrypted (for the log)
     */
    private function parse(Response $httpResponse, string $timestamp): array
    {
        $envelope = $httpResponse->json();

        // VClaim uses "metaData" with a string code; Antrean RS uses "metadata" with an int code.
        $meta = is_array($envelope) ? ($envelope['metaData'] ?? $envelope['metadata'] ?? null) : null;
        if (! is_array($meta) || ! isset($meta['code'])) {
            throw BpjsException::unreadable("HTTP {$httpResponse->status()}");
        }

        $data = null;
        $payload = $envelope['response'] ?? null;
        if (is_string($payload) && $payload !== '') {
            $decoded = json_decode(BpjsCrypto::decrypt($payload, $this->consId, $this->secret, $timestamp), true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw BpjsException::unreadable('JSON');
            }
            $envelope['response'] = $decoded;
            // Some endpoints (e.g. SEP delete) return a bare value such as the SEP number.
            $data = is_array($decoded) ? $decoded : ['value' => $decoded];
        } elseif (is_array($payload)) {
            $data = $payload;
        }

        return [new BpjsResponse((string) $meta['code'], (string) ($meta['message'] ?? ''), $data), $envelope];
    }
}
