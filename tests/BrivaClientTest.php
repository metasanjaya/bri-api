<?php

namespace Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use MetaSanjaya\BriApi\BrivaClient;
use MetaSanjaya\BriApi\SignatureGenerator;
use PHPUnit\Framework\TestCase;

class BrivaClientTest extends TestCase
{
    public function test_generate_briva_signature_matches_expected(): void
    {
        $url = 'https://sandbox.partner.api.bri.co.id/v1/briva';
        $verb = 'POST';
        $token = 'Bearer ABC123';
        $timestamp = '2021-08-26T09:40:48.818Z';
        $consumerKey = 'CLIENTKEY';
        $body = '{"foo":"bar"}';

        $pathOnly = parse_url($url, PHP_URL_PATH);
        $expected = base64_encode(hash_hmac(
            'sha256',
            "path={$pathOnly}&verb={$verb}&token={$token}&timestamp={$timestamp}&body={$body}",
            $consumerKey,
            true
        ));

        $this->assertSame(
            $expected,
            SignatureGenerator::generateBrivaSignature($url, $verb, $token, $timestamp, $consumerKey, $body)
        );
    }

    public function test_briva_client_sends_signed_headers(): void
    {
        $history = [];
        $mock = new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'mock-briva-token', 'expires_in' => 1800])),
            new Response(200, [], json_encode(['status' => 'success'])),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        $client = new Client(['handler' => $stack, 'base_uri' => 'https://sandbox.partner.api.bri.co.id']);

        $briva = new BrivaClient(
            clientId: 'CLIENTKEY',
            clientSecret: 'CLIENTSECRET',
            sandbox: true,
            httpClient: $client
        );

        $payload = [
            'institutionCode' => 'J104408',
            'brivaNo' => '77777',
            'custCode' => '1234567890',
            'nama' => 'John Doe',
            'amount' => '10000',
            'keterangan' => 'Test BRIVA',
            'expiredDate' => '20210910120000',
        ];

        $briva->create($payload);

        $this->assertCount(2, $history);

        $req = $history[1]['request'];
        $timestamp = $req->getHeaderLine('BRI-Timestamp');
        $signature = $req->getHeaderLine('BRI-Signature');

        $expectedSignature = SignatureGenerator::generateBrivaSignature(
            'https://sandbox.partner.api.bri.co.id/v1/briva',
            'POST',
            'Bearer mock-briva-token',
            $timestamp,
            'CLIENTKEY',
            (string) $req->getBody()
        );

        $this->assertSame('Bearer mock-briva-token', $req->getHeaderLine('Authorization'));
        $this->assertSame($expectedSignature, $signature);
        $this->assertSame('application/json', $req->getHeaderLine('Content-Type'));
    }
}
