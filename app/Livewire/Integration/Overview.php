<?php

namespace App\Livewire\Integration;

use App\Enums\IntegrationService;
use App\Integrations\Bpjs\VClaimService;
use App\Integrations\SatuSehat\SatuSehatAuth;
use App\Models\IntegrationLog;
use Illuminate\Http\Client\ConnectionException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Layout('components.layouts.app')]
#[Title('Integrasi')]
class Overview extends Component
{
    /** Card number the BPJS mock treats as an active participant (the factory's style: 13 digits, last digit not 9). */
    private const TEST_CARD = '0001234567890';

    /** @var array<string, array{ok: bool, message: string}> result of the last test per service key */
    public array $results = [];

    private function authorizeAdmin(): void
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
    }

    public function mount(): void
    {
        $this->authorizeAdmin();
    }

    public function testSatuSehat(): void
    {
        $this->authorizeAdmin();

        // Drop the cached token so the button really asks the server.
        $auth = app(SatuSehatAuth::class);
        $auth->forget();

        try {
            $auth->token();
            $this->results['satusehat'] = ['ok' => true, 'message' => 'Token SatuSehat berhasil diambil.'];
        } catch (ConnectionException) {
            $this->results['satusehat'] = ['ok' => false, 'message' => 'Koneksi SatuSehat gagal: server tidak dapat dihubungi.'];
        } catch (Throwable $e) {
            $this->results['satusehat'] = ['ok' => false, 'message' => 'Koneksi SatuSehat gagal: '.$e->getMessage()];
        }
    }

    public function testBpjs(): void
    {
        $this->authorizeAdmin();

        try {
            $response = app(VClaimService::class)->pesertaByCard(self::TEST_CARD, today());
            $this->results['bpjs'] = $response->ok()
                ? ['ok' => true, 'message' => 'Koneksi BPJS berhasil: '.$response->message]
                : ['ok' => false, 'message' => 'Koneksi BPJS gagal: '.$response->message];
        } catch (Throwable $e) {
            $this->results['bpjs'] = ['ok' => false, 'message' => 'Koneksi BPJS gagal: '.$e->getMessage()];
        }
    }

    public function render()
    {
        $services = [
            ['key' => 'bpjs', 'name' => 'BPJS Kesehatan', 'detail' => 'VClaim (eligibilitas, SEP) dan Antrean RS', 'mode' => (string) config('bpjs.mode'), 'services' => [IntegrationService::BpjsVclaim, IntegrationService::BpjsAntrean], 'test' => 'testBpjs'],
            ['key' => 'satusehat', 'name' => 'SatuSehat', 'detail' => 'Kunjungan dikirim sebagai FHIR Bundle', 'mode' => (string) config('satusehat.mode'), 'services' => [IntegrationService::SatuSehat], 'test' => 'testSatuSehat'],
        ];

        $error = null;
        $last = [];
        try {
            foreach ($services as $s) {
                $last[$s['key']] = IntegrationLog::whereIn('service', $s['services'])->latest('id')->first();
            }
        } catch (Throwable $e) {
            report($e);
            $error = 'Data tidak dapat dimuat. Muat ulang halaman atau coba lagi nanti.';
        }

        return view('livewire.integration.overview', ['services' => $services, 'last' => $last, 'error' => $error]);
    }
}
