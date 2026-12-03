<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class FcmClient
{
    private const MESSAGING_SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const DEFAULT_TOKEN_URI = 'https://oauth2.googleapis.com/token';

    public function isConfigured(): bool
    {
        $config = config('services.firebase', []);
        if (! ($config['enabled'] ?? false)) {
            return false;
        }

        return $this->resolveCredentials($config) !== null;
    }

    public function accessToken(bool $forceRefresh = false): string
    {
        $creds = $this->requireCredentials();
        $cacheKey = 'fcm_access_token:'.sha1($creds['project_id'].'|'.$creds['client_email']);

        if (! $forceRefresh) {
            $cached = Cache::get($cacheKey);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        $now = time();
        $header = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $claim = $this->base64UrlEncode(json_encode([
            'iss' => $creds['client_email'],
            'scope' => self::MESSAGING_SCOPE,
            'aud' => $creds['token_uri'],
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR));

        $signature = '';
        if (! @openssl_sign("{$header}.{$claim}", $signature, $creds['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Failed to sign Firebase JWT assertion with service account private key.');
        }

        $jwt = "{$header}.{$claim}.".$this->base64UrlEncode($signature);

        $response = Http::asForm()->timeout(10)->post($creds['token_uri'], [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ]);

        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw new \RuntimeException('Failed to obtain Firebase OAuth2 token: HTTP '.$response->status());
        }

        $ttl = max(60, (int) ($response->json('expires_in') ?? 3600) - 300);
        Cache::put($cacheKey, $token, $ttl);

        return $token;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function send(
        string $token,
        string $title,
        string $body,
        array $data = [],
        ?string $clickUrl = null,
        bool $validateOnly = false,
    ): FcmSendResult {
        $creds = $this->requireCredentials();
        $endpoint = "https://fcm.googleapis.com/v1/projects/{$creds['project_id']}/messages:send";

        $stringData = [];
        foreach ($data as $key => $value) {
            $stringData[(string) $key] = is_scalar($value) || $value === null
                ? (string) $value
                : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }

        $message = [
            'token' => $token,
            'notification' => [
                'title' => $title,
                'body' => $body,
            ],
            'android' => [
                'priority' => 'HIGH',
                'notification' => [
                    'channel_id' => 'crm_tasks',
                    'sound' => 'default',
                    'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
                ],
            ],
            'apns' => [
                'headers' => [
                    'apns-priority' => '10',
                ],
                'payload' => [
                    'aps' => [
                        'sound' => 'default',
                    ],
                ],
            ],
        ];

        if ($stringData !== []) {
            $message['data'] = $stringData;
        }

        // FCM HTTP v1 rejects non-HTTPS webpush links with 400 INVALID_ARGUMENT even for mobile tokens.
        if ($clickUrl !== null && str_starts_with($clickUrl, 'https://')) {
            $message['webpush'] = [
                'fcm_options' => [
                    'link' => $clickUrl,
                ],
            ];
        }

        $payload = ['message' => $message];
        if ($validateOnly) {
            $payload['validate_only'] = true;
        }

        try {
            $response = $this->postMessage($endpoint, $this->accessToken(), $payload);
            if ($response->status() === 401) {
                $response = $this->postMessage($endpoint, $this->accessToken(forceRefresh: true), $payload);
            }
        } catch (ConnectionException $e) {
            return FcmSendResult::failed(null, 'CONNECTION_ERROR', $e->getMessage(), retryable: true);
        }

        $status = $response->status();
        if ($response->successful()) {
            return FcmSendResult::sent($status);
        }

        $json = $response->json();
        $errorStatus = is_array($json) ? ($json['error']['status'] ?? null) : null;
        $errorMessage = is_array($json) ? ($json['error']['message'] ?? null) : null;
        $fcmErrorCode = null;

        if (is_array($json['error']['details'] ?? null)) {
            foreach ($json['error']['details'] as $detail) {
                if (
                    is_array($detail)
                    && str_contains((string) ($detail['@type'] ?? ''), 'FcmError')
                    && is_string($detail['errorCode'] ?? null)
                    && $detail['errorCode'] !== ''
                ) {
                    $fcmErrorCode = $detail['errorCode'];
                    break;
                }
            }
        }

        $code = $fcmErrorCode ?? (is_string($errorStatus) ? $errorStatus : null);
        $isInvalidRegistrationToken = $code === 'INVALID_ARGUMENT'
            && is_string($errorMessage)
            && str_contains(strtolower($errorMessage), 'registration token');

        if ($code === 'UNREGISTERED' || $code === 'SENDER_ID_MISMATCH' || $isInvalidRegistrationToken) {
            return FcmSendResult::unregistered(
                $status,
                $code,
                is_string($errorMessage) ? $errorMessage : null,
            );
        }

        $retryable = $status === 429 || $status >= 500;

        return FcmSendResult::failed(
            $status,
            $code,
            is_string($errorMessage) ? $errorMessage : null,
            $retryable,
        );
    }

    /**
     * @return array{project_id: string, client_email: string, fcm_reachable: bool, detail: string}
     */
    public function check(): array
    {
        $creds = $this->requireCredentials();
        $this->accessToken(forceRefresh: true);

        $result = $this->send(
            token: 'dummy_token_for_check',
            title: 'Check',
            body: 'FCM connectivity check',
            validateOnly: true,
        );

        $reachable = $result->isSent()
            || ($result->httpStatus === 400 && ($result->errorCode === 'INVALID_ARGUMENT' || $result->isUnregistered()));

        $detail = $reachable
            ? 'OAuth2 token obtained and FCM HTTP v1 endpoint accepted validate_only request.'
            : sprintf(
                'HTTP %s (%s): %s',
                $result->httpStatus ?? '-',
                $result->errorCode ?? 'unknown',
                $result->errorMessage ?? 'no response detail',
            );

        return [
            'project_id' => $creds['project_id'],
            'client_email' => $creds['client_email'],
            'fcm_reachable' => $reachable,
            'detail' => $detail,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postMessage(string $endpoint, string $accessToken, array $payload): Response
    {
        return Http::withToken($accessToken)->acceptJson()->timeout(10)->post($endpoint, $payload);
    }

    /**
     * @return array{project_id: string, client_email: string, private_key: string, token_uri: string}
     */
    private function requireCredentials(): array
    {
        $creds = $this->resolveCredentials(config('services.firebase', []));
        if ($creds === null) {
            throw new \RuntimeException('Firebase credentials are missing or invalid.');
        }

        return $creds;
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array{project_id: string, client_email: string, private_key: string, token_uri: string}|null
     */
    private function resolveCredentials(array $config): ?array
    {
        $raw = null;

        $credentialsJson = $config['credentials_json'] ?? null;
        if (is_string($credentialsJson) && trim($credentialsJson) !== '') {
            $trimmed = trim($credentialsJson);
            if (str_starts_with($trimmed, '{')) {
                $raw = $trimmed;
            } else {
                $decoded = base64_decode($trimmed, true);
                if ($decoded !== false) {
                    $raw = $decoded;
                }
            }
        } elseif (is_string($config['credentials'] ?? null) && trim($config['credentials']) !== '') {
            $path = trim($config['credentials']);
            if (! str_starts_with($path, '/')) {
                $path = base_path($path);
            }
            if (is_file($path) && is_readable($path)) {
                $contents = @file_get_contents($path);
                if ($contents !== false) {
                    $raw = $contents;
                }
            }
        }

        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $parsed = json_decode($raw, true);
        if (! is_array($parsed)) {
            return null;
        }

        $projectId = trim((string) (($config['project_id'] ?? null) ?: ($parsed['project_id'] ?? '')));
        $clientEmail = trim((string) ($parsed['client_email'] ?? ''));
        $privateKey = (string) ($parsed['private_key'] ?? '');
        $tokenUri = trim((string) ($parsed['token_uri'] ?? '')) ?: self::DEFAULT_TOKEN_URI;

        if ($projectId === '' || $clientEmail === '' || trim($privateKey) === '') {
            return null;
        }

        return [
            'project_id' => $projectId,
            'client_email' => $clientEmail,
            'private_key' => $privateKey,
            'token_uri' => $tokenUri,
        ];
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
