<?php

declare(strict_types=1);

namespace app\modules\api\controllers;

use app\models\ActivityLog;
use app\services\ActivityLogger;
use Yii;
use yii\filters\AccessControl;

/**
 * Receives mobile screen views. Only allow-listed screen names and an optional numeric id are stored.
 */
final class ActivityController extends ApiController
{
    private const SCREENS = [
        'home', 'products', 'product', 'cart', 'checkout', 'orders', 'order',
        'account', 'settings', 'rewards', 'favorites', 'notifications', 'contact',
    ];
    private const MAX_PER_MINUTE = 60;

    public function behaviors(): array
    {
        $behaviors = parent::behaviors();
        $behaviors['access'] = [
            'class' => AccessControl::class,
            'rules' => [['actions' => ['create'], 'allow' => true, 'roles' => ['@']]],
        ];

        return $behaviors;
    }

    protected function verbs(): array
    {
        return ['create' => ['POST']];
    }

    public function actionCreate(): array
    {
        $screen = Yii::$app->request->getBodyParams()['screen'] ?? null;
        if (!is_string($screen) || !in_array($screen, self::SCREENS, true)) {
            $this->fail(422, 'validation_failed', 'Please correct the errors below.', [
                'screen' => ['Unknown screen.'],
            ]);
        }
        $rawId = Yii::$app->request->getBodyParams()['id'] ?? null;
        $id = $rawId === null ? null : filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $userId = (int) Yii::$app->user->id;

        $key = 'mobile-activity-' . $userId . '-' . intdiv(time(), 60);
        $cache = Yii::$app->cache;
        $count = (int) $cache->get($key) + 1;
        $cache->set($key, $count, 120);
        if ($count > self::MAX_PER_MINUTE) {
            $this->fail(429, 'too_many_requests', 'Too many activity reports.');
        }

        ActivityLogger::record(
            ActivityLog::VISIT,
            $userId,
            'mobile/' . $screen,
            'GET',
            null,
            'mobile',
            $id === false || $id === null ? null : 'id=' . $id,
        );

        return $this->ok([], [], 201);
    }
}
