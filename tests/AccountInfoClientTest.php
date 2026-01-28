<?php

namespace Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use MetaSanjaya\BriApi\AccountInfoClient;
use MetaSanjaya\BriApi\SignatureGenerator;
use PHPUnit\Framework\TestCase;

class AccountInfoClientTest extends TestCase
{
    public function test_signature_uses_path_only_when_full_url_given(): void
    {
        $signature = SignatureGenerator::generateBrivaSignature(
            'https://sandbox.partner.api.bri.co.id/v2/inquiry/020601000255504',
            'GET',
            'Bearer token',
            '2026-01-28T08:00:00.000Z',
            'CKEY',
            ''
        );

        $expected = base64_encode(hash_hmac(
            'sha256',
            'path=/v2/inquiry/020601000255504&verb=GET&token=Bearer token&timestamp=2026-01-28T08:00:00.000Z&body=',
            'CKEY',
            true
        ));

        $this->assertSame($expected, $signature);
    }

    public function test_account_info_request_sends_signed_headers(): void
    {
        $history = [];
        $mock = new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'mock-token', 'expires_in' => 1800])),
            new Response(200, [], json_encode(['accountNumber' => '020601000255504', 'balance' => '1000.00'])),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        $client = new Client(['handler' => $stack, 'base_uri' => 'https://sandbox.partner.api.bri.co.id']);
        $ai = new AccountInfoClient('CKEY', 'CSECRET', sandbox: true, httpClient: $client);

        $ai->get('020601000255504');

        $req = $history[1]['request'];
        $timestamp = $req->getHeaderLine('BRI-Timestamp');
        $signature = $req->getHeaderLine('BRI-Signature');

        $expected = SignatureGenerator::generateBrivaSignature(
            'https://sandbox.partner.api.bri.co.id/v2/inquiry/020601000255504',
            'GET',
            'Bearer mock-token',
            $timestamp,
            'CKEY',
            ''
        );

        $this->assertSame($expected, $signature);
        $this->assertSame('Bearer mock-token', $req->getHeaderLine('Authorization'));
    }
}
