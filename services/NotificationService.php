<?php

declare(strict_types=1);

namespace app\services;

use app\models\Notification;
use app\models\User;
use Yii;
use yii\db\Query;

final class NotificationService
{
    public const TYPE_PRODUCT_CREATED = 'product_created';
    public const TYPE_PRODUCT_UPDATED = 'product_updated';
    public const TYPE_PRODUCT_ARCHIVED = 'product_archived';
    public const TYPE_PRODUCT_RESTORED = 'product_restored';
    public const TYPE_PRODUCT_DELETED = 'product_deleted';
    public const TYPE_CATEGORY_CREATED = 'category_created';
    public const TYPE_CATEGORY_UPDATED = 'category_updated';
    public const TYPE_CATEGORY_DELETED = 'category_deleted';
    public const TYPE_INVENTORY_LOW_STOCK = 'inventory_low_stock';
    public const TYPE_INVENTORY_STOCK_IN = 'inventory_stock_in';
    public const TYPE_INVENTORY_ADJUSTED = 'inventory_adjusted';
    public const TYPE_REVIEW_CREATED = 'review_created';
    public const TYPE_ORDER_REORDERED = 'order_reordered';
    public const TYPE_ORDER_CREATED = 'order_created';
    public const TYPE_ORDER_STATUS = 'order_status';
    public const TYPE_ORDER_CANCELLED = 'order_cancelled';
    public const TYPE_REPORT_DAILY_SUMMARY = 'report_daily_summary';
    public const TYPE_LOYALTY_EARNED = 'loyalty_earned';
    public const TYPE_LOYALTY_REDEEMED = 'loyalty_redeemed';
    public const TYPE_LOYALTY_TIER_UP = 'loyalty_tier_up';

    /** Customer-facing updates that are also pushed to the mobile app. */
    private const PUSH_TYPES = [
        self::TYPE_ORDER_STATUS,
        self::TYPE_ORDER_CANCELLED,
        self::TYPE_LOYALTY_EARNED,
        self::TYPE_LOYALTY_REDEEMED,
        self::TYPE_LOYALTY_TIER_UP,
        self::TYPE_PRODUCT_CREATED,
    ];

    public static function notifyAll(
        string $type,
        string $message,
        string $route,
        ?int $targetId = null,
        ?string $category = null,
        ?int $orderId = null,
        ?string $status = null,
    ): void {
        self::notify(self::recipientIds(false), $type, $message, $route, $targetId, true, $category, $orderId, $status);
    }

    public static function notifyManagers(
        string $type,
        string $message,
        string $route,
        ?int $targetId = null,
        ?string $category = null,
        ?int $orderId = null,
        ?string $status = null,
    ): void {
        self::notify(self::recipientIds(true), $type, $message, $route, $targetId, true, $category, $orderId, $status);
    }

    public static function notifyAdmins(
        string $type,
        string $message,
        string $route,
        ?int $targetId = null,
        ?string $category = null,
        bool $excludeActor = false,
    ): void {
        self::notify(self::recipientIds(false, true), $type, $message, $route, $targetId, $excludeActor, $category);
    }

    public static function notifyUser(
        int $userId,
        string $type,
        string $message,
        string $route,
        ?int $targetId = null,
        ?string $category = null,
        ?int $orderId = null,
        ?string $status = null,
    ): void {
        self::notify([$userId], $type, $message, $route, $targetId, false, $category, $orderId, $status);
    }

    /**
     * @param list<int|string> $recipientIds
     */
    private static function notify(
        array $recipientIds,
        string $type,
        string $message,
        string $route,
        ?int $targetId,
        bool $excludeActor = true,
        ?string $category = null,
        ?int $orderId = null,
        ?string $status = null,
    ): void {
        $actorId = Yii::$app->has('user') ? (int) Yii::$app->user->id : 0;
        $rows = [];
        $createdAt = time();
        $resolvedCategory = $category ?? Notification::categoryForType($type);
        foreach ($recipientIds as $id) {
            if ($excludeActor && (int) $id === $actorId) {
                continue;
            }
            $rows[] = [$id, $type, $message, $route, $targetId, $createdAt, $resolvedCategory, $orderId, $status];
        }
        if ($rows !== []) {
            Yii::$app->db->createCommand()->batchInsert(
                Notification::tableName(),
                ['user_id', 'type', 'message', 'target_route', 'target_id', 'created_at', 'category', 'order_id', 'status'],
                $rows,
            )->execute();
            if (in_array($type, self::PUSH_TYPES, true)) {
                PushNotificationService::sendToUsers(
                    array_column($rows, 0),
                    'Cafébara',
                    $message,
                    array_filter([
                        'type' => $type,
                        'route' => $route,
                        'target_id' => $targetId === null ? null : (string) $targetId,
                        'order_id' => $orderId === null ? null : (string) $orderId,
                    ], static fn(?string $value): bool => $value !== null),
                );
            }
        }
    }

    /**
     * @return list<int|string>
     */
    private static function recipientIds(bool $managersOnly, bool $adminsOnly = false): array
    {
        $auth = Yii::$app->authManager;
        $ids = [];
        $candidates = $managersOnly || $adminsOnly
            ? self::staffCandidateIds()
            : User::find()->select('id')->where(['status' => User::STATUS_ACTIVE])->column();
        foreach ($candidates as $id) {
            if (!$auth->checkAccess($id, 'notification.index')) {
                continue;
            }
            $isAdmin = $auth->checkAccess($id, 'admin.access');
            $isManager = $isAdmin || $auth->checkAccess($id, 'staff.access');
            if ($adminsOnly && !$isAdmin) {
                continue;
            }
            if ($managersOnly && !$isManager) {
                continue;
            }
            $ids[] = $id;
        }

        return $ids;
    }

    /**
     * Active users holding any RBAC item besides the plain customer role. Only they can be staff
     * or admin, so permission checks run on a handful of users instead of every customer.
     *
     * @return list<int|string>
     */
    public static function staffCandidateIds(): array
    {
        return (new Query())
            ->select('a.user_id')
            ->distinct()
            ->from(['a' => Yii::$app->authManager->assignmentTable])
            ->innerJoin(['u' => User::tableName()], 'u.id = a.user_id')
            ->where(['u.status' => User::STATUS_ACTIVE])
            ->andWhere(['<>', 'a.item_name', 'customer'])
            ->column();
    }
}
