<?php

declare(strict_types=1);

namespace app\tests\Functional;

use app\models\ActivityLog;
use app\models\Category;
use app\models\LoyaltyPointTransaction;
use app\models\Notification;
use app\models\Order;
use app\models\OrderItem;
use app\models\Product;
use app\models\Reward;
use app\models\User;
use app\services\FavoriteService;
use app\services\LoyaltyService;
use app\services\NotificationService;
use app\services\ReviewService;
use app\tests\Support\FunctionalTester;
use Yii;
use yii\rbac\DbManager;

final class ApiCustomerCest
{
    private const PASSWORD = 'ApiCustomerTest123!';

    private string $suffix;
    private User $customer;
    private User $other;
    private Product $product;
    private ?Reward $reward = null;

    public function _before(FunctionalTester $I): void
    {
        Yii::$app->set('authManager', DbManager::class);
        $this->suffix = substr(bin2hex(random_bytes(4)), 0, 8);
        $this->customer = $this->user($I, 'api_cust_' . $this->suffix, 'customer');
        $this->other = $this->user($I, 'api_other_' . $this->suffix, 'customer');
        $this->product = $this->product($I);
    }

    public function _after(FunctionalTester $I): void
    {
        if ($this->reward !== null) {
            $this->reward->updateAttributes(['status' => Reward::STATUS_INACTIVE]);
            $this->reward = null;
        }
    }

    public function cartEndpointsReuseShoppingCart(FunctionalTester $I): void
    {
        $I->haveHttpHeader('Authorization', 'Bearer ' . $this->login($I, $this->customer->username));

        $I->sendAjaxGetRequest('/index.php?r=api/cart/index');
        $I->seeResponseCodeIs(200);
        $I->assertSame(0, $this->json($I)['data']['count']);

        $this->addToCart($I, 2);
        $I->assertSame(2, $this->json($I)['data']['count']);
        $I->assertNull($this->json($I)['data']['lines'][0]['product']['image_url']);

        $this->product->updateAttributes(['image_path' => 'uploads/cart-test.jpg']);
        $I->sendAjaxGetRequest('/index.php?r=api/cart/index');
        $I->seeResponseCodeIs(200);
        $I->assertStringContainsString('uploads/cart-test.jpg', $this->json($I)['data']['lines'][0]['product']['image_url']);

        $I->sendAjaxRequest('PATCH', '/index.php?r=api/cart/update&id=' . $this->product->id, ['quantity' => 3]);
        $I->seeResponseCodeIs(200);
        $I->assertSame(3, $this->json($I)['data']['count']);
        $I->assertStringContainsString('uploads/cart-test.jpg', $this->json($I)['data']['lines'][0]['product']['image_url']);

        $I->sendAjaxRequest('PATCH', '/index.php?r=api/cart/update&id=' . $this->product->id, ['quantity' => 0]);
        $I->seeResponseCodeIs(200);
        $I->assertSame(0, $this->json($I)['data']['count']);

        $this->addToCart($I, 1);
        $I->sendAjaxRequest('DELETE', '/index.php?r=api/cart/remove&id=' . $this->product->id);
        $I->seeResponseCodeIs(200);
        $I->assertSame(0, $this->json($I)['data']['count']);

        $this->addToCart($I, 1);
        $I->sendAjaxRequest('DELETE', '/index.php?r=api/cart/clear');
        $I->seeResponseCodeIs(200);
        $I->assertSame(0, $this->json($I)['data']['count']);

        $I->sendAjaxPostRequest('/index.php?r=api/cart/add', [
            'product_id' => $this->product->id,
            'quantity' => 0,
        ]);
        $I->seeResponseCodeIs(422);
        $I->assertSame('validation_failed', $this->json($I)['error']['code']);
    }

    public function orderListFiltersByStatus(FunctionalTester $I): void
    {
        $this->completedOrder($I, $this->customer);
        $I->haveHttpHeader('Authorization', 'Bearer ' . $this->login($I, $this->customer->username));

        $I->sendAjaxGetRequest('/index.php?r=api/order/index&status=completed');
        $I->seeResponseCodeIs(200);
        $I->assertCount(1, $this->json($I)['data']);

        $I->sendAjaxGetRequest('/index.php?r=api/order/index&status=cancelled');
        $I->seeResponseCodeIs(200);
        $I->assertCount(0, $this->json($I)['data']);

        $I->sendAjaxGetRequest('/index.php?r=api/order/index&status=active');
        $I->seeResponseCodeIs(200);
        $I->assertCount(0, $this->json($I)['data']);
    }

    public function accountSelfServiceUpdatesProfileAndRevokesTokens(FunctionalTester $I): void
    {
        $I->haveHttpHeader('Authorization', 'Bearer ' . $this->login($I, $this->customer->username));
        $username = 'api_renamed_' . $this->suffix;
        $email = 'renamed' . $this->suffix . '@api-customer.test';

        $I->sendAjaxRequest('PATCH', '/index.php?r=api/auth/update-profile', [
            'fullName' => 'Renamed Customer',
            'username' => $username,
            'email' => $email,
        ]);
        $I->seeResponseCodeIs(200);
        $I->assertSame($username, $this->json($I)['data']['username']);

        $newPassword = 'NewApiCustomer123!';
        $I->sendAjaxPostRequest('/index.php?r=api/auth/change-password', [
            'currentPassword' => self::PASSWORD,
            'newPassword' => $newPassword,
            'confirmPassword' => $newPassword,
        ]);
        $I->seeResponseCodeIs(200);

        $I->sendAjaxGetRequest('/index.php?r=api/auth/profile');
        $I->seeResponseCodeIs(401);

        $I->sendAjaxPostRequest('/index.php?r=api/auth/login', [
            'username' => $username,
            'password' => $newPassword,
        ]);
        $I->seeResponseCodeIs(200);
        $I->assertNotEmpty($this->json($I)['data']['token']);
    }

    public function deactivateAccountRevokesToken(FunctionalTester $I): void
    {
        $I->haveHttpHeader('Authorization', 'Bearer ' . $this->login($I, $this->customer->username));

        $I->sendAjaxPostRequest('/index.php?r=api/auth/deactivate', [
            'currentPassword' => self::PASSWORD,
        ]);
        $I->seeResponseCodeIs(200);

        $I->sendAjaxGetRequest('/index.php?r=api/auth/profile');
        $I->seeResponseCodeIs(401);
    }

    public function customerSummaryScopesSpendAndFavoritesToOwner(FunctionalTester $I): void
    {
        $this->completedOrder($I, $this->customer);
        $I->assertTrue(FavoriteService::add((int) $this->customer->id, (int) $this->product->id));

        $I->haveHttpHeader('Authorization', 'Bearer ' . $this->login($I, $this->customer->username));
        $I->sendAjaxGetRequest('/index.php?r=api/customer/summary');
        $I->seeResponseCodeIs(200);
        $summary = $this->json($I)['data'];
        $I->assertSame(1, $summary['order_count']);
        $I->assertSame('40.00', $summary['total_spent']);
        $I->assertSame(1, $summary['favorite_count']);
        $I->assertSame((int) $this->product->id, $summary['favorite_product']['id']);

        $I->haveHttpHeader('Authorization', 'Bearer ' . $this->login($I, $this->other->username));
        $I->sendAjaxGetRequest('/index.php?r=api/customer/summary');
        $I->seeResponseCodeIs(200);
        $other = $this->json($I)['data'];
        $I->assertSame(0, $other['order_count']);
        $I->assertSame('0', $other['total_spent']);
        $I->assertSame(0, $other['favorite_count']);
    }

    public function loyaltyAndRewardsUseExistingService(FunctionalTester $I): void
    {
        $I->assertTrue($this->points($I, $this->customer, 100));
        $baseline = LoyaltyService::affordableRewardCount(100);
        $reward = $this->reward($I, 50);
        $this->product->updateAttributes(['image_path' => 'uploads/reward-test.jpg']);

        $I->haveHttpHeader('Authorization', 'Bearer ' . $this->login($I, $this->customer->username));

        $I->sendAjaxGetRequest('/index.php?r=api/loyalty/index');
        $I->seeResponseCodeIs(200);
        $I->assertSame(100, $this->json($I)['data']['summary']['current']);
        $I->assertSame($baseline + 1, $this->json($I)['data']['summary']['redeemable_rewards']);

        $I->sendAjaxGetRequest('/index.php?r=api/loyalty/transactions');
        $I->seeResponseCodeIs(200);
        $I->assertSame('EARN', $this->json($I)['data'][0]['transaction_type']);

        $I->sendAjaxGetRequest('/index.php?r=api/loyalty/rewards');
        $I->seeResponseCodeIs(200);
        $matched = array_values(array_filter(
            $this->json($I)['data'],
            fn(array $row): bool => (int) $row['id'] === (int) $reward->id,
        ));
        $I->assertNotEmpty($matched);
        $I->assertStringContainsString('uploads/reward-test.jpg', (string) $matched[0]['product_image_url']);

        $this->product->updateAttributes(['status' => Product::STATUS_ARCHIVED]);
        $I->sendAjaxGetRequest('/index.php?r=api/loyalty/index');
        $I->assertSame($baseline, $this->json($I)['data']['summary']['redeemable_rewards']);
        $this->product->updateAttributes(['status' => Product::STATUS_ACTIVE]);

        $I->haveHttpHeader('X-Cafebara-Client', 'mobile');
        $I->sendAjaxPostRequest('/index.php?r=api/loyalty/redeem&id=' . $reward->id);
        $I->seeResponseCodeIs(201);
        $log = ActivityLog::findOne(['event' => ActivityLog::REWARD_REDEEMED, 'user_id' => $this->customer->id]);
        $I->assertNotNull($log);
        $I->assertSame($this->customer->username, $log->username_snapshot);
        $I->assertSame('mobile', $log->source);
        $I->assertSame('POST', $log->method);
        $I->assertSame(201, (int) $log->status_code);
        $I->assertSame(0, (int) ActivityLog::find()->where(['event' => ActivityLog::ACTION_CREATE, 'route' => 'api/loyalty/redeem', 'user_id' => $this->customer->id])->count());
        $redeemed = $this->json($I)['data'];
        $I->assertSame(-50, $redeemed['points']);
        $I->assertStringStartsWith('CB-', (string) $redeemed['order_number']);

        $I->sendAjaxGetRequest('/index.php?r=api/loyalty/index');
        $I->assertSame(50, $this->json($I)['data']['summary']['current']);
    }

    public function notificationsAreOwnerScopedAndCanBeReadOrDeleted(FunctionalTester $I): void
    {
        NotificationService::notifyUser(
            (int) $this->customer->id,
            'system_notice',
            'Api customer notice ' . $this->suffix,
            '/notifications',
            null,
            Notification::CATEGORY_SYSTEM,
        );
        $foreignNotification = $this->notification($I, $this->other, 'Api other notice ' . $this->suffix);

        $I->haveHttpHeader('Authorization', 'Bearer ' . $this->login($I, $this->customer->username));

        $I->sendAjaxGetRequest('/index.php?r=api/notification/unread-count');
        $I->seeResponseCodeIs(200);
        $I->assertSame(1, $this->json($I)['data']['count']);

        $I->sendAjaxGetRequest('/index.php?r=api/notification/index');
        $I->seeResponseCodeIs(200);
        $notifications = $this->json($I)['data'];
        $I->assertSame('Api customer notice ' . $this->suffix, $notifications[0]['message']);
        $I->assertSame(Notification::categoryLabel(Notification::CATEGORY_SYSTEM), $notifications[0]['categoryLabel']);
        $I->assertNotSame('', $notifications[0]['label']);
        $I->assertFalse(in_array($foreignNotification->message, array_column($notifications, 'message'), true));

        $notificationId = (int) $notifications[0]['id'];
        $I->sendAjaxPostRequest('/index.php?r=api/notification/read&id=' . $notificationId);
        $I->seeResponseCodeIs(200);
        $I->assertNotNull($this->json($I)['data']['read_at']);

        $I->sendAjaxPostRequest('/index.php?r=api/notification/read&id=' . $foreignNotification->id);
        $I->seeResponseCodeIs(404);

        $I->sendAjaxRequest('DELETE', '/index.php?r=api/notification/delete&id=' . $notificationId);
        $I->seeResponseCodeIs(200);
        $I->assertTrue($this->json($I)['data']['deleted']);

        $I->sendAjaxGetRequest('/index.php?r=api/notification/unread-count');
        $I->assertSame(0, $this->json($I)['data']['count']);
    }

    public function deviceTokensAreRegisteredPerUserAndPushIsSafeWithoutFirebase(FunctionalTester $I): void
    {
        $token = 'fcm-token-' . $this->suffix . '-abcdefghijklmnop';
        $I->haveHttpHeader('Authorization', 'Bearer ' . $this->login($I, $this->customer->username));
        $I->sendAjaxPostRequest('/index.php?r=api/device/register', ['token' => 'short']);
        $I->seeResponseCodeIs(422);
        $I->sendAjaxPostRequest('/index.php?r=api/device/register', ['token' => $token]);
        $I->seeResponseCodeIs(201);
        $I->sendAjaxPostRequest('/index.php?r=api/device/register', ['token' => $token]);
        $I->seeResponseCodeIs(201);
        $I->assertSame(1, (int) \Yii::$app->db->createCommand('SELECT COUNT(*) FROM {{%device_token}} WHERE token = :t', [':t' => $token])->queryScalar());

        $I->haveHttpHeader('Authorization', 'Bearer ' . $this->login($I, $this->other->username));
        $I->sendAjaxPostRequest('/index.php?r=api/device/register', ['token' => $token]);
        $I->assertEquals($this->other->id, \Yii::$app->db->createCommand('SELECT user_id FROM {{%device_token}} WHERE token = :t', [':t' => $token])->queryScalar());

        NotificationService::notifyUser((int) $this->other->id, NotificationService::TYPE_ORDER_STATUS, 'Push test ' . $this->suffix, '/orders');
        $I->sendAjaxPostRequest('/index.php?r=api/device/unregister', ['token' => $token]);
        $I->seeResponseCodeIs(200);
        $I->assertSame(0, (int) \Yii::$app->db->createCommand('SELECT COUNT(*) FROM {{%device_token}} WHERE token = :t', [':t' => $token])->queryScalar());
    }

    public function markAllReadOnlyTouchesOwnerNotifications(FunctionalTester $I): void
    {
        NotificationService::notifyUser(
            (int) $this->customer->id,
            'system_notice',
            'Api first notice ' . $this->suffix,
            '/notifications',
            null,
            Notification::CATEGORY_SYSTEM,
        );
        NotificationService::notifyUser(
            (int) $this->customer->id,
            'loyalty_earned',
            'Api second notice ' . $this->suffix,
            '/notifications',
            null,
            Notification::CATEGORY_LOYALTY,
        );
        $foreignNotification = $this->notification($I, $this->other, 'Api untouched notice ' . $this->suffix);

        $I->haveHttpHeader('Authorization', 'Bearer ' . $this->login($I, $this->customer->username));
        $I->sendAjaxPostRequest('/index.php?r=api/notification/read-all');
        $I->seeResponseCodeIs(200);
        $I->assertSame(2, $this->json($I)['data']['updated']);

        $I->sendAjaxGetRequest('/index.php?r=api/notification/unread-count');
        $I->assertSame(0, $this->json($I)['data']['count']);
        $foreignNotification->refresh();
        $I->assertNull($foreignNotification->read_at);
    }

    public function favoritesAreOwnerScopedAndStaffIsForbidden(FunctionalTester $I): void
    {
        $this->product->image_data = 'test-product-image';
        $I->assertTrue($this->product->save(false, ['image_data']));
        $I->haveHttpHeader('Authorization', 'Bearer ' . $this->login($I, $this->customer->username));

        $I->sendAjaxPostRequest('/index.php?r=api/favorite/add', ['product_id' => $this->product->id]);
        $I->seeResponseCodeIs(201);
        $I->assertTrue($this->json($I)['data']['added']);

        $I->sendAjaxGetRequest('/index.php?r=api/favorite/index');
        $I->seeResponseCodeIs(200);
        $I->assertSame((int) $this->product->id, $this->json($I)['data'][0]['product_id']);
        $I->assertSame($this->product->getImageUrl(), $this->json($I)['data'][0]['product']['image_url']);

        $I->sendAjaxRequest('DELETE', '/index.php?r=api/favorite/remove&id=' . $this->product->id);
        $I->seeResponseCodeIs(200);
        $I->assertTrue($this->json($I)['data']['removed']);

        $staff = $this->user($I, 'api_staff_' . $this->suffix, 'staff');
        $I->haveHttpHeader('Authorization', 'Bearer ' . $this->login($I, $staff->username));
        $I->sendAjaxPostRequest('/index.php?r=api/favorite/add', ['product_id' => $this->product->id]);
        $I->seeResponseCodeIs(403);
    }

    public function reviewsRequireCompletedOwnedOrder(FunctionalTester $I): void
    {
        $order = $this->completedOrder($I, $this->customer);
        $payload = [
            'product_id' => $this->product->id,
            'order_id' => $order->id,
            'rating' => 5,
            'review' => 'Great api coffee ' . $this->suffix,
        ];

        $I->haveHttpHeader('Authorization', 'Bearer ' . $this->login($I, $this->customer->username));
        $I->sendAjaxGetRequest('/index.php?r=api/review/index&product_id=' . $this->product->id);
        $I->assertSame($order->id, $this->json($I)['data']['eligible_orders'][0]['id']);

        $I->sendAjaxPostRequest('/index.php?r=api/review/create', $payload);
        $I->seeResponseCodeIs(201);
        $I->assertSame(5, $this->json($I)['data']['rating']);

        $I->sendAjaxGetRequest('/index.php?r=api/review/index&product_id=' . $this->product->id);
        $I->seeResponseCodeIs(200);
        $reviews = $this->json($I)['data'];
        $I->assertSame($payload['review'], $reviews['reviews'][0]['review']);
        $I->assertSame(1, $reviews['summary']['count']);
        $I->assertCount(0, $reviews['eligible_orders']);

        $I->sendAjaxPostRequest('/index.php?r=api/review/create', $payload);
        $I->seeResponseCodeIs(400);

        $I->haveHttpHeader('Authorization', 'Bearer ' . $this->login($I, $this->other->username));
        $I->sendAjaxPostRequest('/index.php?r=api/review/create', $payload);
        $I->seeResponseCodeIs(400);
    }

    public function reviewsArePublicForGuests(FunctionalTester $I): void
    {
        $order = $this->completedOrder($I, $this->customer);
        $text = 'Guest visible review ' . $this->suffix;
        ReviewService::create(
            (int) $this->customer->id,
            (int) $this->product->id,
            (int) $order->id,
            4,
            $text,
        );

        $I->sendAjaxGetRequest('/index.php?r=api/review/index&product_id=' . $this->product->id);
        $I->seeResponseCodeIs(200);
        $reviews = $this->json($I)['data'];
        $I->assertSame($text, $reviews['reviews'][0]['review']);
        $I->assertSame($this->customer->full_name, $reviews['reviews'][0]['customer_name']);
        $I->assertSame($order->order_number, $reviews['reviews'][0]['order_number']);
        $I->assertCount(0, $reviews['eligible_orders']);

        $I->sendAjaxPostRequest('/index.php?r=api/review/create', [
            'product_id' => $this->product->id,
            'order_id' => $order->id,
            'rating' => 5,
            'review' => 'Guest cannot post ' . $this->suffix,
        ]);
        $I->seeResponseCodeIs(401);
    }

    private function addToCart(FunctionalTester $I, int $quantity): void
    {
        $I->sendAjaxPostRequest('/index.php?r=api/cart/add', [
            'product_id' => $this->product->id,
            'quantity' => $quantity,
        ]);
        $I->seeResponseCodeIs(200);
    }

    private function user(FunctionalTester $I, string $username, string $role): User
    {
        $user = new User([
            'username' => $username,
            'email' => $username . '@api-customer.test',
            'full_name' => 'API customer test ' . $role,
            'status' => User::STATUS_ACTIVE,
        ]);
        $user->setPassword(self::PASSWORD);
        $user->generateAuthKey();
        $I->assertTrue($user->save(), json_encode($user->getErrors()));
        $auth = Yii::$app->authManager;
        $I->assertNotNull($auth->getRole($role));
        $auth->assign($auth->getRole($role), $user->id);

        return $user;
    }

    private function product(FunctionalTester $I): Product
    {
        $category = new Category([
            'name' => 'Api customer category ' . $this->suffix,
            'status' => Category::STATUS_ACTIVE,
        ]);
        $I->assertTrue($category->save(), json_encode($category->getErrors()));

        $product = new Product([
            'name' => 'Api customer product ' . $this->suffix,
            'category_id' => $category->id,
            'price' => '40.00',
            'status' => Product::STATUS_ACTIVE,
        ]);
        $I->assertTrue($product->save(), json_encode($product->getErrors()));

        return $product;
    }

    private function points(FunctionalTester $I, User $user, int $points): bool
    {
        $transaction = new LoyaltyPointTransaction([
            'user_id' => $user->id,
            'points' => $points,
            'transaction_type' => LoyaltyPointTransaction::TYPE_EARN,
            'remarks' => 'Api customer fixture',
        ]);

        return $transaction->save();
    }

    private function reward(FunctionalTester $I, int $cost): Reward
    {
        $reward = new Reward([
            'name' => 'Api customer reward ' . $this->suffix,
            'description' => 'Api fixture',
            'point_cost' => $cost,
            'product_id' => $this->product->id,
            'status' => Reward::STATUS_ACTIVE,
        ]);
        $I->assertTrue($reward->save(), json_encode($reward->getErrors()));
        $this->reward = $reward;

        return $reward;
    }

    private function notification(FunctionalTester $I, User $user, string $message): Notification
    {
        NotificationService::notifyUser(
            (int) $user->id,
            'system_notice',
            $message,
            '/notifications',
            null,
            Notification::CATEGORY_SYSTEM,
        );
        $notification = Notification::find()->where(['message' => $message])->one();
        $I->assertNotNull($notification);

        return $notification;
    }

    private function completedOrder(FunctionalTester $I, User $user): Order
    {
        $order = new Order([
            'user_id' => $user->id,
            'order_number' => 'API-' . $this->suffix,
            'status' => Order::STATUS_COMPLETED,
            'total_amount' => '40.00',
        ]);
        $I->assertTrue($order->save(), json_encode($order->getErrors()));

        $item = new OrderItem([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'quantity' => 1,
            'unit_price' => '40.00',
            'subtotal' => '40.00',
        ]);
        $I->assertTrue($item->save(), json_encode($item->getErrors()));

        return $order;
    }

    private function login(FunctionalTester $I, string $username): string
    {
        $I->sendAjaxPostRequest('/index.php?r=api/auth/login', [
            'username' => $username,
            'password' => self::PASSWORD,
        ]);
        $I->seeResponseCodeIs(200);

        return (string) $this->json($I)['data']['token'];
    }

    /**
     * @return array<string, mixed>
     */
    private function json(FunctionalTester $I): array
    {
        return json_decode($I->grabPageSource(), true, 512, JSON_THROW_ON_ERROR);
    }
}
