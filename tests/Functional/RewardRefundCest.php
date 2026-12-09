<?php

declare(strict_types=1);

namespace app\tests\Functional;

use app\models\Category;
use app\models\LoyaltyPointTransaction;
use app\models\Order;
use app\models\Product;
use app\models\Reward;
use app\models\User;
use app\services\LoyaltyService;
use app\services\OrderStatusService;
use app\tests\Support\FunctionalTester;
use Yii;
use yii\rbac\DbManager;

final class RewardRefundCest
{
    public function cancellingRewardOrderRefundsPointsOnce(FunctionalTester $I): void
    {
        Yii::$app->set('authManager', DbManager::class);
        $suffix = bin2hex(random_bytes(4));
        $user = new User([
            'username' => 'refund_' . $suffix,
            'email' => 'refund_' . $suffix . '@example.test',
            'full_name' => 'Refund customer',
            'status' => User::STATUS_ACTIVE,
        ]);
        $user->setPassword('TestPassword123!');
        $user->generateAuthKey();
        $I->assertTrue($user->save(), json_encode($user->getErrors()));
        $category = new Category(['name' => 'Refund ' . $suffix, 'status' => Category::STATUS_ACTIVE]);
        $I->assertTrue($category->save(), json_encode($category->getErrors()));
        $product = new Product([
            'name' => 'Refund latte ' . $suffix,
            'category_id' => $category->id,
            'price' => '25.00',
            'status' => Product::STATUS_ACTIVE,
        ]);
        $I->assertTrue($product->save(), json_encode($product->getErrors()));
        $reward = new Reward([
            'name' => 'Refund reward ' . $suffix,
            'description' => 'Refund fixture',
            'point_cost' => 50,
            'product_id' => $product->id,
            'status' => Reward::STATUS_ACTIVE,
        ]);
        $I->assertTrue($reward->save(), json_encode($reward->getErrors()));
        $userId = (int) $user->id;
        $grant = new LoyaltyPointTransaction([
            'user_id' => $userId,
            'points' => 80,
            'transaction_type' => LoyaltyPointTransaction::TYPE_ADJUST,
        ]);
        $I->assertTrue($grant->save(), json_encode($grant->getErrors()));

        $order = Order::findOne(LoyaltyService::redeem($reward, $userId)->order_id);
        $I->assertSame(30, LoyaltyService::balance($userId));
        // Editing would reprice the free order at full price while the points stay spent.
        $I->assertFalse($order->isEditableByCustomer());

        (new OrderStatusService())->cancel($order, $userId, false);
        $I->assertSame(80, LoyaltyService::balance($userId));
        // Already refunded: a repeat call must not pay out again.
        LoyaltyService::refundForCancelledOrder(Order::findOne($order->id));
        $I->assertSame(80, LoyaltyService::balance($userId));
    }
}
