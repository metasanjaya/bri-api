<?php

namespace MetaSanjaya\BriApi;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use RuntimeException;

class BriApiClient
{
    private const SANDBOX_URL = 'https://sandbox.partner.api.bri.co.id';
    private const PRODUCTION_URL = 'https://partner.api.bri.co.id';

    private const TOKEN_ENDPOINT = '/snap/v1.0/access-token/b2b';
    private const PAYMENT_ENDPOINT = '/v1.0/qr-dynamic-cpm/qr-cpm-payment';
    private const CANCEL_ENDPOINT = '/v1.0/qr-dynamic-cpm/qr-cpm-cancel';

    private string $clientId;
    private string $clientSecret;
    private string $privateKey;
    private string $partnerId;
    private string $channelId;
    private string $baseUrl;
    private ?string $accessToken = null;
    private int $tokenExpiresAt = 0;
    private Client $httpClient;

    public function __construct(
        string $clientId,
        string $clientSecret,
        string $privateKey,
        string $partnerId,
        string $channelId,
        bool $sandbox = true,
        ?Client $httpClient = null
    ) {
        $this->clientId = $clientId;
        $this->clientSecret = $clientSecret;
        $this->privateKey = $privateKey;
        $this->partnerId = $partnerId;
        $this->channelId = $channelId;
        $this->baseUrl = $sandbox ? self::SANDBOX_URL : self::PRODUCTION_URL;
        $this->httpClient = $httpClient ?? new Client([
            'base_uri' => $this->baseUrl,
            'timeout' => 30,
        ]);
    }

    /**
     * Retrieve and cache SNAP OAuth token (client_credentials).
     */
    public function getAccessToken(): string
    {
        if ($this->accessToken && time() < ($this->tokenExpiresAt - 60)) {
            return $this->accessToken;
        }

        $timestamp = $this->timestamp();
        $signature = SignatureGenerator::generateRsaSignature(
            $this->clientId,
            $timestamp,
            $this->privateKey
        );

        $response = $this->httpClient->post(self::TOKEN_ENDPOINT, [
            'headers' => [
                'Content-Type' => 'application/json',
                'X-SIGNATURE' => $signature,
                'X-CLIENT-KEY' => $this->clientId,
                'X-TIMESTAMP' => $timestamp,
            ],
            'json' => [
                'grantType' => 'client_credentials',
            ],
        ]);

        $data = json_decode((string) $response->getBody(), true);
        if (!isset($data['accessToken'])) {
            throw new RuntimeException('SNAP access token not returned by BRI API.');
        }

        $expiresIn = isset($data['expiresIn']) ? (int) $data['expiresIn'] : 900;
        $this->accessToken = $data['accessToken'];
        $this->tokenExpiresAt = time() + $expiresIn;

        return $this->accessToken;
    }

    /**
     * Create Dynamic CPM QR Payment.
     *
     * @param array $payload Request payload as per BRI docs.
     * @param string $externalId Unique external ID for idempotency (X-EXTRENAL-ID header).
     */
    public function createQrCpmPayment(array $payload, string $externalId): array
    {
        return $this->signedRequest('POST', self::PAYMENT_ENDPOINT, $payload, $externalId);
    }

    /**
     * Cancel Dynamic CPM QR Payment.
     *
     * @param array $payload Request payload per BRI docs.
     * @param string $externalId Unique external ID for idempotency (X-EXTRENAL-ID header).
     */
    public function cancelQrCpmPayment(array $payload, string $externalId): array
    {
        return $this->signedRequest('POST', self::CANCEL_ENDPOINT, $payload, $externalId);
    }

    /**
     * Set base URL manually (e.g., for staging).
     */
    public function setBaseUrl(string $url): void
    {
        $this->baseUrl = rtrim($url, '/');
        $this->httpClient = new Client(['base_uri' => $this->baseUrl, 'timeout' => 30]);
    }

    /**
     * Compose and send a signed SNAP request (HMAC-SHA512).
     *
     * @throws GuzzleException
     */
    private function signedRequest(string $method, string $path, array $payload, string $externalId): array
    {
        $token = $this->getAccessToken();
        $timestamp = $this->timestamp();
        $fullUrl = $this->baseUrl . $path;

        $bodyString = !empty($payload)
            ? json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            : '';

        $signature = SignatureGenerator::generateHmacSignature(
            $method,
            $fullUrl,
            $token,
            $timestamp,
            $this->clientSecret,
            $bodyString
        );

        $headers = [
            'Authorization' => "Bearer {$token}",
            'X-TIMESTAMP' => $timestamp,
            'X-SIGNATURE' => $signature,
            'X-PARTNER-ID' => $this->partnerId,
            'CHANNEL-ID' => $this->channelId,
            'X-EXTRENAL-ID' => $externalId,
            'Content-Type' => 'application/json',
        ];

        $options = [
            'headers' => $headers,
        ];

        if ($bodyString !== '') {
            $options['body'] = $bodyString;
        }

        $response = $this->httpClient->request($method, $path, $options);

        return json_decode((string) $response->getBody(), true);
    }

    private function timestamp(): string
    {
        return SignatureGenerator::utcTimestamp();
    }
}
