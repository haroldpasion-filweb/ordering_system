<?php

declare(strict_types=1);

namespace app\commands\seeders;

use app\models\Favorite;
use app\models\Order;
use app\models\OrderItem;
use app\models\Product;
use app\models\ProductReview;
use app\models\User;
use app\services\AdminAccessRecovery;
use app\services\LoyaltyService;
use app\services\OrderStatusService;
use RuntimeException;
use Yii;

final class DemoDataSeeder
{
    /**
     * @return array{users:int,favorites:int,orders:int,reviews:int}
     */
    public function run(): array
    {
        $auth = Yii::$app->authManager;
        AdminAccessRecovery::restoreAdminRoleAccess();
        [$logoData, $logoMime, $logoName] = $this->loadDefaultLogo();

        $users = $this->seedUsers($auth, $logoData, $logoMime, $logoName);
        $orders = $this->seedOrders();
        $favorites = $this->seedFavorites();
        $reviews = $this->seedReviews();

        return ['users' => $users, 'favorites' => $favorites, 'orders' => $orders, 'reviews' => $reviews];
    }

    /**
     * @return int users inserted
     */
    private function seedUsers($auth, string $logoData, string $logoMime, string $logoName): int
    {
        $records = [
            ['demo_admin', 'demo.admin@cafebara.test', 'Demo Admin', 'admin'],
            ['demo_staff', 'demo.staff@cafebara.test', 'Demo Staff', 'staff'],
            ['demo_customer1', 'demo.customer1@cafebara.test', 'Demo Customer One', 'customer'],
            ['demo_customer2', 'demo.customer2@cafebara.test', 'Demo Customer Two', 'customer'],
        ];
        $added = 0;
        foreach ($records as [$username, $email, $fullName, $roleName]) {
            $user = User::find()->where(['or', ['username' => $username], ['email' => $email]])->one();
            if ($user === null) {
                $user = new User([
                    'username' => $username,
                    'email' => $email,
                    'full_name' => $fullName,
                    'status' => User::STATUS_ACTIVE,
                    'image_data' => $logoData,
                    'image_mime' => $logoMime,
                    'image_name' => $logoName,
                ]);
                $user->setPassword('CafebaraTest123!');
                $user->generateAuthKey();
                if (!$user->save()) {
                    throw new RuntimeException('Could not seed demo user ' . $username . ': ' . json_encode($user->getErrors()));
                }
                $added++;
            }
            if ($auth->getRolesByUser($user->getId()) === []) {
                $role = $auth->getRole($roleName);
                if ($role !== null) {
                    $auth->assign($role, $user->getId());
                }
            }
        }
        return $added;
    }

    private function seedOrders(): int
    {
        $customer = User::findOne(['username' => 'demo_customer1']) ?? User::findOne(['username' => 'seed_customer']);
        $staff = User::findOne(['username' => 'demo_staff']) ?? User::findOne(['username' => 'seed_staff']);
        if ($customer === null || $staff === null) {
            return 0;
        }
        $products = Product::find()->where(['status' => Product::STATUS_ACTIVE])->limit(3)->all();
        if (count($products) < 2) {
            return 0;
        }

        $created = 0;
        foreach ([
            ['qty' => [1, 2], 'status' => Order::STATUS_COMPLETED],
            ['qty' => [1, 1], 'status' => Order::STATUS_PENDING],
        ] as $spec) {
            $order = new Order([
                'user_id' => (int) $customer->id,
                'status' => Order::STATUS_PENDING,
                'created_by' => (int) $customer->id,
            ]);
            $total = 0.0;
            $items = [];
            foreach ($spec['qty'] as $i => $qty) {
                $p = $products[$i % count($products)];
                $price = (float) $p->price;
                $total += $price * $qty;
                $items[] = ['product' => $p, 'qty' => $qty, 'price' => $price];
            }
            $order->total_amount = number_format($total, 2, '.', '');
            if (!$order->save()) {
                continue;
            }
            foreach ($items as $item) {
                $oi = new OrderItem([
                    'order_id' => (int) $order->id,
                    'product_id' => (int) $item['product']->id,
                    'quantity' => $item['qty'],
                    'price' => number_format($item['price'], 2, '.', ''),
                ]);
                $oi->save(false);
            }
            $created++;

            if ($spec['status'] === Order::STATUS_COMPLETED) {
                // Walk status to completed to trigger loyalty/notifications safely.
                OrderStatusService::updateStatus($order, Order::STATUS_CONFIRMED, (int) $staff->id);
                $order->refresh();
                OrderStatusService::updateStatus($order, Order::STATUS_PROCESSING, (int) $staff->id);
                $order->refresh();
                OrderStatusService::updateStatus($order, Order::STATUS_READY_FOR_PICKUP, (int) $staff->id);
                $order->refresh();
                OrderStatusService::updateStatus($order, Order::STATUS_COMPLETED, (int) $staff->id);
            }
        }
        return $created;
    }

    private function seedFavorites(): int
    {
        $customer = User::findOne(['username' => 'demo_customer1']) ?? User::findOne(['username' => 'seed_customer']);
        $product = Product::find()->where(['status' => Product::STATUS_ACTIVE])->one();
        if ($customer === null || $product === null) {
            return 0;
        }
        $exists = Favorite::find()->where(['user_id' => $customer->id, 'product_id' => $product->id])->exists();
        if ($exists) {
            return 0;
        }
        $fav = new Favorite(['user_id' => (int) $customer->id, 'product_id' => (int) $product->id]);
        return $fav->save() ? 1 : 0;
    }

    private function seedReviews(): int
    {
        $customer = User::findOne(['username' => 'demo_customer1']) ?? User::findOne(['username' => 'seed_customer']);
        if ($customer === null) {
            return 0;
        }
        $completed = Order::find()->where(['user_id' => $customer->id, 'status' => Order::STATUS_COMPLETED])->one();
        if ($completed === null) {
            return 0;
        }
        $item = OrderItem::find()->where(['order_id' => $completed->id])->one();
        if ($item === null) {
            return 0;
        }
        $exists = ProductReview::find()->where([
            'user_id' => $customer->id, 'product_id' => $item->product_id, 'order_id' => $completed->id,
        ])->exists();
        if ($exists) {
            return 0;
        }
        $review = new ProductReview([
            'user_id' => (int) $customer->id,
            'product_id' => (int) $item->product_id,
            'order_id' => (int) $completed->id,
            'rating' => 5,
            'review' => 'Great coffee and fast pickup. Seeded demo review.',
        ]);
        return $review->save() ? 1 : 0;
    }

    /**
     * @return array{string,string,string}
     */
    private function loadDefaultLogo(): array
    {
        foreach ([Yii::getAlias('@app/web/Cafebara_logo-320.png'), Yii::getAlias('@app/web/Cafebara_logo.png')] as $path) {
            if (is_file($path) && is_readable($path)) {
                $data = file_get_contents($path);
                $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'image/png';
                if ($data !== false && $data !== '') {
                    return [$data, $mime, basename($path)];
                }
            }
        }
        throw new RuntimeException('Default logo missing for demo seed.');
    }
}
