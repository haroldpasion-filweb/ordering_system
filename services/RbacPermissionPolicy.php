<?php

declare(strict_types=1);

namespace app\services;

final class RbacPermissionPolicy
{
    private const DEFAULT_CUSTOMER = [
        'customer.access',
        'product.index', 'product.view',
        'order.index', 'order.view', 'order.create', 'order.update', 'order.cancel', 'order.board',
        'cart.index', 'cart.add', 'cart.update', 'cart.remove', 'cart.checkout',
        'notification.index', 'notification.read', 'notification.delete',
        'favorite.index', 'favorite.add', 'favorite.remove', 'review.create',
        'loyalty.view', 'loyalty.redeem',
    ];

    private const DEFAULT_STAFF = [
        'staff.access',
        'product.index', 'product.view', 'product.create', 'product.update', 'product.delete', 'product.archive',
        'category.index', 'category.view', 'category.create', 'category.update', 'category.delete',
        'inventory.index', 'inventory.view', 'inventory.create', 'inventory.update', 'inventory.delete',
        'order.index', 'order.view', 'order.update', 'order.cancel', 'order.process', 'order.receipt.print', 'order.board',
        'notification.index', 'notification.read', 'notification.delete', 'review.create',
        'loyalty.view', 'loyalty.redeem', 'loyalty.transaction.index', 'loyalty.report',
        'reward.index', 'reward.view', 'reward.create', 'reward.update',
        'reports.view', 'reports.export',
    ];

    /**
     * Module permissions controlled by each module's index checkbox.
     *
     * @var array<string, list<string>>
     */
    private const INDEX_DEPENDENTS = [
        'user.index' => ['user.view', 'user.create', 'user.delete', 'user.update'],
        'category.index' => ['category.view', 'category.create', 'category.update', 'category.delete'],
        'inventory.index' => ['inventory.view', 'inventory.create', 'inventory.update', 'inventory.delete'],
        'product.index' => [
            'product.view',
            'product.create',
            'product.update',
            'product.delete',
            'product.archive',
        ],
        'order.index' => [
            'order.view',
            'order.create',
            'order.update',
            'order.cancel',
            'order.process',
            'order.receipt.print',
        ],
        'cart.index' => [
            'cart.add',
            'cart.update',
            'cart.remove',
            'cart.checkout',
        ],
        'favorite.index' => ['favorite.add', 'favorite.remove'],
        'activityLog.index' => ['activityLog.view'],
        'notification.index' => ['notification.read', 'notification.delete'],
        'loyalty.view' => ['loyalty.redeem'],
        'reward.index' => ['reward.view', 'reward.create', 'reward.update', 'reward.delete'],
        'loyalty.transaction.index' => ['loyalty.adjust'],
        'settings.index' => ['settings.update'],
    ];

    /**
     * Permissions that require access to an individual record.
     *
     * @var array<string, list<string>>
     */
    private const VIEW_DEPENDENTS = [
        'user.view' => ['user.create', 'user.delete', 'user.update'],
        'category.view' => ['category.create', 'category.update', 'category.delete'],
        'inventory.view' => ['inventory.create', 'inventory.update', 'inventory.delete'],
        'product.view' => ['product.create', 'product.update', 'product.delete', 'product.archive'],
        'order.view' => ['order.create', 'order.update', 'order.cancel', 'order.process', 'order.receipt.print'],
    ];

    /**
     * @return array<string, list<string>>
     */
    public static function indexDependents(): array
    {
        return self::INDEX_DEPENDENTS;
    }

    /**
     * @return array<string, list<string>>
     */
    public static function viewDependents(): array
    {
        return self::VIEW_DEPENDENTS;
    }

    /**
     * @param list<string> $availablePermissions
     * @return array<string, list<string>>
     */
    public static function defaultRolePermissions(array $availablePermissions): array
    {
        return [
            'customer' => self::normalizeRolePermissions(array_values(array_intersect(self::DEFAULT_CUSTOMER, $availablePermissions))),
            'staff' => self::normalizeRolePermissions(array_values(array_intersect(self::DEFAULT_STAFF, $availablePermissions))),
            'admin' => self::normalizeRolePermissions($availablePermissions),
        ];
    }

    /**
     * @param list<string> $permissionNames
     * @return list<string>
     */
    public static function normalizeRolePermissions(array $permissionNames): array
    {
        $selected = array_fill_keys($permissionNames, true);

        foreach (self::INDEX_DEPENDENTS as $indexPermission => $dependentPermissions) {
            if (isset($selected[$indexPermission])) {
                continue;
            }

            foreach ($dependentPermissions as $dependentPermission) {
                unset($selected[$dependentPermission]);
            }
        }

        foreach (self::VIEW_DEPENDENTS as $viewPermission => $dependentPermissions) {
            if (isset($selected[$viewPermission])) {
                continue;
            }

            foreach ($dependentPermissions as $dependentPermission) {
                unset($selected[$dependentPermission]);
            }
        }

        return array_keys($selected);
    }

    /**
     * @param list<string> $permissionNames
     * @return list<string>
     */
    public static function expandIndexPermission(string $indexPermission, array $permissionNames): array
    {
        $selected = array_fill_keys($permissionNames, true);

        $selected[$indexPermission] = true;
        foreach (self::INDEX_DEPENDENTS[$indexPermission] ?? [] as $dependentPermission) {
            $selected[$dependentPermission] = true;
        }

        return array_keys($selected);
    }
}
