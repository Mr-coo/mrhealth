<?php

namespace App\Integrations\SatuSehat;

use App\Integrations\SatuSehat\Exceptions\SatuSehatException;
use Illuminate\Support\Facades\Cache;

/** OAuth2 client-credentials token for SatuSehat, cached until shortly before it expires. */
class SatuSehatAuth
{
    use SendsSatuSehatRequests;

    public const CACHE_KEY = 'satusehat.token';

    public function token(): string
    {
        $cached = Cache::get(self::CACHE_KEY);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = $this->sendLogged(
            'POST',
            $this->baseUrl('auth').'/accesstoken?grant_type=client_credentials',
            ['form_params' => [
                'client_id' => (string) config('satusehat.client_id'),
                'client_secret' => (string) config('satusehat.client_secret'),
            ]],
            // The client secret is a credential: never stored.
            ['body' => ['client_id' => (string) config('satusehat.client_id')]],
            redactResponse: function (string $body): string {
                $data = json_decode($body, true);
                if (is_array($data) && isset($data['access_token'])) {
                    $data['access_token'] = '[redacted]';

                    return (string) json_encode($data);
                }

                return $body;
            },
        );

        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw new SatuSehatException('Autentikasi SatuSehat gagal (HTTP '.$response->status().')', $response->status(), $response->json());
        }

        // expires_in arrives as a string of seconds; renew a minute early so a token never expires mid-request.
        Cache::put(self::CACHE_KEY, $token, max(1, (int) $response->json('expires_in') - 60));

        return $token;
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
