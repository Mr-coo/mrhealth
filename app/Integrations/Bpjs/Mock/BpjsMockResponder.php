<?php

namespace App\Integrations\Bpjs\Mock;

use App\Integrations\Bpjs\BpjsCrypto;
use App\Models\Patient;
use App\Models\Poli;
use App\Models\Visit;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Carbon;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * In-app stand-in for the BPJS VClaim and Antrean RS servers.
 *
 * It checks the signature headers and encrypts its "response" field the way
 * BPJS does, using the same config('bpjs') credentials and the request's
 * X-timestamp. Fixtures: card numbers ending 9 are inactive, referral numbers
 * starting X do not exist. Participant names come from the local patients
 * table when the card, NIK or referral is known, so the demo stays consistent.
 */
class BpjsMockResponder
{
    /** Test switch: answer with a "response" that cannot be decrypted. */
    public bool $undecryptable = false;

    private const DIAGNOSES = [
        ['kode' => 'I10', 'nama' => 'Essential (primary) hypertension'],
        ['kode' => 'E11.9', 'nama' => 'Type 2 diabetes mellitus without complications'],
        ['kode' => 'J45.9', 'nama' => 'Asthma, unspecified'],
        ['kode' => 'K29.7', 'nama' => 'Gastritis, unspecified'],
    ];

    private const PROVIDER = ['kode' => '0999P001', 'nama' => 'PUSKESMAS DEMO'];

    public function respond(RequestInterface $request): ResponseInterface
    {
        if (! preg_match('#/mock/bpjs/(vclaim|antrean)/(.*)$#', $request->getUri()->getPath(), $m)) {
            return $this->reply('vclaim', '404', 'Endpoint tidak ditemukan', status: 404);
        }
        [, $service, $path] = $m;

        if (! $this->signatureValid($request)) {
            return $this->reply($service, '401', 'Signature tidak valid');
        }

        $timestamp = $request->getHeaderLine('X-timestamp');
        $body = json_decode((string) $request->getBody(), true) ?: [];
        $route = $request->getMethod().' '.$path;

        return match (true) {
            (bool) preg_match('#^GET Peserta/nokartu/(\w+)/tglSEP/([\d-]+)$#', $route, $p) => $this->peserta($p[1], null, $p[2], $timestamp),
            (bool) preg_match('#^GET Peserta/nik/(\w+)/tglSEP/([\d-]+)$#', $route, $p) => $this->peserta(null, $p[1], $p[2], $timestamp),
            (bool) preg_match('#^GET Rujukan/(\w+)$#', $route, $p) => $this->rujukan($p[1], $timestamp),
            $route === 'POST SEP/2.0/insert' => $this->insertSep($body['request']['t_sep'] ?? [], $timestamp),
            $route === 'DELETE SEP/2.0/delete' => $this->deleteSep($body['request']['t_sep'] ?? [], $timestamp),
            $route === 'POST antrean/add' => $this->antreanAdd($body),
            $route === 'POST antrean/updatewaktu' => $this->antreanUpdateTask($body),
            default => $this->reply($service, '404', 'Endpoint tidak ditemukan', status: 404),
        };
    }

    private function signatureValid(RequestInterface $request): bool
    {
        $consId = (string) config('bpjs.cons_id');
        $expected = BpjsCrypto::signature($consId, (string) config('bpjs.secret'), $request->getHeaderLine('X-timestamp'));

        return $request->getHeaderLine('X-cons-id') === $consId
            && hash_equals($expected, $request->getHeaderLine('X-signature'));
    }

    private function peserta(?string $noKartu, ?string $nik, string $tglSep, string $timestamp): ResponseInterface
    {
        $patient = $noKartu !== null
            ? Patient::where('no_bpjs', $noKartu)->first()
            : Patient::where('nik', $nik)->first();
        // Unknown NIK: invent an active card number (ends in 0, never the inactive 9).
        $noKartu ??= $patient?->no_bpjs ?? '000'.substr((string) $nik, -10, 9).'0';
        $participant = $this->participant($noKartu, $nik ?? $patient?->nik, $patient, Carbon::parse($tglSep));

        if ($this->inactive($noKartu)) {
            return $this->reply('vclaim', '201', 'Status Kepesertaan Tidak Aktif', ['peserta' => $participant], $timestamp);
        }

        return $this->reply('vclaim', '200', 'OK', ['peserta' => $participant], $timestamp);
    }

    private function rujukan(string $noRujukan, string $timestamp): ResponseInterface
    {
        if (str_starts_with(strtoupper($noRujukan), 'X')) {
            return $this->reply('vclaim', '201', 'Data rujukan tidak ditemukan');
        }

        // A referral already used by a visit belongs to that visit's patient and poli;
        // otherwise the participant is fictional and the poli is the first one set up.
        $visit = Visit::with(['patient', 'poli'])->where('no_rujukan', $noRujukan)->latest('id')->first();
        $patient = $visit?->patient;
        $poli = $visit?->poli ?? Poli::orderBy('id')->first();

        return $this->reply('vclaim', '200', 'OK', ['rujukan' => [
            'diagnosa' => self::DIAGNOSES[crc32($noRujukan) % count(self::DIAGNOSES)],
            'keluhan' => '',
            'noKunjungan' => $noRujukan,
            'pelayanan' => ['kode' => '2', 'nama' => 'Rawat Jalan'],
            'peserta' => [
                'noKartu' => $patient?->no_bpjs,
                'nama' => strtoupper($patient?->name ?? 'PESERTA DEMO'),
                'nik' => $patient?->nik,
            ],
            'poliRujukan' => ['kode' => $poli?->bpjs_code ?? 'INT', 'nama' => $poli?->name ?? 'Penyakit Dalam'],
            'provPerujuk' => self::PROVIDER,
            'tglKunjungan' => today()->subDays(7)->format('Y-m-d'),
        ]], $timestamp);
    }

    private function insertSep(array $sep, string $timestamp): ResponseInterface
    {
        $noKartu = (string) ($sep['noKartu'] ?? '');
        if ($noKartu === '') {
            return $this->reply('vclaim', '201', 'Nomor kartu wajib diisi');
        }
        if ($this->inactive($noKartu)) {
            return $this->reply('vclaim', '201', 'Status Kepesertaan Tidak Aktif');
        }

        $participant = $this->participant($noKartu, null, Patient::where('no_bpjs', $noKartu)->first(), today());

        return $this->reply('vclaim', '200', 'Sukses', ['sep' => [
            'catatan' => $sep['catatan'] ?? '',
            'diagnosa' => $sep['diagAwal'] ?? '',
            'jnsPelayanan' => 'Rawat Jalan',
            'kelasRawat' => $sep['klsRawat']['klsRawatHak'] ?? $participant['hakKelas']['kode'],
            // PPK code + V + date + running number.
            'noSep' => config('bpjs.ppk_code').'V'.now()->format('mdY').str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT),
            'penjamin' => '-',
            'peserta' => [
                'asuransi' => '-',
                'hakKelas' => $participant['hakKelas']['keterangan'],
                'jnsPeserta' => $participant['jenisPeserta']['keterangan'],
                'kelamin' => $participant['sex'] === 'P' ? 'Perempuan' : 'Laki-Laki',
                'nama' => $participant['nama'],
                'noKartu' => $noKartu,
                'noMr' => $sep['noMR'] ?? '',
                'tglLahir' => $participant['tglLahir'],
            ],
            'poli' => $sep['poli']['tujuan'] ?? '',
            'poliEksekutif' => '0',
            'tglSep' => $sep['tglSep'] ?? today()->format('Y-m-d'),
        ]], $timestamp);
    }

    private function deleteSep(array $sep, string $timestamp): ResponseInterface
    {
        if (empty($sep['noSep'])) {
            return $this->reply('vclaim', '201', 'Nomor SEP wajib diisi');
        }

        // VClaim answers a delete with the bare SEP number.
        return $this->reply('vclaim', '200', 'OK', $sep['noSep'], $timestamp);
    }

    private function antreanAdd(array $body): ResponseInterface
    {
        if (empty($body['kodebooking'])) {
            return $this->reply('antrean', '201', 'Kode booking wajib diisi');
        }

        return $this->reply('antrean', '200', 'Ok.');
    }

    private function antreanUpdateTask(array $body): ResponseInterface
    {
        if (empty($body['kodebooking']) || ! in_array($body['taskid'] ?? null, [1, 2, 3, 4, 5, 6, 7, 99], true)) {
            return $this->reply('antrean', '201', 'TaskId tidak valid');
        }

        return $this->reply('antrean', '200', 'Ok.');
    }

    private function inactive(string $noKartu): bool
    {
        return str_ends_with($noKartu, '9');
    }

    /** VClaim "peserta" object for a card number. */
    private function participant(string $noKartu, ?string $nik, ?Patient $patient, Carbon $tglSep): array
    {
        // Class from the card's last digit: 0-2 kelas 1, 3-5 kelas 2, 6-9 kelas 3.
        $class = min(3, intdiv((int) substr($noKartu, -1), 3) + 1);
        $types = [['kode' => '1', 'keterangan' => 'PBI (APBN)'], ['kode' => '8', 'keterangan' => 'PEKERJA MANDIRI'], ['kode' => '4', 'keterangan' => 'PEGAWAI SWASTA']];
        $birth = $patient?->birth_date ?? Carbon::parse('1985-06-15');
        $age = $birth->diff($tglSep);
        $ageNow = $birth->diff(today());
        $inactive = $this->inactive($noKartu);

        return [
            'cob' => ['nmAsuransi' => null, 'noAsuransi' => null, 'tglTAT' => null, 'tglTMT' => null],
            'hakKelas' => ['keterangan' => 'KELAS '.['I', 'II', 'III'][$class - 1], 'kode' => (string) $class],
            'informasi' => ['dinsos' => null, 'noSKTM' => null, 'prolanisPRB' => null],
            'jenisPeserta' => $types[crc32($noKartu) % count($types)],
            'mr' => ['noMR' => $patient?->no_rm, 'noTelepon' => $patient?->phone],
            'nama' => strtoupper($patient?->name ?? 'PESERTA DEMO'),
            'nik' => $nik ?? $patient?->nik,
            'noKartu' => $noKartu,
            'pisa' => '1',
            'provUmum' => ['kdProvider' => self::PROVIDER['kode'], 'nmProvider' => self::PROVIDER['nama']],
            'sex' => $patient?->gender?->value ?? 'L',
            'statusPeserta' => $inactive
                ? ['keterangan' => 'TIDAK AKTIF', 'kode' => '1']
                : ['keterangan' => 'AKTIF', 'kode' => '0'],
            'tglCetakKartu' => '2020-01-15',
            'tglLahir' => $birth->format('Y-m-d'),
            'tglTAT' => $inactive ? today()->subMonths(2)->format('Y-m-d') : '2099-12-31',
            'tglTMT' => '2020-01-01',
            'umur' => [
                'umurSaatPelayanan' => "{$age->y} tahun ,{$age->m} bulan ,{$age->d} hari",
                'umurSekarang' => "{$ageNow->y} tahun ,{$ageNow->m} bulan ,{$ageNow->d} hari",
            ],
        ];
    }

    /**
     * BPJS envelope. VClaim: {"metaData":{"code":"200",...},"response":"<encrypted>"};
     * Antrean RS: {"metadata":{"code":200,...}}. Business errors still use HTTP 200.
     */
    private function reply(string $service, string $code, string $message, mixed $data = null, ?string $timestamp = null, int $status = 200): ResponseInterface
    {
        $envelope = $service === 'antrean'
            ? ['metadata' => ['code' => (int) $code, 'message' => $message]]
            : ['metaData' => ['code' => $code, 'message' => $message]];

        if ($this->undecryptable) {
            $envelope['response'] = base64_encode('this is not an AES payload');
        } elseif ($data !== null) {
            $envelope['response'] = BpjsCrypto::encrypt(
                json_encode($data),
                (string) config('bpjs.cons_id'),
                (string) config('bpjs.secret'),
                (string) $timestamp,
            );
        }

        return new Response($status, ['Content-Type' => 'application/json'], json_encode($envelope));
    }
}
