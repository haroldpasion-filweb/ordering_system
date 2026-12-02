<?php

declare(strict_types=1);

namespace app\services;

use app\models\ActivityLog;
use app\models\ApplicationSettings;
use app\models\Notification;
use Yii;
use yii\base\ActionEvent;
use yii\base\Application;
use yii\base\BootstrapInterface;
use yii\base\Event;
use yii\base\InvalidConfigException;
use yii\base\Module;
use yii\web\Application as WebApplication;
use yii\web\Response;
use yii\web\User;
use yii\web\UserEvent;

final class ActivityLogger implements BootstrapInterface
{
    private const SKIP_ROUTES = [
        'debug/default/toolbar',
        'debug/default/view',
        'gii/default/index',
        'notification/unread-count',
        'session/status',
        'session/activity',
    ];

    private static bool $handling = false;
    /** @var int|string|null Actor captured before API user restore; consumed by recordResponse. */
    private static int|string|null $actorId = null;
    /** @var array<string,bool> Explicit records written this request; suppresses duplicate generic rows. */
    private static array $explicitKeys = [];

    public static function clearRequestState(): void
    {
        self::$actorId = null;
        self::$explicitKeys = [];
    }

    public static function setActorId(int|string|null $userId): void
    {
        self::$actorId = $userId;
    }

    public function bootstrap($app): void
    {
        if (!$app instanceof WebApplication) {
            throw new InvalidConfigException('Activity logging requires a web application.');
        }

        $route = null;
        $app->on(Application::EVENT_BEFORE_REQUEST, static function () use (&$route): void {
            $route = null;
            self::clearRequestState();
            self::deleteExpiredLogs();
            self::deleteExpiredNotifications();
        });
        $app->on(Module::EVENT_AFTER_ACTION, static function (ActionEvent $event) use (&$route): void {
            $route = $event->action->uniqueId;
        });
        $app->user->on(User::EVENT_AFTER_LOGIN, static function (UserEvent $event) use ($app): void {
            self::record(ActivityLog::LOGIN, $event->identity->getId(), $app->controller?->route, 'POST', 200, self::source($app));
        });
        $app->user->on(User::EVENT_AFTER_LOGOUT, static function (UserEvent $event) use ($app): void {
            self::record(ActivityLog::LOGOUT, $event->identity->getId(), $app->controller?->route, 'POST', 200, self::source($app));
        });

        Event::on(Response::class, Response::EVENT_AFTER_SEND, static function (Event $event) use (&$route): void {
            $response = $event->sender;
            if (!$response instanceof Response) {
                return;
            }
            self::recordResponse($response, $route);
        });
    }

    private static function recordResponse(Response $response, ?string $route): void
    {
        if (self::$handling || !Yii::$app instanceof WebApplication) {
            return;
        }
        $request = Yii::$app->request;
        $path = ltrim((string) $request->getPathInfo(), '/');
        $resolvedRoute = $route ?? (string) ($request->resolve()[0] ?? '');
        if ($resolvedRoute === '' && $path !== '') {
            $resolvedRoute = $path;
        }
        if ($resolvedRoute === '' || self::shouldSkip($resolvedRoute, $request->getMethod(), $response)) {
            return;
        }

        $source = self::source(Yii::$app);
        $method = strtoupper((string) $request->getMethod());
        $status = (int) $response->statusCode;
        $actorId = self::$actorId;
        self::$actorId = null;
        $userId = $actorId ?? (Yii::$app->user->isGuest ? null : Yii::$app->user->id);
        $event = self::eventFor($resolvedRoute, $method, $response, $source, $userId);

        if ($event === null) {
            return;
        }
        $key = self::explicitKey($resolvedRoute, $userId, $event);
        if (isset(self::$explicitKeys[$key])) {
            unset(self::$explicitKeys[$key]);
            return;
        }

        self::record($event, $userId, $resolvedRoute, $method, $status, $source, self::summary($request));
    }

    private static function shouldSkip(string $route, string $method, Response $response): bool
    {
        if (strtoupper($method) === 'OPTIONS') {
            return true;
        }
        foreach (self::SKIP_ROUTES as $skip) {
            if ($route === $skip || str_starts_with($route, $skip . '/')) {
                return true;
            }
        }
        if (str_starts_with($route, 'debug/') || str_starts_with($route, 'gii/')) {
            return true;
        }
        if ($response->format !== Response::FORMAT_HTML && $response->format !== Response::FORMAT_JSON && $response->format !== Response::FORMAT_RAW) {
            return true;
        }

        return false;
    }

    private static function eventFor(string $route, string $method, Response $response, string $source, int|string|null $userId = null): ?string
    {
        $method = strtoupper($method);
        $status = (int) $response->statusCode;

        if ($status >= 400) {
            return in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true) ? ActivityLog::ACTION_FAILED : null;
        }

        if (str_contains($route, 'login') && $method === 'POST') {
            return $source === 'web' ? null : ActivityLog::LOGIN;
        }
        if (str_contains($route, 'logout') && $method === 'POST') {
            return $source === 'web' ? null : ActivityLog::LOGOUT;
        }

        $map = [
            'register' => ActivityLog::REGISTER,
            'deactivate' => ActivityLog::ACCOUNT_DEACTIVATED,
            'change-password' => ActivityLog::PASSWORD_CHANGED,
            'profile' => $method === 'GET' ? ActivityLog::PROFILE_VIEWED : ActivityLog::PROFILE_UPDATED,
        ];
        foreach ($map as $needle => $event) {
            if (str_contains($route, $needle)) {
                if ($needle === 'profile' && $method === 'GET' && $source !== 'web' && str_contains($route, 'image')) {
                    return null;
                }
                if ($needle === 'profile' && $method === 'GET' && $source !== 'web') {
                    return null;
                }
                return $event;
            }
        }

        if ($method === 'GET') {
            $isGuest = $userId === null ? Yii::$app->user->isGuest : false;
            if ($response->format === Response::FORMAT_HTML && $source === 'web' && !$isGuest) {
                return ActivityLog::VISIT;
            }
            return null;
        }

        return match ($method) {
            'POST' => ActivityLog::ACTION_CREATE,
            'PUT', 'PATCH' => ActivityLog::ACTION_UPDATE,
            'DELETE' => ActivityLog::ACTION_DELETE,
            default => null,
        };
    }

    private static function source(WebApplication $app): string
    {
        $request = $app->request;
        $path = ltrim((string) $request->getPathInfo(), '/');
        $route = (string) ($request->resolve()[0] ?? '');
        $isApi = str_starts_with($path, 'api') || str_starts_with($route, 'api/');
        if (!$isApi) {
            return 'web';
        }
        $client = strtolower((string) $request->getHeaders()->get('X-Cafebara-Client', ''));
        return $client === 'mobile' ? 'mobile' : 'api';
    }

    private static function summary(\yii\web\Request $request): ?string
    {
        $params = $request->getQueryParams();
        $parts = [];
        foreach (['id', 'order_id', 'product_id', 'user_id', 'category_id'] as $key) {
            $value = $params[$key] ?? null;
            if (is_scalar($value) && preg_match('/^[\w-]{1,40}$/', (string) $value)) {
                $parts[] = $key . '=' . $value;
            }
        }
        if ($parts === []) {
            return null;
        }
        return implode(' ', array_slice($parts, 0, 3));
    }

    private static function deleteExpiredLogs(): void
    {
        $value = ApplicationSettings::current()->logs_expiration_days;
        if (!ctype_digit((string) $value) || (int) $value < 1 || (int) $value > 3650) {
            throw new \RuntimeException('Activity log retention must be between 1 and 3650 days.');
        }
        $days = (int) $value;
        $key = 'activity-log-retention-' . $days;
        if (!Yii::$app->cache->add($key, true, 86400)) {
            return;
        }
        try {
            ActivityLog::deleteAll(['<', 'created_at', time() - $days * 86400]);
        } catch (\Throwable $error) {
            Yii::$app->cache->delete($key);
            throw $error;
        }
    }

    private static function deleteExpiredNotifications(): void
    {
        $value = ApplicationSettings::current()->notifications_expiration_days;
        if (!ctype_digit((string) $value) || (int) $value < 1 || (int) $value > 3650) {
            throw new \RuntimeException('Notification retention must be between 1 and 3650 days.');
        }
        $days = (int) $value;
        $key = 'notification-retention-' . $days;
        if (!Yii::$app->cache->add($key, true, 86400)) {
            return;
        }
        try {
            Notification::deleteAll(['<', 'created_at', time() - $days * 86400]);
        } catch (\Throwable $error) {
            Yii::$app->cache->delete($key);
            throw $error;
        }
    }

    public static function record(
        string $event,
        int|string|null $userId,
        ?string $route = null,
        ?string $method = null,
        ?int $statusCode = null,
        string $source = 'web',
        ?string $summary = null,
    ): void {
        if (self::$handling) {
            return;
        }
        self::$explicitKeys[self::explicitKey($route, $userId, $event)] = true;
        self::$handling = true;
        try {
            Yii::$app->db->createCommand()->insert(ActivityLog::tableName(), [
                'user_id' => $userId,
                'event' => $event,
                'route' => $route,
                'created_at' => time(),
                'source' => $source,
                'method' => $method,
                'status_code' => $statusCode,
                'summary' => $summary,
            ])->execute();
        } finally {
            self::$handling = false;
        }
    }

    private static function explicitKey(?string $route, int|string|null $userId, string $event): string
    {
        return ($route ?? '') . '|' . ($userId ?? 'null') . '|' . $event;
    }
}
