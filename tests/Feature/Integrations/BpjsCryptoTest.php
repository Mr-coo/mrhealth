<?php

use App\Integrations\Bpjs\BpjsCrypto;
use App\Integrations\Bpjs\Exceptions\BpjsException;

it('signature matches the known vector', function () {
    expect(BpjsCrypto::signature('1234', 's3cr3t', '1700000000'))
        ->toBe('PnL/Y0WWGP3sUArNZqtRRS5GrGj1IoMHbjzyhqBWTlM=');
});

it('encrypt then decrypt round trip returns the original JSON', function () {
    $json = json_encode(['peserta' => ['nama' => 'BUDI SANTOSO', 'statusPeserta' => ['keterangan' => 'AKTIF']]]);

    $payload = BpjsCrypto::encrypt($json, '1234', 's3cr3t', '1700000000');

    expect($payload)->not->toBe($json)
        ->and(base64_decode($payload, true))->not->toBeFalse()
        ->and(BpjsCrypto::decrypt($payload, '1234', 's3cr3t', '1700000000'))->toBe($json);
});

it('decrypt with the wrong timestamp throws BpjsException', function () {
    $payload = BpjsCrypto::encrypt('{"ok":true}', '1234', 's3cr3t', '1700000000');

    BpjsCrypto::decrypt($payload, '1234', 's3cr3t', '1700000001');
})->throws(BpjsException::class);

it('decrypt of a payload that is not base64 ciphertext throws BpjsException', function () {
    BpjsCrypto::decrypt('this is not encrypted', '1234', 's3cr3t', '1700000000');
})->throws(BpjsException::class);
