<?php

declare(strict_types=1);

namespace app\tests\Functional;

use app\models\ApplicationSettings;
use app\models\Category;
use app\models\Order;
use app\models\OrderItem;
use app\models\Product;
use app\models\User;
use app\modules\api\models\ApiToken;
use app\services\OrderService;
use app\tests\Support\FunctionalTester;
use Yii;
use yii\rbac\DbManager;

final class ApiCest
{
    private User $customer;
    private string $password = 'ApiTest1234!';
    private int $productId;

    public function _before(FunctionalTester $I): void
    {
        Yii::$app->set('authManager', DbManager::class);
        $suffix = substr(bin2hex(random_bytes(4)), 0, 8);
        $this->customer = $this->createUser($I, 'api_customer_' . $suffix, $suffix, 'customer');
        $this->createUser($I, 'api_other_' . $suffix, 'other' . $suffix, 'customer');

        $category = new Category([
            'name' => 'API ' . $suffix,
            'status' => Category::STATUS_ACTIVE,
        ]);
        $I->assertTrue($category->save(), json_encode($category->getErrors()));
        $product = new Product([
            'name' => 'API product ' . $suffix,
            'category_id' => $category->id,
            'price' => '25.00',
            'status' => Product::STATUS_ACTIVE,
        ]);
        $I->assertTrue($product->save(), json_encode($product->getErrors()));
        $this->productId = (int) $product->id;
    }

    public function loginReturnsTokenAndProfileHidesSecrets(FunctionalTester $I): void
    {
        $token = $this->login($I, $this->customer->username);
        $I->assertNotEmpty($token);

        $I->haveHttpHeader('Authorization', 'Bearer ' . $token);
        $I->sendAjaxGetRequest('/index.php?r=api/auth/profile');
        $I->seeResponseCodeIs(200);
        $profile = $this->json($I)['data'];
        $I->assertSame($this->customer->username, $profile['username']);
        $I->assertArrayNotHasKey('password_hash', $profile);
        $I->assertArrayNotHasKey('auth_key', $profile);
    }

    public function customerAppOnlyAcceptsCustomerAccounts(FunctionalTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $staff = $this->createUser($I, 'api_staff_' . $suffix, 'staff' . $suffix, 'staff');
        $admin = $this->createUser($I, 'api_admin_' . $suffix, 'admin' . $suffix, 'admin');
        $unassigned = $this->createUser($I, 'api_none_' . $suffix, 'none' . $suffix, null);

        $staffToken = $this->login($I, $staff->username);
        $staffTokenCount = ApiToken::find()->where(['user_id' => $staff->id])->count();
        $I->haveHttpHeader('X-Cafebara-App', 'customer');
        foreach ([$staff, $admin, $unassigned] as $user) {
            $I->sendAjaxPostRequest('/index.php?r=api/auth/login', [
                'username' => $user->username,
                'password' => $this->password,
            ]);
            $I->seeResponseCodeIs(403);
            $I->assertSame('customer_only', $this->json($I)['error']['code']);
        }
        $I->assertSame($staffTokenCount, ApiToken::find()->where(['user_id' => $staff->id])->count());

        $I->haveHttpHeader('Authorization', 'Bearer ' . $staffToken);
        $I->sendAjaxGetRequest('/index.php?r=api/auth/profile');
        $I->seeResponseCodeIs(401);
        $I->assertSame('customer_only', $this->json($I)['error']['code']);
        $I->sendAjaxGetRequest('/index.php?r=api/favorite/index');
        $I->seeResponseCodeIs(401);
        $I->assertSame('customer_only', $this->json($I)['error']['code']);
        $I->sendAjaxGetRequest('/index.php?r=api/review/index&product_id=' . $this->productId);
        $I->seeResponseCodeIs(401);
        $I->sendAjaxGetRequest('/index.php?r=api/product/index');
        $I->seeResponseCodeIs(200);

        $I->haveHttpHeader('X-Cafebara-App', 'other');
        $I->sendAjaxGetRequest('/index.php?r=api/auth/profile');
        $I->seeResponseCodeIs(200);
        $I->haveHttpHeader('X-Cafebara-App', 'customer');
        $customerToken = $this->login($I, $this->customer->username);
        $I->haveHttpHeader('Authorization', 'Bearer ' . $customerToken);
        $I->sendAjaxGetRequest('/index.php?r=api/auth/profile');
        $I->seeResponseCodeIs(200);

        Yii::$app->authManager->assign(Yii::$app->authManager->getRole('staff'), $this->customer->id);
        $I->sendAjaxGetRequest('/index.php?r=api/auth/profile');
        $I->seeResponseCodeIs(401);
        $I->assertSame('customer_only', $this->json($I)['error']['code']);
    }

    public function customerAppRegistrationReturnsUsableToken(FunctionalTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $I->haveHttpHeader('X-Cafebara-App', 'customer');
        $I->sendAjaxPostRequest('/index.php?r=api/auth/register', [
            'username' => 'api_new_' . $suffix,
            'email' => $suffix . '@register.test',
            'fullName' => 'New customer',
            'password' => 'CustomerTest123!',
            'passwordConfirm' => 'CustomerTest123!',
        ]);
        $I->seeResponseCodeIs(200);
        $I->haveHttpHeader('Authorization', 'Bearer ' . $this->json($I)['data']['token']);
        $I->sendAjaxGetRequest('/index.php?r=api/auth/profile');
        $I->seeResponseCodeIs(200);
        $I->assertSame('api_new_' . $suffix, $this->json($I)['data']['username']);
    }

    public function unauthorizedRequestsAreRejected(FunctionalTester $I): void
    {
        $I->sendAjaxGetRequest('/index.php?r=api/order/index');
        $I->seeResponseCodeIs(401);
        $I->assertSame('unauthorized', $this->json($I)['error']['code']);

        $I->haveHttpHeader('Authorization', 'Bearer not-a-real-token');
        $I->sendAjaxGetRequest('/index.php?r=api/order/index');
        $I->seeResponseCodeIs(401);
    }

    public function profileImageIsPrivateToTokenOwner(FunctionalTester $I): void
    {
        $I->sendAjaxGetRequest('/index.php?r=api/auth/profile-image');
        $I->seeResponseCodeIs(401);

        $token = $this->login($I, $this->customer->username);
        $I->haveHttpHeader('Authorization', 'Bearer ' . $token);
        $I->sendAjaxGetRequest('/index.php?r=api/auth/profile-image');
        $I->seeResponseCodeIs(404);

        $this->customer->image_data = 'test-image-bytes';
        $this->customer->image_mime = 'image/png';
        $I->assertTrue($this->customer->save(false, ['image_data', 'image_mime']));
        $I->sendAjaxGetRequest('/index.php?r=api/auth/profile-image');
        $I->seeResponseCodeIs(200);
        $I->assertSame('image/png', Yii::$app->response->headers->get('Content-Type'));
        $I->assertSame('private, no-store', Yii::$app->response->headers->get('Cache-Control'));
        $I->assertSame('test-image-bytes', $I->grabPageSource());

        $suffix = bin2hex(random_bytes(4));
        $other = $this->createUser($I, 'api_photo_' . $suffix, $suffix, 'customer');
        $I->haveHttpHeader('Authorization', 'Bearer ' . $this->login($I, $other->username));
        $I->sendAjaxGetRequest('/index.php?r=api/auth/profile-image&id=' . $this->customer->id);
        $I->seeResponseCodeIs(404);
    }

    public function catalogIsPublicAndPaginated(FunctionalTester $I): void
    {
        $I->sendAjaxGetRequest('/index.php?r=api/product/index');
        $I->seeResponseCodeIs(200);
        $products = $this->json($I);
        $I->assertTrue($products['success']);
        $I->assertNotEmpty($products['data']);
        $I->assertArrayHasKey('pagination', $products['meta']);

        $I->sendAjaxGetRequest('/index.php?r=api/product/view&id=' . $this->productId);
        $I->seeResponseCodeIs(200);
        $view = $this->json($I)['data'];
        $I->assertSame('API product', substr($view['name'], 0, 11));
        $I->assertStringStartsWith('API ', $view['category_name']);

        $I->sendAjaxGetRequest('/index.php?r=api/category/index');
        $I->seeResponseCodeIs(200);
        $I->assertArrayHasKey('pagination', $this->json($I)['meta']);

        $product = Product::findOne($this->productId);
        $query = rawurlencode((string) $product->name);
        $I->sendAjaxGetRequest('/index.php?r=api/product/index&q=' . $query);
        $I->seeResponseCodeIs(200);
        $filtered = $this->json($I)['data'];
        $I->assertSame([$this->productId], array_column($filtered, 'id'));
        $I->assertSame('In Stock', $filtered[0]['stock_label']);
        $I->assertSame(Category::findOne($product->category_id)->name, $filtered[0]['category_name']);
        $I->assertNull($filtered[0]['rating']);

        $I->sendAjaxGetRequest('/index.php?r=api/product/index&category_id=' . (int) $product->category_id);
        $I->seeResponseCodeIs(200);
        $I->assertContains($this->productId, array_column($this->json($I)['data'], 'id'));
    }

    public function productHighlightsExposeFlagsAndCompletedOrderSales(FunctionalTester $I): void
    {
        $product = Product::findOne($this->productId);
        $product->is_special = 1;
        $I->assertTrue($product->save(), json_encode($product->getErrors()));

        $order = new Order([
            'user_id' => (int) $this->customer->id,
            'order_number' => 'HL-' . $this->productId,
            'status' => Order::STATUS_COMPLETED,
            'total_amount' => '50.00',
        ]);
        $I->assertTrue($order->save(), json_encode($order->getErrors()));
        $item = new OrderItem([
            'order_id' => $order->id,
            'product_id' => $this->productId,
            'product_name' => $product->name,
            'quantity' => 2,
            'unit_price' => '25.00',
            'subtotal' => '50.00',
        ]);
        $I->assertTrue($item->save(), json_encode($item->getErrors()));

        $I->sendAjaxGetRequest('/index.php?r=api/product/highlights');
        $I->seeResponseCodeIs(200);
        $highlights = $this->json($I)['data'];
        $I->assertSame($this->productId, $highlights['special_products'][0]['id']);
        $I->assertSame([], $highlights['featured_products']);
        $I->assertSame($this->productId, $highlights['best_sellers'][0]['product_id']);
        $I->assertSame(2, $highlights['best_sellers'][0]['quantity']);
        $I->assertSame($product->getImageUrl(), $highlights['best_sellers'][0]['image_url']);
    }

    public function orderCreateListCancelUsesSameServiceAsCheckout(FunctionalTester $I): void
    {
        $I->haveHttpHeader('Authorization', 'Bearer ' . $this->login($I, $this->customer->username));
        $I->sendAjaxPostRequest('/index.php?r=api/order/create', [
            'items' => [['product_id' => $this->productId, 'quantity' => 2]],
        ]);
        $I->seeResponseCodeIs(201);
        $created = $this->json($I)['data'];
        $I->assertStringStartsWith('CB-', $created['order_number']);
        $I->assertSame('25.00', $created['items'][0]['unit_price']);
        $I->assertSame('50.00', $created['total_amount']);
        $I->assertSame('pending', $created['status']);
        $I->assertArrayNotHasKey('checkout_token', $created);

        $I->sendAjaxGetRequest('/index.php?r=api/order/index');
        $I->seeResponseCodeIs(200);
        $I->assertSame($created['id'], $this->json($I)['data'][0]['id']);

        $I->sendAjaxGetRequest('/index.php?r=api/order/view&id=' . $created['id']);
        $I->seeResponseCodeIs(200);
        $I->assertSame($created['order_number'], $this->json($I)['data']['order_number']);

        $I->sendAjaxPostRequest('/index.php?r=api/order/cancel&id=' . $created['id']);
        $I->seeResponseCodeIs(200);
        $I->assertSame('cancelled', $this->json($I)['data']['status']);

        // A retried checkout with the same token returns the first order instead of a duplicate.
        $token = bin2hex(random_bytes(16));
        $retry = ['items' => [['product_id' => $this->productId, 'quantity' => 1]], 'checkout_token' => $token];
        $I->sendAjaxPostRequest('/index.php?r=api/order/create', $retry);
        $first = $this->json($I)['data']['id'];
        $I->sendAjaxPostRequest('/index.php?r=api/order/create', $retry);
        $I->assertSame($first, $this->json($I)['data']['id']);
    }

    public function customersCannotReadOtherCustomersOrders(FunctionalTester $I): void
    {
        $order = (new OrderService())->create((int) $this->customer->id, [
            ['product_id' => $this->productId, 'quantity' => 1],
        ]);

        $I->haveHttpHeader('Authorization', 'Bearer ' . $this->login($I, 'api_other_'));
        $I->sendAjaxGetRequest('/index.php?r=api/order/view&id=' . $order->id);
        $I->seeResponseCodeIs(404);
        $I->assertSame('not_found', $this->json($I)['error']['code']);
    }

    public function permissionFailuresReturnForbidden(FunctionalTester $I): void
    {
        $suffix = substr(bin2hex(random_bytes(4)), 0, 8);
        $user = $this->createUser($I, 'api_norole_' . $suffix, 'norole' . $suffix, null);
        $I->haveHttpHeader('Authorization', 'Bearer ' . $this->login($I, $user->username));
        $I->sendAjaxPostRequest('/index.php?r=api/order/create', [
            'items' => [['product_id' => $this->productId, 'quantity' => 1]],
        ]);
        $I->seeResponseCodeIs(403);
        $I->assertSame('forbidden', $this->json($I)['error']['code']);
    }

    public function validationFailuresReturnJsonErrors(FunctionalTester $I): void
    {
        $I->haveHttpHeader('Authorization', 'Bearer ' . $this->login($I, $this->customer->username));
        $I->sendAjaxPostRequest('/index.php?r=api/order/create', ['items' => []]);
        $I->seeResponseCodeIs(422);
        $error = $this->json($I)['error'];
        $I->assertSame('validation_failed', $error['code']);
        $I->assertNotEmpty($error['errors']['items']);
    }

    public function logoutRevokesThePresentedToken(FunctionalTester $I): void
    {
        $token = $this->login($I, $this->customer->username);
        $I->haveHttpHeader('Authorization', 'Bearer ' . $token);
        $I->sendAjaxPostRequest('/index.php?r=api/auth/logout');
        $I->seeResponseCodeIs(200);

        $I->sendAjaxGetRequest('/index.php?r=api/auth/profile');
        $I->seeResponseCodeIs(401);
    }

    public function registerCreatesCustomerAndReturnsToken(FunctionalTester $I): void
    {
        $suffix = substr(bin2hex(random_bytes(4)), 0, 8);
        $username = 'api_reg_' . $suffix;
        $I->sendAjaxPostRequest('/index.php?r=api/auth/register', [
            'username' => $username,
            'email' => $suffix . '@register.test',
            'fullName' => 'Register ' . $suffix,
            'password' => $this->password,
            'passwordConfirm' => $this->password,
        ]);
        $I->seeResponseCodeIs(200);
        $token = (string) $this->json($I)['data']['token'];
        $I->assertNotEmpty($token);

        $user = User::findOne(['username' => $username]);
        $I->assertNotEmpty($user);
        $I->assertNotNull(Yii::$app->authManager->getAssignment('customer', (int) $user->id));
        $I->assertSame((int) $user->id, (int) $user->created_by);
        $I->assertSame((int) $user->id, (int) $user->updated_by);

        $I->haveHttpHeader('Authorization', 'Bearer ' . $token);
        $I->sendAjaxGetRequest('/index.php?r=api/auth/profile');
        $I->seeResponseCodeIs(200);
        $I->assertSame($username, $this->json($I)['data']['username']);
    }

    public function registerRejectsDuplicateAndInvalidInput(FunctionalTester $I): void
    {
        $suffix = substr(bin2hex(random_bytes(4)), 0, 8);
        $payload = [
            'username' => 'api_dup_' . $suffix,
            'email' => $suffix . '@dup.test',
            'fullName' => 'Duplicate ' . $suffix,
            'password' => $this->password,
            'passwordConfirm' => $this->password,
        ];
        $I->sendAjaxPostRequest('/index.php?r=api/auth/register', $payload);
        $I->seeResponseCodeIs(200);

        $payload['email'] = 'other' . $suffix . '@dup.test';
        $I->sendAjaxPostRequest('/index.php?r=api/auth/register', $payload);
        $I->seeResponseCodeIs(422);
        $I->assertSame('validation_failed', $this->json($I)['error']['code']);
        $I->assertNotEmpty($this->json($I)['error']['errors']['username']);

        $payload['username'] = 'api_bad_' . $suffix;
        $payload['password'] = 'short';
        $payload['passwordConfirm'] = 'short';
        $I->sendAjaxPostRequest('/index.php?r=api/auth/register', $payload);
        $I->seeResponseCodeIs(422);
        $I->assertNotEmpty($this->json($I)['error']['errors']['password']);
    }

    public function successfulApiLoginResetsFailedAttempts(FunctionalTester $I): void
    {
        $suffix = substr(bin2hex(random_bytes(4)), 0, 8);
        $user = $this->createUser($I, 'api_reset_' . $suffix, 'reset' . $suffix, 'customer');
        $almostLocked = (int) ApplicationSettings::current()->login_max_attempts - 1;
        // Two rounds of near-limit typos with a good login between must never lock the account.
        for ($round = 0; $round < 2; $round++) {
            for ($i = 0; $i < $almostLocked; $i++) {
                $I->sendAjaxPostRequest('/index.php?r=api/auth/login', ['username' => $user->username, 'password' => 'wrong']);
                $I->seeResponseCodeIs(401);
            }
            $I->sendAjaxPostRequest('/index.php?r=api/auth/login', ['username' => $user->username, 'password' => $this->password]);
            $I->seeResponseCodeIs(200);
        }
    }

    private function createUser(FunctionalTester $I, string $username, string $emailPart, ?string $role): User
    {
        $user = new User([
            'username' => $username,
            'email' => $emailPart . '@api.test',
            'full_name' => 'API test ' . $role,
            'status' => User::STATUS_ACTIVE,
        ]);
        $user->setPassword($this->password);
        $user->generateAuthKey();
        $I->assertTrue($user->save(), json_encode($user->getErrors()));
        if ($role !== null) {
            Yii::$app->authManager->assign(Yii::$app->authManager->getRole($role), $user->id);
        }

        return $user;
    }

    private function login(FunctionalTester $I, string $usernamePrefix): string
    {
        $user = User::find()
            ->where(['like', 'username', $usernamePrefix . '%', false])
            ->one();
        $I->assertNotEmpty($user);
        $I->sendAjaxPostRequest('/index.php?r=api/auth/login', [
            'username' => $user->username,
            'password' => $this->password,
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
