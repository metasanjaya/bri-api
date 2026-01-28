<?php

namespace Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use MetaSanjaya\BriApi\BriApiClient;
use MetaSanjaya\BriApi\SignatureGenerator;
use PHPUnit\Framework\TestCase;

class BriApiClientTest extends TestCase
{
    public function test_signed_payment_request_uses_expected_headers_and_signature(): void
    {
        $history = [];
        $mock = new MockHandler([
            new Response(200, [], json_encode(['accessToken' => 'mock-token', 'expiresIn' => 120])),
            new Response(200, [], json_encode(['responseCode' => '2006000'])),
        ]);

        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        $client = new Client(['handler' => $stack, 'base_uri' => 'https://sandbox.partner.api.bri.co.id']);

        $bri = new BriApiClient(
            clientId: 'CLIENT123',
            clientSecret: 'SECRET123',
            privateKey: $this->generatePrivateKey(),
            partnerId: 'PARTNER001',
            channelId: '00001',
            sandbox: true,
            httpClient: $client
        );

        $payload = [
            'partnerReferenceNo' => '092783527859',
            'qrContent' => '8505...',
            'amount' => ['value' => '1200.00', 'currency' => 'IDR'],
        ];

        $bri->createQrCpmPayment($payload, '123456789012345678901234567890123456');

        $this->assertCount(2, $history);

        $paymentRequest = $history[1]['request'];
        $timestamp = $paymentRequest->getHeaderLine('X-TIMESTAMP');
        $signature = $paymentRequest->getHeaderLine('X-SIGNATURE');

        $expectedSignature = SignatureGenerator::generateHmacSignature(
            'POST',
            'https://sandbox.partner.api.bri.co.id/v1.0/qr-dynamic-cpm/qr-cpm-payment',
            'mock-token',
            $timestamp,
            'SECRET123',
            (string) $paymentRequest->getBody()
        );

        $this->assertSame('Bearer mock-token', $paymentRequest->getHeaderLine('Authorization'));
        $this->assertSame('PARTNER001', $paymentRequest->getHeaderLine('X-PARTNER-ID'));
        $this->assertSame('00001', $paymentRequest->getHeaderLine('CHANNEL-ID'));
        $this->assertSame('123456789012345678901234567890123456', $paymentRequest->getHeaderLine('X-EXTRENAL-ID'));
        $this->assertSame($expectedSignature, $signature);
    }

    public function test_access_token_is_cached_between_requests(): void
    {
        $history = [];
        $mock = new MockHandler([
            new Response(200, [], json_encode(['accessToken' => 'first-token', 'expiresIn' => 120])),
            new Response(200, [], json_encode(['responseCode' => '2006000'])),
            new Response(200, [], json_encode(['responseCode' => '2006000'])),
        ]);

        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        $client = new Client(['handler' => $stack, 'base_uri' => 'https://sandbox.partner.api.bri.co.id']);
        $bri = new BriApiClient(
            clientId: 'CLIENT123',
            clientSecret: 'SECRET123',
            privateKey: $this->generatePrivateKey(),
            partnerId: 'PARTNER001',
            channelId: '00001',
            sandbox: true,
            httpClient: $client
        );

        $payload = [
            'partnerReferenceNo' => '092783527859',
            'qrContent' => '8505...',
            'amount' => ['value' => '1200.00', 'currency' => 'IDR'],
        ];

        $bri->createQrCpmPayment($payload, 'EXT-1');
        $bri->createQrCpmPayment($payload, 'EXT-2');

        // One token request + two payment requests
        $this->assertCount(3, $history);
        $this->assertSame('/snap/v1.0/access-token/b2b', $history[0]['request']->getUri()->getPath());
    }

    private function generatePrivateKey(): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $privateKey);
        return $privateKey;
    }
}
