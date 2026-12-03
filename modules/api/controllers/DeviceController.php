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
        PushNotificationService::register((int) Yii::$app->user->id, $this->token());

        return $this->ok(['registered' => true], [], 201);
    }

    public function actionUnregister(): array
    {
        PushNotificationService::unregister((int) Yii::$app->user->id, $this->token());

        return $this->ok(['unregistered' => true]);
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
