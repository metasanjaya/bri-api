<?php

namespace Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use MetaSanjaya\BriApi\FundTransferClient;
use MetaSanjaya\BriApi\SignatureGenerator;
use PHPUnit\Framework\TestCase;

class FundTransferClientTest extends TestCase
{
    public function test_internal_transfer_signature_headers(): void
    {
        $history = [];
        $mock = new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'mock-token', 'expires_in' => 1800])),
            new Response(200, [], json_encode(['responseCode' => '0200'])),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        $client = new Client(['handler' => $stack, 'base_uri' => 'https://sandbox.partner.api.bri.co.id']);
        $ft = new FundTransferClient('CLIENTKEY', 'CLIENTSECRET', sandbox: true, httpClient: $client);

        $payload = [
            'noReferral' => '20210202126111111111',
            'sourceAccount' => '020601000255504',
            'beneficiaryAccount' => '020601006031306',
            'amount' => '10000.00',
            'feeType' => 'OUR',
            'transactionDateTime' => '09-03-2021 15:08:00',
            'remark' => 'REMARK TEST',
        ];

        $ft->transferInternal($payload);

        $this->assertCount(2, $history);
        $req = $history[1]['request'];
        $timestamp = $req->getHeaderLine('BRI-Timestamp');
        $signature = $req->getHeaderLine('BRI-Signature');

        $expected = SignatureGenerator::generateBrivaSignature(
            'https://sandbox.partner.api.bri.co.id/v3.1/transfer/internal',
            'POST',
            'Bearer mock-token',
            $timestamp,
            'CLIENTKEY',
            (string) $req->getBody()
        );

        $this->assertSame($expected, $signature);
        $this->assertSame('Bearer mock-token', $req->getHeaderLine('Authorization'));
    }

    public function test_external_account_validation_query_signature(): void
    {
        $history = [];
        $mock = new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'mock-token', 'expires_in' => 1800])),
            new Response(200, [], json_encode(['responseCode' => '0100'])),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        $client = new Client(['handler' => $stack, 'base_uri' => 'https://sandbox.partner.api.bri.co.id']);
        $ft = new FundTransferClient('CLIENTKEY', 'CLIENTSECRET', sandbox: true, httpClient: $client);

        $ft->validateExternalAccount('014', '1234567890');

        $req = $history[1]['request'];
        $timestamp = $req->getHeaderLine('BRI-Timestamp');
        $signature = $req->getHeaderLine('BRI-Signature');
        $url = 'https://sandbox.partner.api.bri.co.id/v2/transfer/external/accounts?bankcode=014&beneficiaryaccount=1234567890';

        $expected = SignatureGenerator::generateBrivaSignature(
            $url,
            'GET',
            'Bearer mock-token',
            $timestamp,
            'CLIENTKEY',
            ''
        );

        $this->assertSame($expected, $signature);
    }
}
