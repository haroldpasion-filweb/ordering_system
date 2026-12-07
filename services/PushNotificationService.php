<?php

declare(strict_types=1);

namespace app\services;

use Yii;
use yii\web\Response;

/**
 * Registers mobile device tokens and delivers push messages through Firebase Cloud Messaging (HTTP v1).
 * Sending is a no-op until `fcmServiceAccountFile` points to a Firebase service-account JSON file.
 */
final class PushNotificationService
{
    private const MAX_TOKENS_PER_USER = 5;
    private const MAX_USERS_PER_SEND = 50;
    private const MAX_TOKENS_PER_SEND = 100;
    private const TIMEOUT_SECONDS = 3;
    private const MAX_ATTEMPTS = 3;
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    /** @var (callable(string, array<string, mixed>, list<string>, bool): array{int, string})|null Test seam replacing the HTTP call. */
    public static $transport = null;
    public static int $retryDelayMs = 300;

    public static function register(int $userId, string $token, string $platform = 'android'): void
    {
        $now = time();
        $db = Yii::$app->db;
        $db->createCommand()->upsert('{{%device_token}}', [
            'user_id' => $userId,
            'token' => $token,
            'platform' => $platform,
            'created_at' => $now,
            'updated_at' => $now,
        ], ['user_id' => $userId, 'platform' => $platform, 'updated_at' => $now])->execute();

        $stale = $db->createCommand(
            'SELECT id FROM {{%device_token}} WHERE user_id = :user ORDER BY updated_at DESC, id DESC LIMIT 100 OFFSET ' . self::MAX_TOKENS_PER_USER,
            [':user' => $userId],
        )->queryColumn();
        if ($stale !== []) {
            $db->createCommand()->delete('{{%device_token}}', ['id' => $stale])->execute();
        }
    }

    public static function unregister(int $userId, string $token): void
    {
        Yii::$app->db->createCommand()->delete('{{%device_token}}', ['user_id' => $userId, 'token' => $token])->execute();
    }

    public static function isConfigured(): bool
    {
        $file = (string) (Yii::$app->params['fcmServiceAccountFile'] ?? '');

        return $file !== '' && is_readable($file);
    }

    /**
     * @param list<int|string> $userIds
     * @param array<string, string> $data
     */
    public static function sendToUsers(array $userIds, string $title, string $body, array $data = []): void
    {
        if ($userIds === [] || !self::isConfigured()) {
            return;
        }
        $userIds = array_slice(array_values(array_unique(array_map('intval', $userIds))), 0, self::MAX_USERS_PER_SEND);
        $deliver = static function () use ($userIds, $title, $body, $data): void {
            try {
                self::deliver($userIds, $title, $body, $data);
            } catch (\Throwable $error) {
                Yii::error($error->getMessage(), 'push');
            }
        };
        // Push after the API response is flushed so FCM latency never delays the request.
        if (Yii::$app instanceof \yii\web\Application) {
            Yii::$app->response->on(Response::EVENT_AFTER_SEND, $deliver);
            return;
        }
        $deliver();
    }

    /**
     * @param list<int|string> $userIds
     * @param array<string, string> $data
     */
    public static function deliver(array $userIds, string $title, string $body, array $data): void
    {
        $ids = array_slice(array_values(array_unique(array_map('intval', $userIds))), 0, self::MAX_USERS_PER_SEND);
        if ($ids === []) {
            return;
        }
        $tokens = Yii::$app->db->createCommand(
            'SELECT token FROM {{%device_token}} WHERE user_id IN (' . implode(',', $ids) . ') LIMIT ' . self::MAX_TOKENS_PER_SEND,
        )->queryColumn();
        if ($tokens === []) {
            return;
        }
        $account = json_decode((string) file_get_contents((string) Yii::$app->params['fcmServiceAccountFile']), true, 512, JSON_THROW_ON_ERROR);
        $accessToken = self::accessToken($account);
        $url = 'https://fcm.googleapis.com/v1/projects/' . rawurlencode((string) $account['project_id']) . '/messages:send';
        $maxAttempts = Yii::$app instanceof \yii\web\Application ? 1 : self::MAX_ATTEMPTS;
        foreach ($tokens as $token) {
            $status = 0;
            $response = '';
            for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
                [$status, $response] = self::post($url, [
                    'message' => [
                        'token' => $token,
                        'notification' => ['title' => $title, 'body' => $body],
                        'data' => $data,
                        'android' => ['notification' => ['channel_id' => 'cafebara-updates']],
                    ],
                ], ['Authorization: Bearer ' . $accessToken]);
                $transient = $status === 0 || $status === 429 || $status >= 500;
                if (!$transient || $attempt === $maxAttempts) {
                    break;
                }
                usleep(self::$retryDelayMs * 1000 * $attempt);
            }
            if ($status === 404 || ($status === 400 && str_contains($response, 'INVALID_ARGUMENT'))) {
                Yii::$app->db->createCommand()->delete('{{%device_token}}', ['token' => $token])->execute();
            } elseif ($status >= 400) {
                Yii::warning("FCM responded {$status}", 'push');
            }
        }
    }

    /**
     * @param array<string, mixed> $account
     */
    private static function accessToken(array $account): string
    {
        $cacheKey = 'fcm-access-token-' . md5((string) $account['client_email']);
        $cached = Yii::$app->cache->get($cacheKey);
        if (is_string($cached)) {
            return $cached;
        }
        $b64 = static fn(string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $now = time();
        $unsigned = $b64('{"alg":"RS256","typ":"JWT"}') . '.' . $b64(json_encode([
            'iss' => $account['client_email'],
            'scope' => self::SCOPE,
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR));
        if (!openssl_sign($unsigned, $signature, (string) $account['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Could not sign the FCM service-account assertion.');
        }
        [$status, $response] = self::post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $unsigned . '.' . $b64($signature),
        ], [], true);
        $decoded = json_decode($response, true);
        if ($status !== 200 || !is_array($decoded) || !isset($decoded['access_token'])) {
            throw new \RuntimeException("FCM token exchange failed with status {$status}.");
        }
        Yii::$app->cache->set($cacheKey, $decoded['access_token'], 3000);

        return (string) $decoded['access_token'];
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<string> $headers
     * @return array{int, string}
     */
    private static function post(string $url, array $payload, array $headers, bool $form = false): array
    {
        if (self::$transport !== null) {
            return (self::$transport)($url, $payload, $headers, $form);
        }
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => implode("\r\n", array_merge(
                ['Content-Type: ' . ($form ? 'application/x-www-form-urlencoded' : 'application/json')],
                $headers,
            )),
            'content' => $form ? http_build_query($payload) : json_encode($payload, JSON_THROW_ON_ERROR),
            'timeout' => self::TIMEOUT_SECONDS,
            'ignore_errors' => true,
        ]]);
        $body = (string) @file_get_contents($url, false, $context);
        $status = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $match)) {
                $status = (int) $match[1];
            }
        }

        return [$status, $body];
    }
}
