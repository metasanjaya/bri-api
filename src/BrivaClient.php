<?php

namespace MetaSanjaya\BriApi;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use RuntimeException;

class BrivaClient
{
    private const SANDBOX_URL = 'https://sandbox.partner.api.bri.co.id';
    private const PRODUCTION_URL = 'https://partner.api.bri.co.id';
    private const TOKEN_ENDPOINT = '/oauth/client_credential/accesstoken';

    private const CREATE_ENDPOINT = '/v1/briva';
    private const UPDATE_ENDPOINT = '/v1/briva';
    private const STATUS_ENDPOINT = '/v1/briva/status';
    private const REPORT_ENDPOINT = '/v1/briva/report';
    private const REPORT_TIME_ENDPOINT = '/v1/briva/report_time';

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
     * Create BRIVA virtual account.
     */
    public function create(array $payload): array
    {
        return $this->signedRequest('POST', self::CREATE_ENDPOINT, $payload);
    }

    /**
     * Update BRIVA virtual account.
     */
    public function update(array $payload): array
    {
        return $this->signedRequest('PUT', self::UPDATE_ENDPOINT, $payload);
    }

    /**
     * Update BRIVA virtual account status (close/open).
     */
    public function updateStatus(array $payload): array
    {
        return $this->signedRequest('PUT', self::STATUS_ENDPOINT, $payload);
    }

    /**
     * Delete BRIVA virtual account.
     */
    public function delete(string $institutionCode, string $brivaNo, string $custCode): array
    {
        $path = $this->buildAccountPath($institutionCode, $brivaNo, $custCode);
        return $this->signedRequest('DELETE', $path);
    }

    /**
     * Get BRIVA virtual account detail.
     */
    public function get(string $institutionCode, string $brivaNo, string $custCode): array
    {
        $path = $this->buildAccountPath($institutionCode, $brivaNo, $custCode);
        return $this->signedRequest('GET', $path);
    }

    /**
     * Get BRIVA report by date (yyyyMMdd).
     */
    public function getReportByDate(string $institutionCode, string $brivaNo, string $startDate, string $endDate): array
    {
        $path = sprintf('%s/%s/%s/%s/%s', self::REPORT_ENDPOINT, $institutionCode, $brivaNo, $startDate, $endDate);
        return $this->signedRequest('GET', $path);
    }

    /**
     * Get BRIVA report by time (yyyyMMddHHmmss).
     */
    public function getReportByTime(
        string $institutionCode,
        string $brivaNo,
        string $startDateTime,
        string $endDateTime
    ): array {
        $path = sprintf(
            '%s/%s/%s/%s/%s',
            self::REPORT_TIME_ENDPOINT,
            $institutionCode,
            $brivaNo,
            $startDateTime,
            $endDateTime
        );
        return $this->signedRequest('GET', $path);
    }

    /**
     * Manually set base URL (e.g., staging).
     */
    public function setBaseUrl(string $url): void
    {
        $this->baseUrl = rtrim($url, '/');
        $this->httpClient = new Client(['base_uri' => $this->baseUrl, 'timeout' => 30]);
    }

    /**
     * Verify push notification signature sent by BRI.
     */
    public function verifyNotificationSignature(
        string $signature,
        string $url,
        string $verb,
        string $token,
        string $timestamp,
        string $body = ''
    ): bool {
        return SignatureGenerator::verifyBrivaSignature(
            $signature,
            $url,
            $verb,
            $token,
            $timestamp,
            $this->clientId,
            $body
        );
    }

    private function buildAccountPath(string $institutionCode, string $brivaNo, string $custCode): string
    {
        return sprintf('/v1/briva/%s/%s/%s', $institutionCode, $brivaNo, $custCode);
    }

    /**
     * Compose and send signed request.
     *
     * @throws GuzzleException
     */
    private function signedRequest(string $method, string $path, array $payload = []): array
    {
        $token = $this->getAccessToken();
        $timestamp = SignatureGenerator::utcTimestamp();
        $fullUrl = $this->baseUrl . $path;

        $body = !empty($payload)
            ? json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            : '';

        $signature = SignatureGenerator::generateBrivaSignature(
            $fullUrl,
            $method,
            "Bearer {$token}",
            $timestamp,
            $this->clientId,
            $body
        );

        $headers = [
            'Authorization' => "Bearer {$token}",
            'BRI-Signature' => $signature,
            'BRI-Timestamp' => $timestamp,
            'Content-Type' => 'application/json',
        ];

        $options = ['headers' => $headers];
        if ($body !== '') {
            $options['body'] = $body;
        }

        $response = $this->httpClient->request($method, $path, $options);

        return json_decode((string) $response->getBody(), true);
    }

    /**
     * Retrieve OAuth client credentials token.
     */
    private function getAccessToken(): string
    {
        if ($this->accessToken && time() < ($this->tokenExpiresAt - 300)) {
            return $this->accessToken;
        }

        $response = $this->httpClient->post(self::TOKEN_ENDPOINT, [
            'headers' => [
                'Content-Type' => 'application/x-www-form-urlencoded',
            ],
            'form_params' => [
                'grant_type' => 'client_credentials',
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
            ],
        ]);

        $data = json_decode((string) $response->getBody(), true);
        if (!isset($data['access_token'])) {
            throw new RuntimeException('BRIVA access token not returned by BRI API.');
        }

        $this->accessToken = $data['access_token'];
        $this->tokenExpiresAt = time() + ($data['expires_in'] ?? 1800);

        return $this->accessToken;
    }
}
