<?php

declare(strict_types=1);

namespace app\tests\Unit\Services;

use app\models\Category;
use app\models\Product;
use app\services\DrinkOptions;
use Codeception\Test\Unit;
use yii\web\BadRequestHttpException;

final class DrinkOptionsTest extends Unit
{
    private function product(string $category, string $price = '100.00'): Product
    {
        $product = new Product(['name' => 'Test', 'price' => $price]);
        $product->populateRelation('categoryRecord', new Category(['name' => $category]));

        return $product;
    }

    public function testFoodCategoriesAreNotCustomizable(): void
    {
        self::assertNull(DrinkOptions::catalog($this->product('Pastries')));
        self::assertSame([], DrinkOptions::normalize($this->product('Pastries'), ['size' => 'large']));
        self::assertNotNull(DrinkOptions::catalog($this->product('Coffee')));
    }

    public function testEmptySelectionKeepsTheListedPrice(): void
    {
        $product = $this->product('Coffee');

        self::assertSame([], DrinkOptions::normalize($product, []));
        self::assertSame('', DrinkOptions::label([]));
    }

    public function testSelectionIsFilledWithDefaultsAndPriced(): void
    {
        $product = $this->product('Coffee', '100.00');
        $selection = DrinkOptions::normalize($product, [
            'size' => 'large',
            'milk' => 'oat',
            'extras' => ['shot', 'shot', 'caramel'],
        ]);

        self::assertSame('large', $selection['size']);
        self::assertSame('hot', $selection['temperature']);
        self::assertSame('100', $selection['sweetness']);
        self::assertSame(['caramel', 'shot'], $selection['extras']);
        // +20 large, +20 oat, +25 shot, +10 caramel
        self::assertSame(175.0, DrinkOptions::unitPrice($product, $selection));
        self::assertSame('Large, Hot, 100% sweet, Oat milk, Caramel drizzle, Extra shot', DrinkOptions::label($selection));
    }

    public function testSmallSizeNeverGoesBelowZero(): void
    {
        $product = $this->product('Coffee', '5.00');
        $selection = DrinkOptions::normalize($product, ['size' => 'small']);

        self::assertSame(0.0, DrinkOptions::unitPrice($product, $selection));
    }

    public function testUnknownChoicesAreRejected(): void
    {
        $product = $this->product('Coffee');

        $this->expectException(BadRequestHttpException::class);
        DrinkOptions::normalize($product, ['size' => 'gigantic']);
    }

    public function testUnknownGroupsAreRejected(): void
    {
        $this->expectException(BadRequestHttpException::class);
        DrinkOptions::normalize($this->product('Coffee'), ['sauce' => 'bbq']);
    }

    public function testEncodeAndDecodeRoundTrip(): void
    {
        $selection = DrinkOptions::normalize($this->product('Coffee'), ['temperature' => 'iced']);

        self::assertSame($selection, DrinkOptions::decode(DrinkOptions::encode($selection)));
        self::assertNull(DrinkOptions::encode([]));
        self::assertSame([], DrinkOptions::decode('not json'));
    }
}
