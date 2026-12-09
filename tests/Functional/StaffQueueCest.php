<?php

declare(strict_types=1);

namespace app\tests\Functional;

use app\models\Category;
use app\models\Order;
use app\models\Product;
use app\models\User;
use app\services\OrderService;
use app\services\OrderStatusService;
use app\tests\Support\FunctionalTester;
use Yii;
use yii\web\BadRequestHttpException;
use yii\rbac\DbManager;

final class StaffQueueCest
{
    public function queueButtonAdvancesOrderAndOnlyReturnsToLocalPaths(FunctionalTester $I): void
    {
        Yii::$app->set('authManager', DbManager::class);
        $auth = Yii::$app->authManager;
        $suffix = bin2hex(random_bytes(4));
        $users = [];
        foreach (['customer', 'staff'] as $role) {
            $user = new User([
                'username' => 'queue_' . $role . '_' . $suffix,
                'email' => 'queue_' . $role . '_' . $suffix . '@example.test',
                'full_name' => 'Queue ' . $role,
                'status' => User::STATUS_ACTIVE,
            ]);
            $user->setPassword('TestPassword123!');
            $user->generateAuthKey();
            $I->assertTrue($user->save(), json_encode($user->getErrors()));
            $auth->assign($auth->getRole($role), $user->id);
            $users[$role] = $user;
        }
        $category = new Category(['name' => 'Queue ' . $suffix, 'status' => Category::STATUS_ACTIVE]);
        $I->assertTrue($category->save(), json_encode($category->getErrors()));
        $product = new Product([
            'name' => 'Queue latte ' . $suffix,
            'category_id' => $category->id,
            'price' => '25.00',
            'status' => Product::STATUS_ACTIVE,
        ]);
        $I->assertTrue($product->save(), json_encode($product->getErrors()));
        $order = (new OrderService())->create((int) $users['customer']->id, [['product_id' => $product->id, 'quantity' => 2]]);

        // Other tests leave open orders behind; the oldest order is listed first, so make ours the oldest.
        Order::updateAll(['created_at' => 1], ['id' => $order->id]);
        $form = '.ops-queue form[action$="id=' . $order->id . '"]';

        $I->amLoggedInAs($users['staff']);
        $I->amOnRoute('staff/index');
        $I->see($order->order_number, '.ops-queue');
        $I->see('Confirm order', $form);

        // The dashboard form returns to the dashboard.
        $I->submitForm($form, []);
        $I->seeInCurrentUrl('r=staff%2Findex');
        $I->assertSame(Order::STATUS_CONFIRMED, (string) Order::findOne($order->id)->status);

        // Protocol-relative and backslash paths point at another site and must fall back to the order page.
        foreach (['//evil.example/x', '/\evil.example/x'] as $offsite) {
            $I->amOnRoute('staff/index');
            $I->submitForm($form, ['returnUrl' => $offsite]);
            $I->dontSeeInCurrentUrl('evil.example');
            $I->seeInCurrentUrl('r=order%2Fview');
        }
        $I->assertSame(Order::STATUS_READY_FOR_PICKUP, (string) Order::findOne($order->id)->status);
    }

    public function customerEditLosesToStaffConfirmMadeAfterPageLoad(FunctionalTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $customer = new User([
            'username' => 'race_' . $suffix,
            'email' => 'race_' . $suffix . '@example.test',
            'full_name' => 'Race customer',
            'status' => User::STATUS_ACTIVE,
        ]);
        $customer->setPassword('TestPassword123!');
        $customer->generateAuthKey();
        $I->assertTrue($customer->save(), json_encode($customer->getErrors()));
        $category = new Category(['name' => 'Race ' . $suffix, 'status' => Category::STATUS_ACTIVE]);
        $I->assertTrue($category->save(), json_encode($category->getErrors()));
        $product = new Product([
            'name' => 'Race latte ' . $suffix,
            'category_id' => $category->id,
            'price' => '25.00',
            'status' => Product::STATUS_ACTIVE,
        ]);
        $I->assertTrue($product->save(), json_encode($product->getErrors()));
        $items = [['product_id' => $product->id, 'quantity' => 1]];
        $stale = (new OrderService())->create((int) $customer->id, $items);

        // Staff confirm while the customer's edit form still holds the pending copy.
        (new OrderStatusService())->process(Order::findOne($stale->id), (int) $customer->id);
        $I->expectThrowable(
            BadRequestHttpException::class,
            static fn() => (new OrderService())->update($stale, [['product_id' => $product->id, 'quantity' => 5]]),
        );
        $I->assertSame(1, (int) Order::findOne($stale->id)->getItems()->sum('quantity'));
    }
}
