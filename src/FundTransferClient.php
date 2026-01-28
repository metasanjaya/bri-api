<?php

namespace MetaSanjaya\BriApi;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use RuntimeException;

class FundTransferClient
{
    private const SANDBOX_URL = 'https://sandbox.partner.api.bri.co.id';
    private const PRODUCTION_URL = 'https://partner.api.bri.co.id';
    private const TOKEN_ENDPOINT = '/oauth/client_credential/accesstoken';

    // Internal v3.1
    private const INTERNAL_BASE = '/v3.1/transfer/internal';
    private const INTERNAL_ACCOUNTS = '/v3.1/transfer/internal/accounts';
    private const INTERNAL_STATUS = '/v3.1/transfer/internal/status';
    private const INTERNAL_BANK_STATEMENT = '/v3.1/transfer/internal/bank-statement-status';
    private const INTERNAL_RECON = '/v3.1/transfer/internal/reconciliation';

    // External v2.0
    private const EXTERNAL_BASE = '/v2/transfer/external';
    private const EXTERNAL_ACCOUNTS = '/v2/transfer/external/accounts';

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
     * Account validation for internal transfer.
     */
    public function validateInternalAccount(string $sourceAccount, string $beneficiaryAccount): array
    {
        $payload = [
            'sourceAccount' => $sourceAccount,
            'beneficiaryAccount' => $beneficiaryAccount,
        ];

        return $this->signedRequest('POST', self::INTERNAL_ACCOUNTS, $payload);
    }

    /**
     * Internal transfer between BRI accounts.
     */
    public function transferInternal(array $payload): array
    {
        return $this->signedRequest('POST', self::INTERNAL_BASE, $payload);
    }

    /**
     * Check internal transfer status by noReferral.
     */
    public function checkInternalStatus(string $noReferral): array
    {
        return $this->signedRequest('POST', self::INTERNAL_STATUS, ['noReferral' => $noReferral]);
    }

    /**
     * Account validation for external transfer.
     */
    public function validateExternalAccount(string $bankCode, string $beneficiaryAccount): array
    {
        $query = http_build_query([
            'bankcode' => $bankCode,
            'beneficiaryaccount' => $beneficiaryAccount,
        ]);
        return $this->signedRequest('GET', self::EXTERNAL_ACCOUNTS . '?' . $query);
    }

    /**
     * Transfer from BRI to another bank.
     */
    public function transferExternal(array $payload): array
    {
        return $this->signedRequest('POST', self::EXTERNAL_BASE, $payload);
    }

    /**
     * Set custom base URL (staging, mock, etc).
     */
    public function setBaseUrl(string $url): void
    {
        $this->baseUrl = rtrim($url, '/');
        $this->httpClient = new Client(['base_uri' => $this->baseUrl, 'timeout' => 30]);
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
            'BRI-Timestamp' => $timestamp,
            'BRI-Signature' => $signature,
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
            throw new RuntimeException('Fund Transfer access token not returned by BRI API.');
        }

        $this->accessToken = $data['access_token'];
        $this->tokenExpiresAt = time() + ($data['expires_in'] ?? 1800);

        return $this->accessToken;
    }
}
