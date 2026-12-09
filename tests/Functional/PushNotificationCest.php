<?php

declare(strict_types=1);

namespace app\tests\Functional;

use app\models\User;
use app\services\PushNotificationService;
use app\tests\Support\FunctionalTester;
use Yii;

final class PushNotificationCest
{
    private string $file = '';

    public function _after(FunctionalTester $I): void
    {
        PushNotificationService::$transport = null;
        PushNotificationService::$retryDelayMs = 300;
        if ($this->file !== '' && is_file($this->file)) {
            unlink($this->file);
        }
    }

    public function sendsSignedRequestAndDoesNotRetryInsideWebRequests(FunctionalTester $I): void
    {
        $userId = $this->userWithToken($I, 'tok-retry');
        $calls = [];
        $fcmAttempts = 0;
        PushNotificationService::$retryDelayMs = 0;
        PushNotificationService::$transport = static function (string $url, array $payload, array $headers) use (&$calls, &$fcmAttempts): array {
            $calls[] = $url;
            if (str_contains($url, 'oauth2.googleapis.com')) {
                return [200, '{"access_token":"fake-access"}'];
            }
            return ++$fcmAttempts < 3 ? [503, '{}'] : [200, '{}'];
        };

        PushNotificationService::deliver([$userId], 'Hi', 'Body', ['type' => 'x']);

        // Web requests make a single attempt (retries only run in console jobs).
        $I->assertSame(1, $fcmAttempts);
        $I->assertStringContainsString('/projects/demo-project/messages:send', $calls[1]);
        $I->assertSame(1, $this->tokenCount('tok-retry'));
    }

    public function removesTokenRejectedAsInvalid(FunctionalTester $I): void
    {
        $userId = $this->userWithToken($I, 'tok-dead');
        PushNotificationService::$transport = static fn(string $url): array => str_contains($url, 'oauth2.googleapis.com')
            ? [200, '{"access_token":"fake-access"}']
            : [404, '{"error":{"status":"NOT_FOUND"}}'];

        PushNotificationService::deliver([$userId], 'Hi', 'Body', []);

        $I->assertSame(0, $this->tokenCount('tok-dead'));
    }

    private function userWithToken(FunctionalTester $I, string $token): int
    {
        $options = ['private_key_bits' => 2048];
        $windowsConfig = dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf';
        if (is_file($windowsConfig)) {
            $options['config'] = $windowsConfig;
        }
        $key = openssl_pkey_new($options);
        openssl_pkey_export($key, $pem, null, $options);
        $this->file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fcm-test-' . bin2hex(random_bytes(4)) . '.json';
        file_put_contents($this->file, json_encode([
            'project_id' => 'demo-project',
            'client_email' => 'test-' . bin2hex(random_bytes(4)) . '@demo-project.iam.gserviceaccount.com',
            'private_key' => $pem,
        ]));
        Yii::$app->params['fcmServiceAccountFile'] = $this->file;

        $suffix = bin2hex(random_bytes(4));
        $user = new User(['username' => 'push_' . $suffix, 'email' => 'push_' . $suffix . '@example.test', 'full_name' => 'Push', 'status' => User::STATUS_ACTIVE]);
        $user->setPassword('TestPassword123!');
        $user->generateAuthKey();
        $I->assertTrue($user->save(), json_encode($user->errors));
        PushNotificationService::register((int) $user->id, $token . '-' . $suffix);
        Yii::$app->db->createCommand()->update('{{%device_token}}', ['token' => $token], ['user_id' => $user->id])->execute();

        return (int) $user->id;
    }

    private function tokenCount(string $token): int
    {
        return (int) Yii::$app->db->createCommand('SELECT COUNT(*) FROM {{%device_token}} WHERE token = :t', [':t' => $token])->queryScalar();
    }
}
