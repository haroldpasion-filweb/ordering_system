<?php

declare(strict_types=1);

namespace app\tests\Unit\Models;

use app\models\Product;
use Codeception\Test\Unit;

final class ProductTest extends Unit
{
    public function testSpecialProductClearsFeaturedFlagBeforeSave(): void
    {
        $product = new Product([
            'name' => 'Highlight flags',
            'category_id' => 1,
            'price' => '100.00',
            'status' => Product::STATUS_ACTIVE,
            'is_featured' => true,
            'is_special' => true,
        ]);

        verify($product->beforeSave(true))->true();
        verify($product->is_featured)->false();
        verify($product->is_special)->true();
    }

    public function testFeaturedOnlyProductKeepsFeaturedFlagBeforeSave(): void
    {
        $product = new Product([
            'name' => 'Featured only',
            'category_id' => 1,
            'price' => '100.00',
            'status' => Product::STATUS_ACTIVE,
            'is_featured' => true,
            'is_special' => false,
        ]);

        verify($product->beforeSave(true))->true();
        verify($product->is_featured)->true();
    }
}
