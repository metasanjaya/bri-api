<?php

namespace MetaSanjaya\BriApi;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use RuntimeException;

class AccountInfoClient
{
    private const SANDBOX_URL = 'https://sandbox.partner.api.bri.co.id';
    private const PRODUCTION_URL = 'https://partner.api.bri.co.id';
    private const TOKEN_ENDPOINT = '/oauth/client_credential/accesstoken';
    private const INQUIRY_ENDPOINT = '/v2/inquiry';

    private string $clientId;
    private string $clientSecret;
    private string $baseUrl;
    private ?string $accessToken = null;
    private int $tokenExpiresAt = 0;
    private Client $httpClient;

    public function __construct(
        string $clientId,
        string $clientSecret,
        bool $sandbox = true,
        ?Client $httpClient = null
    ) {
        $this->clientId = $clientId;
        $this->clientSecret = $clientSecret;
        $this->baseUrl = $sandbox ? self::SANDBOX_URL : self::PRODUCTION_URL;
        $this->httpClient = $httpClient ?? new Client([
            'base_uri' => $this->baseUrl,
            'timeout' => 30,
        ]);
    }

    /**
     * Get account information (balance).
     *
     * @param string $accountNumber
     * @return array
     * @throws GuzzleException
     */
    public function get(string $accountNumber): array
    {
        $token = $this->getAccessToken();
        $timestamp = SignatureGenerator::utcTimestamp();
        $path = self::INQUIRY_ENDPOINT . '/' . $accountNumber;
        $fullUrl = $this->baseUrl . $path;

        $signature = SignatureGenerator::generateBrivaSignature(
            $fullUrl,
            'GET',
            "Bearer {$token}",
            $timestamp,
            $this->clientId,
            ''
        );

        $headers = [
            'Authorization' => "Bearer {$token}",
            'BRI-Timestamp' => $timestamp,
            'BRI-Signature' => $signature,
            'Content-Type' => 'application/json',
        ];

        $response = $this->httpClient->get($path, ['headers' => $headers]);

        return json_decode((string) $response->getBody(), true);
    }

    /**
     * Set custom base URL (staging, mock).
     */
    public function setBaseUrl(string $url): void
    {
        $this->baseUrl = rtrim($url, '/');
        $this->httpClient = new Client(['base_uri' => $this->baseUrl, 'timeout' => 30]);
    }

    /**
     * Retrieve OAuth token.
     */
    private function getAccessToken(): string
    {
        if ($this->accessToken && time() < ($this->tokenExpiresAt - 300)) {
            return $this->accessToken;
        }

        $response = $this->httpClient->post(self::TOKEN_ENDPOINT, [
            'headers' => ['Content-Type' => 'application/x-www-form-urlencoded'],
            'form_params' => [
                'grant_type' => 'client_credentials',
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
            ],
        ]);

        $data = json_decode((string) $response->getBody(), true);
        if (!isset($data['access_token'])) {
            throw new RuntimeException('AccountInfo access token not returned by BRI API.');
        }

        $this->accessToken = $data['access_token'];
        $this->tokenExpiresAt = time() + ($data['expires_in'] ?? 1800);

        return $this->accessToken;
    }
}
