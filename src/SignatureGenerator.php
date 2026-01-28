<?php

namespace MetaSanjaya\BriApi;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use RuntimeException;

class SignatureGenerator
{
    /**
     * Generate RSA SHA256 signature for SNAP access-token endpoint.
     *
     * stringToSign = clientId + "|" + timestamp
     */
    public static function generateRsaSignature(string $clientId, string $timestamp, string $privateKeyPem): string
    {
        $privateKey = openssl_pkey_get_private($privateKeyPem);
        if ($privateKey === false) {
            throw new RuntimeException('Invalid private key provided for SNAP signature generation.');
        }

        $stringToSign = "{$clientId}|{$timestamp}";
        $signature = '';

        if (!openssl_sign($stringToSign, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Failed to generate RSA signature for SNAP.');
        }

        return base64_encode($signature);
    }

    /**
     * Generate HMAC SHA512 signature for authenticated SNAP requests.
     *
     * stringToSign = METHOD:URL:AccessToken:BodyHash:Timestamp
     */
    public static function generateHmacSignature(
        string $method,
        string $url,
        string $accessToken,
        string $timestamp,
        string $clientSecret,
        ?string $body = ''
    ): string {
        $normalizedBody = self::minifyJson($body ?? '');
        $bodyHash = hash('sha256', $normalizedBody ?? '');

        $stringToSign = strtoupper($method) . ':' . $url . ':' . $accessToken . ':' . $bodyHash . ':' . $timestamp;

        return hash_hmac('sha512', $stringToSign, $clientSecret);
    }
    /**
     * Generate BRIVA signature (HMAC-SHA256 then Base64) for non-SNAP BRIVA APIs.
     *
     * stringToSign = path={URL}&verb={VERB}&token={TOKEN}&timestamp={TIMESTAMP}&body={BODY}
     * Key          = consumerKey
     */
    public static function generateBrivaSignature(
        string $url,
        string $verb,
        string $token,
        string $timestamp,
        string $consumerKey,
        string $body = ''
    ): string {
        $path = self::extractPath($url);
        $stringToSign = "path={$path}&verb=" . strtoupper($verb) . "&token={$token}&timestamp={$timestamp}&body={$body}";
        $raw = hash_hmac('sha256', $stringToSign, $consumerKey, true);
        return base64_encode($raw);
    }

    /**
     * Verify BRIVA signature (constant-time).
     */
    public static function verifyBrivaSignature(
        string $signature,
        string $url,
        string $verb,
        string $token,
        string $timestamp,
        string $consumerKey,
        string $body = ''
    ): bool {
        $expected = self::generateBrivaSignature($url, $verb, $token, $timestamp, $consumerKey, $body);
        return hash_equals($expected, $signature);
    }
    /**
     * Extract path from URL; if no scheme/host present, return as-is.
     */
    private static function extractPath(string $url): string
    {
        $parts = parse_url($url);
        if ($parts === false) {
            return $url;
        }
        $path = $parts['path'] ?? '';
        if (isset($parts['query']) && $parts['query'] !== '') {
            $path .= '?' . $parts['query'];
        }
        return $path !== '' ? $path : $url;
    }

    /**
     * Normalize JSON string (minify) to ensure deterministic hashing.
     */
    public static function minifyJson(string $body): ?string
    {
        $trimmed = trim($body);
        if ($trimmed === '') {
            return '';
        }

        $decoded = json_decode($trimmed, true);
        if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
            // Non‑JSON payload; return original trimmed string
            return $trimmed;
        }

        return json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Utility for generating ISO8601 timestamps with millisecond precision in UTC.
     */
    public static function utcTimestamp(DateTimeInterface $now = null): string
    {
        $time = $now ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
        return $time->format('Y-m-d\TH:i:s.vP');
    }
}
