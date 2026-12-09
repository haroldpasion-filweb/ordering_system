<?php

declare(strict_types=1);

namespace app\tests\Functional;

use app\models\Category;
use app\models\Product;
use app\models\User;
use app\tests\Support\FunctionalTester;
use Yii;
use yii\rbac\DbManager;

final class FavoriteStaffAccessCest
{
    public function staffCannotOpenFavorites(FunctionalTester $I): void
    {
        Yii::$app->set('authManager', DbManager::class);
        $suffix = substr(bin2hex(random_bytes(4)), 0, 8);
        $staff = new User([
            'username' => 'favorite_staff_' . $suffix,
            'email' => $suffix . '@favorite-staff.test',
            'full_name' => 'Favorite staff',
            'status' => User::STATUS_ACTIVE,
        ]);
        $staff->setPassword('FavoriteStaff123!');
        $staff->generateAuthKey();
        $I->assertTrue($staff->save(), json_encode($staff->getErrors()));
        Yii::$app->authManager->assign(
            Yii::$app->authManager->getRole('staff'),
            $staff->id,
        );

        $I->amLoggedInAs($staff);
        $I->amOnRoute('favorite/index');
        $I->seeResponseCodeIs(403);
    }

    public function favoriteToggleReturnsToTheProductPage(FunctionalTester $I): void
    {
        Yii::$app->set('authManager', DbManager::class);
        $suffix = substr(bin2hex(random_bytes(4)), 0, 8);
        $customer = new User([
            'username' => 'favorite_back_' . $suffix,
            'email' => $suffix . '@favorite-back.test',
            'full_name' => 'Favorite customer',
            'status' => User::STATUS_ACTIVE,
        ]);
        $customer->setPassword('FavoriteBack123!');
        $customer->generateAuthKey();
        $I->assertTrue($customer->save(), json_encode($customer->getErrors()));
        Yii::$app->authManager->assign(Yii::$app->authManager->getRole('customer'), $customer->id);
        $category = new Category(['name' => 'Favorite ' . $suffix, 'status' => Category::STATUS_ACTIVE]);
        $I->assertTrue($category->save(), json_encode($category->getErrors()));
        $product = new Product([
            'name' => 'Favorite latte ' . $suffix,
            'category_id' => $category->id,
            'price' => '25.00',
            'status' => Product::STATUS_ACTIVE,
        ]);
        $I->assertTrue($product->save(), json_encode($product->getErrors()));

        // The browser sends the product page as a full-URL referrer; the user must land back on it.
        $I->amLoggedInAs($customer);
        $I->amOnRoute('product/view', ['id' => $product->id]);
        $I->submitForm('form[action*="favorite%2Fadd"]', []);
        $I->seeInCurrentUrl('r=product%2Fview');
        $I->seeInCurrentUrl('id=' . $product->id);
    }
}
