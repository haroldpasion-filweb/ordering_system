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
use app\services\LoyaltyService;
use app\services\Navigation;
use app\services\NotificationService;
use app\services\OrderStatusService;
use app\tests\Support\FunctionalTester;
use Yii;
use yii\rbac\DbManager;
use yii\web\BadRequestHttpException;

final class LoyaltyCest
{
    public function _before(FunctionalTester $I): void
    {
        Yii::$app->set('authManager', DbManager::class);
        $auth = Yii::$app->authManager;
        $customer = $auth->getRole('customer');
        if ($customer === null) {
            $customer = $auth->createRole('customer');
            $auth->add($customer);
        }
        foreach (['customer.access', 'loyalty.view', 'loyalty.redeem'] as $name) {
            $permission = $auth->getPermission($name);
            if ($permission === null) {
                $permission = $auth->createPermission($name);
                $permission->description = $name;
                $auth->add($permission);
            }
            if (!$auth->hasChild($customer, $permission)) {
                $auth->addChild($customer, $permission);
            }
        }
    }

    public function completedOrderEarnsFloorPointsPlusBonusOnce(FunctionalTester $I): void
    {
        $user = $this->user($I, 'earn');
        $order = $this->order($I, $user, '1250');

        LoyaltyService::earnForCompletedOrder($order);
        LoyaltyService::earnForCompletedOrder($order);

        $earn = LoyaltyPointTransaction::find()
            ->where(['user_id' => $user->id, 'order_id' => $order->id, 'transaction_type' => LoyaltyPointTransaction::TYPE_EARN])
            ->one();
        $I->assertNotNull($earn);
        $points = (int) $earn->points;
        $base = LoyaltyService::pointsForAmount(1250.0);
        $I->assertGreaterThanOrEqual($base + LoyaltyService::BONUS_MIN, $points);
        $I->assertLessThanOrEqual($base + LoyaltyService::BONUS_MAX, $points);
        $I->assertStringContainsString('base +', (string) $earn->remarks);

        $summary = LoyaltyService::summary((int) $user->id);
        $I->assertSame($points, $summary['current']);
        $I->assertSame($points, $summary['lifetimeEarned']);
        $I->assertSame(1, (int) LoyaltyPointTransaction::find()
            ->where(['user_id' => $user->id, 'order_id' => $order->id, 'transaction_type' => LoyaltyPointTransaction::TYPE_EARN])
            ->count());
    }

    public function orderBelowOneHundredPesosEarnsBonusOnly(FunctionalTester $I): void
    {
        $user = $this->user($I, 'small');
        $order = $this->order($I, $user, '99.99');

        LoyaltyService::earnForCompletedOrder($order);

        $points = LoyaltyService::balance((int) $user->id);
        $I->assertGreaterThanOrEqual(LoyaltyService::BONUS_MIN, $points);
        $I->assertLessThanOrEqual(LoyaltyService::BONUS_MAX, $points);
        $I->assertSame(1, (int) LoyaltyPointTransaction::find()
            ->where(['user_id' => $user->id, 'order_id' => $order->id])
            ->count());
    }

    public function completingOrderThroughStatusServiceAwardsPointsOnce(FunctionalTester $I): void
    {
        $user = $this->user($I, 'flow');
        $order = $this->order($I, $user, '250', Order::STATUS_READY_FOR_PICKUP);

        (new OrderStatusService())->process($order, (int) $user->id);

        $points = LoyaltyService::balance((int) $user->id);
        $base = LoyaltyService::pointsForAmount(250.0);
        $I->assertGreaterThanOrEqual($base + LoyaltyService::BONUS_MIN, $points);
        $I->assertLessThanOrEqual($base + LoyaltyService::BONUS_MAX, $points);
        $I->assertSame(1, (int) LoyaltyPointTransaction::find()
            ->where(['user_id' => $user->id, 'order_id' => $order->id, 'transaction_type' => LoyaltyPointTransaction::TYPE_EARN])
            ->count());
    }

    public function redemptionDeductsPointsAndCreatesNotification(FunctionalTester $I): void
    {
        $this->rewardProduct($I);
        $user = $this->user($I, 'redeem');
        LoyaltyService::earnForCompletedOrder($this->order($I, $user, '5000'));
        $earned = LoyaltyService::balance((int) $user->id);
        $I->amLoggedInAs($user);
        $I->amOnRoute('loyalty/index');
        $I->see('Redeem your points', 'h2');
        $I->see('Your loyalty snapshot');
        $I->see('Menu treat:');
        $I->seeElement('.navbar [aria-label*="My rewards: ' . $earned . ' points"]');
        $I->see('Lifetime earned', '.dropdown-menu');
        $I->see('Lifetime redeemed', '.dropdown-menu');
        $I->submitForm('form[action*="loyalty%2Fredeem"]', []);

        $I->assertSame($earned - 50, LoyaltyService::balance((int) $user->id));
        $I->assertSame(50, LoyaltyService::lifetimeRedeemed((int) $user->id));
        $redemption = LoyaltyPointTransaction::find()
            ->where(['user_id' => $user->id, 'transaction_type' => LoyaltyPointTransaction::TYPE_REDEEM])
            ->one();
        $I->assertNotNull($redemption);
        $I->assertNotNull($redemption->order_id);

        $order = Order::findOne($redemption->order_id);
        $I->assertNotNull($order);
        $I->assertSame(Order::STATUS_PENDING, $order->status);
        $I->assertSame('0.00', (string) $order->total_amount);

        $reward = Reward::findOne(['name' => 'Free Coffee']);
        $item = OrderItem::findOne(['order_id' => $order->id]);
        $I->assertNotNull($item);
        $I->assertSame((string) $reward?->product?->name, (string) $item->product_name);

        $notification = Notification::find()
            ->where(['user_id' => $user->id, 'type' => NotificationService::TYPE_LOYALTY_REDEEMED])
            ->one();
        $I->assertNotNull($notification);
        $I->assertStringContainsString('Free Coffee', (string) $notification->message);
        $I->assertStringContainsString('50 points were deducted', (string) $notification->message);
        $I->assertStringContainsString('Remaining balance: ' . ($earned - 50) . ' points', (string) $notification->message);
        $I->assertStringContainsString($order->order_number, (string) $notification->message);
        $I->assertSame(Navigation::url(Navigation::ORDER_VIEW)[0], $notification->target_route);
        $I->assertSame((int) $order->id, (int) $notification->target_id);

        $balanceAfterRedeem = LoyaltyService::balance((int) $user->id);
        LoyaltyService::earnForCompletedOrder($order);
        $I->assertSame($balanceAfterRedeem, LoyaltyService::balance((int) $user->id));
        $I->assertSame(0, (int) LoyaltyPointTransaction::find()
            ->where(['order_id' => $order->id, 'transaction_type' => LoyaltyPointTransaction::TYPE_EARN])
            ->count());
    }

    public function expiredRewardIsNotRedeemable(FunctionalTester $I): void
    {
        $this->rewardProduct($I);
        $reward = Reward::findOne(['name' => 'Free Coffee']);
        $I->assertTrue($reward->isRedeemable());
        $reward->expires_at = time() - 60;
        $reward->save(false);
        $I->assertFalse($reward->isRedeemable());
        $I->assertSame(0, (int) Reward::availableQuery()->andWhere(['reward.id' => $reward->id])->count());
    }

    public function staffCanCreateMappedRewards(FunctionalTester $I): void
    {
        $product = $this->rewardProduct($I);
        $staff = $this->user($I, 'reward_staff', 'staff');
        $name = 'Staff treat ' . substr(bin2hex(random_bytes(4)), 0, 8);

        $I->amLoggedInAs($staff);
        $I->amOnRoute('reward/index');
        $I->see('Create reward');
        $I->amOnRoute('reward/create');
        $I->submitForm('form[action*="reward%2Fcreate"]', ['Reward' => [
            'name' => $name,
            'description' => 'Created by staff.',
            'point_cost' => 75,
            'product_id' => $product->id,
            'status' => Reward::STATUS_ACTIVE,
        ]]);

        $reward = Reward::findOne(['name' => $name]);
        $I->assertNotNull($reward);
        $I->assertSame((int) $product->id, (int) $reward->product_id);
        $I->assertSame(75, (int) $reward->point_cost);
        $log = ActivityLog::findOne(['event' => ActivityLog::REWARD_CREATED, 'user_id' => $staff->id]);
        $I->assertNotNull($log);
        $I->assertSame($staff->username, $log->username_snapshot);
        $I->assertSame('POST', $log->method);
        $I->assertSame(302, (int) $log->status_code);
        $I->assertSame(0, (int) ActivityLog::find()->where(['event' => ActivityLog::ACTION_CREATE, 'route' => 'reward/create', 'user_id' => $staff->id])->count());
    }

    public function tierUpgradeNotificationIsSentOnce(FunctionalTester $I): void
    {
        $user = $this->user($I, 'tier');
        $order = $this->order($I, $user, '10000');

        LoyaltyService::earnForCompletedOrder($order);
        LoyaltyService::earnForCompletedOrder($order);

        $summary = LoyaltyService::summary((int) $user->id);
        $I->assertSame(LoyaltyService::TIER_SILVER, $summary['tier']);
        $I->assertSame(1, (int) Notification::find()
            ->where(['user_id' => $user->id, 'type' => NotificationService::TYPE_LOYALTY_TIER_UP])
            ->count());
    }

    public function adminCanOpenLoyaltyPages(FunctionalTester $I): void
    {
        $I->amLoggedInAs($this->adminUser($I));

        foreach ([
            'reward/index' => 'Rewards',
            'admin-loyalty/index' => 'Loyalty overview',
            'admin-loyalty/transactions' => 'Loyalty transactions',
            'admin-loyalty/redemptions' => 'Reward redemption history',
            'admin-loyalty/adjust' => 'Adjust loyalty points',
            'report/loyalty' => 'Loyalty report',
        ] as $route => $heading) {
            $I->amOnRoute($route);
            $I->see($heading, 'h1');
        }
    }

    public function adminAdjustmentCreatesLedgerAndAuditEntry(FunctionalTester $I): void
    {
        $user = $this->user($I, 'credit');
        $admin = $this->adminUser($I);
        $I->amLoggedInAs($admin);
        $I->amOnRoute('admin-loyalty/adjust');
        $I->submitForm('form[action*="admin-loyalty%2Fadjust"]', ['AdjustPointsForm' => [
            'userId' => $user->id,
            'points' => 25,
            'remarks' => 'Functional test credit',
        ]]);

        $I->see('Loyalty points adjusted and logged.');
        $I->assertSame(25, LoyaltyService::balance((int) $user->id));
        $I->assertSame(1, (int) ActivityLog::find()
            ->where(['event' => ActivityLog::POINTS_ADJUSTED, 'user_id' => $admin->id])
            ->count());
        $log = ActivityLog::findOne(['event' => ActivityLog::POINTS_ADJUSTED, 'user_id' => $admin->id]);
        $I->assertSame('POST', $log->method);
        $I->assertSame(302, (int) $log->status_code);
    }

    public function negativeAdjustmentCannotDriveBalanceBelowZero(FunctionalTester $I): void
    {
        $user = $this->user($I, 'adjust');
        $form = new \app\models\AdjustPointsForm([
            'userId' => $user->id,
            'points' => -5,
            'remarks' => 'Functional test deduction',
        ]);

        try {
            LoyaltyService::adjust($form, (int) $user->id);
            $I->fail('A negative adjustment below zero should be rejected.');
        } catch (BadRequestHttpException $exception) {
            $I->assertSame(0, LoyaltyService::balance((int) $user->id));
        }
    }

    private function adminUser(FunctionalTester $I): User
    {
        $user = $this->user($I, 'admin');
        $auth = Yii::$app->authManager;
        $role = $auth->createRole('loyalty_admin_' . substr(bin2hex(random_bytes(4)), 0, 8));
        $auth->add($role);
        foreach ([
            'reward.index', 'reward.view', 'reward.create', 'reward.update', 'reward.delete',
            'loyalty.view', 'loyalty.transaction.index', 'loyalty.adjust', 'reports.view',
            'loyalty.report',
        ] as $name) {
            $permission = $auth->getPermission($name);
            if ($permission === null) {
                $permission = $auth->createPermission($name);
                $auth->add($permission);
            }
            $auth->addChild($role, $permission);
        }
        $auth->assign($role, $user->id);

        return $user;
    }

    private function rewardProduct(FunctionalTester $I): Product
    {
        $suffix = substr(bin2hex(random_bytes(4)), 0, 8);
        $category = new Category([
            'name' => 'Reward category ' . $suffix,
            'status' => Category::STATUS_ACTIVE,
        ]);
        $I->assertTrue($category->save(), json_encode($category->errors));

        $product = new Product([
            'name' => 'Reward treat ' . $suffix,
            'category_id' => $category->id,
            'price' => '150.00',
            'status' => Product::STATUS_ACTIVE,
        ]);
        $I->assertTrue($product->save(), json_encode($product->errors));

        $reward = Reward::findOne(['name' => 'Free Coffee']);
        $I->assertNotNull($reward);
        $reward->product_id = $product->id;
        $I->assertTrue($reward->save(), json_encode($reward->errors));

        return $product;
    }

    private function user(FunctionalTester $I, string $prefix, string $role = 'customer'): User
    {
        $suffix = substr(bin2hex(random_bytes(4)), 0, 8);
        $user = new User([
            'username' => $prefix . '_' . $suffix,
            'email' => $prefix . '_' . $suffix . '@example.test',
            'full_name' => 'Loyalty ' . $prefix,
            'status' => User::STATUS_ACTIVE,
        ]);
        $user->setPassword('TestPassword123!');
        $user->generateAuthKey();
        $I->assertTrue($user->save(), json_encode($user->errors));

        $auth = Yii::$app->authManager;
        $authRole = $auth->getRole($role);
        $I->assertNotNull($authRole);
        $auth->assign($authRole, $user->id);

        return $user;
    }

    private function order(
        FunctionalTester $I,
        User $user,
        string $total,
        string $status = Order::STATUS_COMPLETED,
    ): Order {
        $order = new Order([
            'user_id' => $user->id,
            'order_number' => 'LOY-' . substr(bin2hex(random_bytes(5)), 0, 10),
            'status' => $status,
            'total_amount' => $total,
        ]);
        $I->assertTrue($order->save(), json_encode($order->errors));

        return $order;
    }
}
