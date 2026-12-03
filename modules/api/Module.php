<?php

declare(strict_types=1);

namespace app\modules\api;

use yii\base\Module as BaseModule;

final class Module extends BaseModule
{
    public $id = 'api';

    /**
     * @return array<string, string>
     */
    public static function urlRules(): array
    {
        return [
            'POST api/contact' => 'api/contact/create',
            'POST api/activity' => 'api/activity/create',
            'POST api/devices' => 'api/device/register',
            'POST api/devices/unregister' => 'api/device/unregister',
            'api/devices' => 'api/device/register',
            'api/devices/unregister' => 'api/device/unregister',
            'api/activity' => 'api/activity/create',
            'POST api/login' => 'api/auth/login',
            'POST api/register' => 'api/auth/register',
            'POST api/logout' => 'api/auth/logout',
            'GET api/profile' => 'api/auth/profile',
            'GET api/profile/image' => 'api/auth/profile-image',
            'PATCH api/profile' => 'api/auth/update-profile',
            'POST api/profile' => 'api/auth/update-profile',
            'POST api/profile/change-password' => 'api/auth/change-password',
            'POST api/profile/deactivate' => 'api/auth/deactivate',
            'POST api/orders' => 'api/order/create',
            'POST api/orders/<id:\d+>/cancel' => 'api/order/cancel',
            'GET api/orders/<id:\d+>' => 'api/order/view',
            'api/login' => 'api/auth/login',
            'api/register' => 'api/auth/register',
            'api/logout' => 'api/auth/logout',
            'api/profile' => 'api/auth/profile',
            'api/profile/image' => 'api/auth/profile-image',
            'api/profile/change-password' => 'api/auth/change-password',
            'api/profile/deactivate' => 'api/auth/deactivate',
            'api/products' => 'api/product/index',
            'GET api/products/highlights' => 'api/product/highlights',
            'api/products/highlights' => 'api/product/highlights',
            'api/products/<id:\d+>' => 'api/product/view',
            'api/categories' => 'api/category/index',
            'api/orders/<id:\d+>/cancel' => 'api/order/cancel',
            'api/orders' => 'api/order/index',
            'api/orders/<id:\d+>' => 'api/order/view',
            'GET api/customer/summary' => 'api/customer/summary',
            'GET api/cart' => 'api/cart/index',
            'POST api/cart/items' => 'api/cart/add',
            'PATCH api/cart/items/<id:\d+>' => 'api/cart/update',
            'DELETE api/cart/items/<id:\d+>' => 'api/cart/remove',
            'DELETE api/cart' => 'api/cart/clear',
            'GET api/loyalty/transactions' => 'api/loyalty/transactions',
            'GET api/loyalty' => 'api/loyalty/index',
            'GET api/rewards' => 'api/loyalty/rewards',
            'POST api/rewards/<id:\d+>/redeem' => 'api/loyalty/redeem',
            'GET api/notifications/unread-count' => 'api/notification/unread-count',
            'POST api/notifications/read-all' => 'api/notification/read-all',
            'GET api/notifications' => 'api/notification/index',
            'POST api/notifications/<id:\d+>/read' => 'api/notification/read',
            'DELETE api/notifications/<id:\d+>' => 'api/notification/delete',
            'GET api/favorites' => 'api/favorite/index',
            'POST api/favorites' => 'api/favorite/add',
            'DELETE api/favorites/<id:\d+>' => 'api/favorite/remove',
            'GET api/reviews' => 'api/review/index',
            'POST api/reviews' => 'api/review/create',
            'api/customer/summary' => 'api/customer/summary',
            'api/cart' => 'api/cart/index',
            'api/cart/items' => 'api/cart/add',
            'api/cart/items/<id:\d+>' => 'api/cart/update',
            'api/loyalty/transactions' => 'api/loyalty/transactions',
            'api/loyalty' => 'api/loyalty/index',
            'api/rewards' => 'api/loyalty/rewards',
            'api/rewards/<id:\d+>/redeem' => 'api/loyalty/redeem',
            'api/notifications/unread-count' => 'api/notification/unread-count',
            'api/notifications/read-all' => 'api/notification/read-all',
            'api/notifications' => 'api/notification/index',
            'api/notifications/<id:\d+>/read' => 'api/notification/read',
            'api/notifications/<id:\d+>' => 'api/notification/read',
            'api/favorites' => 'api/favorite/index',
            'api/favorites/<id:\d+>' => 'api/favorite/remove',
            'api/reviews' => 'api/review/index',
            'api/contact' => 'api/contact/create',
        ];
    }
}
