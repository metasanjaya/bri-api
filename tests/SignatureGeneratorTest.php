<?php

namespace Tests;

use MetaSanjaya\BriApi\SignatureGenerator;
use PHPUnit\Framework\TestCase;

class SignatureGeneratorTest extends TestCase
{
    public function test_minify_json_collapses_whitespace(): void
    {
        $pretty = " { \"foo\" : \"bar\" , \"nested\" : { \"a\" : 1 } } ";
        $this->assertSame('{"foo":"bar","nested":{"a":1}}', SignatureGenerator::minifyJson($pretty));
    }

    public function test_generate_hmac_signature_matches_expected(): void
    {
        $method = 'POST';
        $url = 'https://sandbox.partner.api.bri.co.id/v1.0/qr-dynamic-cpm/qr-cpm-payment';
        $token = 'token123';
        $timestamp = '2021-11-29T09:22:18.172+07:00';
        $secret = 'secretKey';
        $body = json_encode(['hello' => 'world'], JSON_UNESCAPED_SLASHES);

        $expected = hash_hmac(
            'sha512',
            $method . ':' . $url . ':' . $token . ':' . hash('sha256', $body) . ':' . $timestamp,
            $secret
        );

        $this->assertSame(
            $expected,
            SignatureGenerator::generateHmacSignature($method, $url, $token, $timestamp, $secret, $body)
        );
    }

    public function test_generate_rsa_signature_verifies_with_public_key(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $details = openssl_pkey_get_details($key);
        openssl_pkey_export($key, $privateKey);
        $publicKey = $details['key'];

        $clientId = 'CLIENT123';
        $timestamp = '2021-11-29T09:22:18.172+07:00';

        $signature = SignatureGenerator::generateRsaSignature($clientId, $timestamp, $privateKey);

        $this->assertSame(
            1,
            openssl_verify(
                "{$clientId}|{$timestamp}",
                base64_decode($signature),
                $publicKey,
                OPENSSL_ALGO_SHA256
            )
        );
    }
}
