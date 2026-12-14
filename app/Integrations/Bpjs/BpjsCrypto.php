<?php

namespace App\Integrations\Bpjs;

use App\Integrations\Bpjs\Exceptions\BpjsException;
use LZCompressor\LZString;

/**
 * BPJS VClaim / Antrean RS security layer, following the BPJS "Signature dan
 * Dekripsi Response" documentation.
 */
class BpjsCrypto
{
    /**
     * Request signature (doc step "Signature"): HMAC-SHA256 of "consid&timestamp"
     * keyed with the secret key, raw bytes, then base64. Sent as X-signature.
     */
    public static function signature(string $consId, string $secret, string $timestamp): string
    {
        return base64_encode(hash_hmac('sha256', "{$consId}&{$timestamp}", $secret, true));
    }

    /** Response decryption (doc step "Dekripsi"), returns the plain JSON string. */
    public static function decrypt(string $payload, string $consId, string $secret, string $timestamp): string
    {
        [$key, $iv] = self::keyAndIv($consId, $secret, $timestamp);

        // 1. The "response" field is base64 of the AES ciphertext.
        $cipher = base64_decode($payload, true);
        if ($cipher === false || $cipher === '') {
            throw BpjsException::unreadable('base64');
        }

        // 2. AES-256-CBC decrypt with the derived key and IV (PKCS#7 padding).
        $compressed = openssl_decrypt($cipher, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
        if ($compressed === false) {
            throw BpjsException::unreadable('AES');
        }

        // 3. The plaintext is LZ-String compressed: decompressFromEncodedURIComponent.
        $json = LZString::decompressFromEncodedURIComponent($compressed);
        if (! is_string($json) || $json === '') {
            throw BpjsException::unreadable('LZ-String');
        }

        return $json;
    }

    /** Inverse of decrypt, used only by the mock BPJS server. */
    public static function encrypt(string $json, string $consId, string $secret, string $timestamp): string
    {
        [$key, $iv] = self::keyAndIv($consId, $secret, $timestamp);

        // 1. LZ-String compressToEncodedURIComponent (undone by decrypt step 3).
        $compressed = LZString::compressToEncodedURIComponent($json);

        // 2. AES-256-CBC with the same key and IV derived from the request's timestamp.
        $cipher = openssl_encrypt($compressed, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);

        // 3. base64, the form BPJS puts in the "response" field.
        return base64_encode($cipher);
    }

    /**
     * Key (doc step "Key"): SHA256 of consid + secret + timestamp (the same
     * X-timestamp sent with the request), raw 32 bytes = AES-256 key.
     * IV: the first 16 bytes of that same hash.
     *
     * @return array{0: string, 1: string}
     */
    private static function keyAndIv(string $consId, string $secret, string $timestamp): array
    {
        $key = hash('sha256', $consId.$secret.$timestamp, true);

        return [$key, substr($key, 0, 16)];
    }
}
