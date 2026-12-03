<?php

declare(strict_types=1);

namespace app\modules\api\controllers;

use app\services\PushNotificationService;
use Yii;
use yii\filters\AccessControl;

final class DeviceController extends ApiController
{
    public function behaviors(): array
    {
        $behaviors = parent::behaviors();
        $behaviors['access'] = [
            'class' => AccessControl::class,
            'rules' => [['actions' => ['register', 'unregister'], 'allow' => true, 'roles' => ['notification.index']]],
        ];

        return $behaviors;
    }

    protected function verbs(): array
    {
        return ['register' => ['POST'], 'unregister' => ['POST']];
    }

    public function actionRegister(): array
    {
        $this->throttle('device-register', 10, 60);
        PushNotificationService::register((int) Yii::$app->user->id, $this->token());

        return $this->ok(['registered' => true], [], 201);
    }

    public function actionUnregister(): array
    {
        $this->throttle('device-unregister', 10, 60);
        PushNotificationService::unregister((int) Yii::$app->user->id, $this->token());

        return $this->ok(['unregistered' => true]);
    }

    private function throttle(string $action, int $limit, int $window): void
    {
        $cache = Yii::$app->cache;
        if ($cache === null) {
            return;
        }
        $key = 'api-throttle:' . $action . ':' . (int) Yii::$app->user->id;
        $count = (int) $cache->get($key);
        if ($count >= $limit) {
            $this->fail(429, 'rate_limited', 'Too many requests. Please wait a moment.');
        }
        $cache->set($key, $count + 1, $window);
    }

    private function token(): string
    {
        $token = Yii::$app->request->getBodyParams()['token'] ?? null;
        if (!is_string($token) || !preg_match('/^[\w:\-.]{20,255}$/', $token)) {
            $this->fail(422, 'validation_failed', 'Please correct the errors below.', [
                'token' => ['Token is invalid.'],
            ]);
        }

        return $token;
    }
}
