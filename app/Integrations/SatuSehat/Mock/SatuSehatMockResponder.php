<?php

namespace App\Integrations\SatuSehat\Mock;

use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * In-app stand-in for the SatuSehat OAuth and FHIR servers.
 *
 * Tokens are checked against config('satusehat') credentials and remembered in
 * the cache for their lifetime, so an unknown or expired token gets a 401 like
 * the real server. Fixtures: a NIK ending 0000 is not registered (empty search
 * result); any other NIK maps to a stable IHS id. A Condition without an ICD-10
 * code makes the transaction fail with a 400 OperationOutcome.
 */
class SatuSehatMockResponder
{
    private const EXPIRES_IN = 14399;

    public function respond(RequestInterface $request): ResponseInterface
    {
        $path = $request->getUri()->getPath();

        if (preg_match('#/mock/satusehat/oauth2/v1/accesstoken$#', $path)) {
            return $this->token($request);
        }

        if (! preg_match('#/mock/satusehat/fhir-r4/v1/?(.*)$#', $path, $m)) {
            return $this->outcome(404, 'not-found', 'Endpoint tidak ditemukan');
        }

        if (! $this->tokenValid($request)) {
            return $this->outcome(401, 'login', 'Invalid access token');
        }

        parse_str($request->getUri()->getQuery(), $query);
        $route = $request->getMethod().' '.$m[1];

        return match ($route) {
            'GET Patient' => $this->search('Patient', 'P', (string) ($query['identifier'] ?? '')),
            'GET Practitioner' => $this->search('Practitioner', 'N', (string) ($query['identifier'] ?? '')),
            'POST ' => $this->transaction(json_decode((string) $request->getBody(), true)),
            default => $this->outcome(404, 'not-found', 'Endpoint tidak ditemukan'),
        };
    }

    private function token(RequestInterface $request): ResponseInterface
    {
        parse_str($request->getUri()->getQuery(), $query);
        parse_str((string) $request->getBody(), $form);

        // Blank config credentials are accepted in-process (as the BPJS mock does), so a fresh
        // checkout works; the HTTP route refuses them (SatuSehatMockController).
        $valid = $request->getMethod() === 'POST'
            && ($query['grant_type'] ?? null) === 'client_credentials'
            && (string) ($form['client_id'] ?? '') === (string) config('satusehat.client_id')
            && hash_equals((string) config('satusehat.client_secret'), (string) ($form['client_secret'] ?? ''));

        if (! $valid) {
            return $this->json(401, ['fault' => ['faultstring' => 'Invalid client identifier', 'detail' => ['errorcode' => 'oauth.v2.InvalidClientIdentifier']]]);
        }

        $token = Str::random(28);
        Cache::put('satusehat-mock.token.'.$token, true, self::EXPIRES_IN);

        // Field names and the string expires_in follow the real SatuSehat answer.
        return $this->json(200, ['access_token' => $token, 'expires_in' => (string) self::EXPIRES_IN, 'token_type' => 'BearerToken']);
    }

    private function tokenValid(RequestInterface $request): bool
    {
        $header = $request->getHeaderLine('Authorization');

        return str_starts_with($header, 'Bearer ') && Cache::has('satusehat-mock.token.'.substr($header, 7));
    }

    /** Search by identifier "https://fhir.kemkes.go.id/id/nik|{nik}". */
    private function search(string $type, string $prefix, string $identifier): ResponseInterface
    {
        [$system, $nik] = array_pad(explode('|', $identifier, 2), 2, '');
        $bundle = ['resourceType' => 'Bundle', 'type' => 'searchset', 'total' => 0];

        if ($system === 'https://fhir.kemkes.go.id/id/nik' && preg_match('/^\d{16}$/', $nik) && ! str_ends_with($nik, '0000')) {
            // Same NIK, same IHS id: prefix plus 11 digits derived from the NIK.
            $id = $prefix.str_pad((string) (crc32($type.$nik) % 100_000_000_000), 11, '0', STR_PAD_LEFT);
            $bundle['total'] = 1;
            $bundle['entry'] = [[
                'fullUrl' => "https://mock.satusehat.local/fhir-r4/v1/{$type}/{$id}",
                'resource' => [
                    'resourceType' => $type,
                    'id' => $id,
                    'identifier' => [['system' => 'https://fhir.kemkes.go.id/id/nik', 'value' => $nik]],
                    'meta' => ['lastUpdated' => now()->toIso8601String()],
                ],
            ]];
        }

        return $this->json(200, $bundle);
    }

    private function transaction(mixed $bundle): ResponseInterface
    {
        if (! is_array($bundle) || ($bundle['resourceType'] ?? null) !== 'Bundle') {
            return $this->outcome(400, 'invalid', 'resourceType harus Bundle');
        }
        if (($bundle['type'] ?? null) !== 'transaction') {
            return $this->outcome(400, 'invalid', 'Bundle.type harus transaction');
        }

        $entries = $bundle['entry'] ?? null;
        if (! is_array($entries) || $entries === []) {
            return $this->outcome(400, 'required', 'Bundle.entry kosong');
        }

        foreach ($entries as $i => $entry) {
            if (blank($entry['fullUrl'] ?? null) || ! is_array($entry['request'] ?? null)) {
                return $this->outcome(400, 'required', "Bundle.entry[{$i}] wajib memiliki fullUrl dan request");
            }

            $resource = $entry['resource'] ?? [];
            if (($resource['resourceType'] ?? null) === 'Condition') {
                $coding = collect($resource['code']['coding'] ?? [])->firstWhere('system', 'http://hl7.org/fhir/sid/icd-10');
                if (blank($coding['code'] ?? null)) {
                    return $this->outcome(400, 'required', "Bundle.entry[{$i}]: Condition.code wajib berisi kode ICD-10");
                }
            }
        }

        $now = now()->toIso8601String();

        return $this->json(200, [
            'resourceType' => 'Bundle',
            'type' => 'transaction-response',
            'entry' => array_map(function (array $entry) use ($now) {
                $type = $entry['resource']['resourceType'] ?? $entry['request']['url'];

                return ['response' => [
                    'status' => '201 Created',
                    'location' => "{$type}/".Str::uuid().'/_history/1',
                    'etag' => 'W/"1"',
                    'lastModified' => $now,
                    'resourceType' => $type,
                ]];
            }, $entries),
        ]);
    }

    private function outcome(int $status, string $code, string $text): ResponseInterface
    {
        return $this->json($status, [
            'resourceType' => 'OperationOutcome',
            'issue' => [['severity' => 'error', 'code' => $code, 'details' => ['text' => $text]]],
        ]);
    }

    private function json(int $status, array $body): ResponseInterface
    {
        return new Response($status, ['Content-Type' => 'application/json'], (string) json_encode($body));
    }
}
