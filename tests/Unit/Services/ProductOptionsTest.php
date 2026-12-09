<?php

declare(strict_types=1);

namespace app\tests\Unit\Services;

use app\exceptions\InsufficientInventoryException;
use app\models\Category;
use app\models\Inventory;
use app\models\Product;
use app\models\ProductIngredient;
use app\models\ProductOptionChoice;
use app\models\ProductOptionGroup;
use app\services\ProductIngredientService;
use app\services\ProductOptions;
use app\services\ProductOptionService;
use Codeception\Test\Unit;
use yii\web\BadRequestHttpException;

final class ProductOptionsTest extends Unit
{
    private function product(string $name, string $price = '100.00'): Product
    {
        $category = new Category(['name' => 'Cat ' . $name]);
        self::assertTrue($category->save(), json_encode($category->errors));
        $product = new Product(['name' => $name, 'category_id' => $category->id, 'price' => $price, 'status' => Product::STATUS_ACTIVE]);
        self::assertTrue($product->save(), json_encode($product->errors));

        return $product;
    }

    private function milk(int $stock = 1000): Inventory
    {
        $milk = new Inventory(['name' => 'Milk ' . uniqid(), 'unit' => 'ml', 'current_stock' => $stock, 'minimum_stock' => 0]);
        self::assertTrue($milk->save(), json_encode($milk->errors));

        return $milk;
    }

    /**
     * @param list<array<string, mixed>> $choices
     */
    private function group(Product $product, string $name, array $choices, bool $multiple = false): ProductOptionGroup
    {
        $group = new ProductOptionGroup(['product_id' => $product->id, 'name' => $name, 'is_multiple' => $multiple ? 1 : 0]);
        self::assertTrue($group->save(), json_encode($group->errors));
        foreach ($choices as $index => $values) {
            $choice = new ProductOptionChoice($values + ['group_id' => $group->id, 'sort_order' => $index]);
            self::assertTrue($choice->save(), json_encode($choice->errors));
        }

        return $group;
    }

    public function testProductWithoutOptionsIsNotCustomizable(): void
    {
        $product = $this->product('Croissant');

        self::assertNull(ProductOptions::catalog($product));
        self::assertSame([], ProductOptions::normalize($product, ['anything' => '1']));
        self::assertSame(100.0, ProductOptions::unitPrice($product, []));
    }

    public function testEachProductOffersOnlyItsOwnOptions(): void
    {
        $coffee = $this->product('Coffee');
        $coldBrew = $this->product('Brown sugar cold brew', '150.00');
        $this->group($coffee, 'Temperature', [['name' => 'Hot', 'is_default' => 1], ['name' => 'Iced']]);
        $this->group($coldBrew, 'Sweetness', [['name' => '50%'], ['name' => '100%', 'is_default' => 1]]);

        $coffeeGroups = ProductOptions::catalog($coffee);
        $brewGroups = ProductOptions::catalog($coldBrew);

        self::assertSame(['Temperature'], array_column($coffeeGroups, 'label'));
        self::assertSame(['Sweetness'], array_column($brewGroups, 'label'));
        self::assertSame(['Hot', 'Iced'], array_column($coffeeGroups[0]['choices'], 'label'));
    }

    public function testSelectionDefaultsPriceAndLabel(): void
    {
        $product = $this->product('Latte');
        $size = $this->group($product, 'Size', [
            ['name' => 'Small', 'price_delta' => -10],
            ['name' => 'Medium', 'is_default' => 1],
            ['name' => 'Large', 'price_delta' => 20],
        ]);
        $extras = $this->group($product, 'Add-ons', [
            ['name' => 'Extra shot', 'price_delta' => 25],
            ['name' => 'Caramel', 'price_delta' => 10],
        ], true);

        $default = ProductOptions::normalize($product, []);
        self::assertSame(100.0, ProductOptions::unitPrice($product, $default));
        self::assertSame('Medium', ProductOptions::label($product, $default));

        $large = (string) $size->choices[2]->id;
        $shot = (string) $extras->choices[0]->id;
        $selection = ProductOptions::normalize($product, [(string) $size->id => $large, (string) $extras->id => [$shot]]);
        self::assertSame(145.0, ProductOptions::unitPrice($product, $selection));
        self::assertSame('Large, Extra shot', ProductOptions::label($product, $selection));
    }

    public function testUnknownGroupOrChoiceIsRejected(): void
    {
        $product = $this->product('Mocha');
        $group = $this->group($product, 'Size', [['name' => 'Small'], ['name' => 'Large']]);

        try {
            ProductOptions::normalize($product, ['999999' => '1']);
            self::fail('Unknown group accepted.');
        } catch (BadRequestHttpException) {
            self::assertTrue(true);
        }

        $this->expectException(BadRequestHttpException::class);
        ProductOptions::normalize($product, [(string) $group->id => '999999']);
    }

    public function testStoredChoiceRemovedFromMenuFallsBackToDefault(): void
    {
        $product = $this->product('Americano');
        $group = $this->group($product, 'Size', [['name' => 'Small', 'is_default' => 1], ['name' => 'Large']]);

        $selection = ProductOptions::normalize($product, [(string) $group->id => '999999'], false);

        self::assertSame([(string) $group->id => (string) $group->choices[0]->id], $selection);
    }

    public function testOrderSnapshotSurvivesMenuEdits(): void
    {
        $product = $this->product('Flat white');
        $group = $this->group($product, 'Size', [['name' => 'Small', 'is_default' => 1], ['name' => 'Large', 'price_delta' => 20]]);
        $selection = ProductOptions::normalize($product, [(string) $group->id => (string) $group->choices[1]->id]);

        $json = ProductOptions::snapshot($product, $selection);
        $group->choices[1]->delete();

        self::assertSame('Large', ProductOptions::snapshotLabel($json));
        self::assertSame($selection, ProductOptions::snapshotSelection($json));
    }

    public function testChoicesUseInventoryOnTopOfTheRecipe(): void
    {
        $product = $this->product('Iced latte');
        $milk = $this->milk(500);
        $oat = $this->milk(100);
        (new ProductIngredient(['product_id' => $product->id, 'inventory_id' => $milk->id, 'quantity_required' => 200]))->save();
        $milkGroup = $this->group($product, 'Milk', [
            ['name' => 'Whole', 'is_default' => 1],
            ['name' => 'Oat', 'price_delta' => 20, 'inventory_id' => $oat->id, 'inventory_quantity' => 150],
        ]);
        $sizeGroup = $this->group($product, 'Size', [
            ['name' => 'Small', 'inventory_id' => $milk->id, 'inventory_quantity' => -50],
            ['name' => 'Large', 'is_default' => 1, 'inventory_id' => $milk->id, 'inventory_quantity' => 100],
        ]);

        $large = ProductOptions::normalize($product, []);
        // Large uses 200 + 100 = 300 milk per drink, so two drinks need 600 of the 500 in stock.
        try {
            ProductIngredientService::validateQuantities([(int) $product->id => 2], [(int) $product->id => $large]);
            self::fail('Large drinks should exceed the milk in stock.');
        } catch (InsufficientInventoryException $exception) {
            self::assertStringContainsString('needs 600, available 500', $exception->getMessage());
        }

        $small = ProductOptions::normalize($product, [(string) $sizeGroup->id => (string) $sizeGroup->choices[0]->id]);
        // Small uses 150 each, so two fit.
        ProductIngredientService::validateQuantities([(int) $product->id => 2], [(int) $product->id => $small]);

        $oatSelection = ProductOptions::normalize($product, [
            (string) $sizeGroup->id => (string) $sizeGroup->choices[0]->id,
            (string) $milkGroup->id => (string) $milkGroup->choices[1]->id,
        ]);
        // Oat milk takes 150 from its own stock of 100, which two drinks (300) cannot cover.
        $this->expectException(InsufficientInventoryException::class);
        ProductIngredientService::validateQuantities([(int) $product->id => 2], [(int) $product->id => $oatSelection]);
    }

    public function testEditorKeepsIdsAndRemovesMissingRows(): void
    {
        $product = $this->product('Cold brew');
        $milk = $this->milk();

        $posted = [[
            'id' => '',
            'name' => 'Sweetness',
            'choices' => [
                ['id' => '', 'name' => '50%', 'price_delta' => '', 'is_default' => '1', 'stock_item' => '', 'stock_quantity' => ''],
                ['id' => '', 'name' => '100%', 'price_delta' => '5', 'is_default' => '1', 'stock_item' => (string) $milk->id, 'stock_quantity' => '10'],
            ],
        ]];
        self::assertTrue(ProductOptionService::sync($product, $posted));

        $group = $product->getOptionGroups()->with('choices')->one();
        self::assertSame(2, count($group->choices));
        self::assertSame('1', (string) $group->choices[0]->is_default);
        self::assertSame('0', (string) $group->choices[1]->is_default, 'Only one default in a single-choice group.');
        self::assertSame($milk->id, $group->choices[1]->inventory_id);

        $keep = $group->choices[0];
        $posted = [[
            'id' => (string) $group->id,
            'name' => 'Sweetness',
            'choices' => [['id' => (string) $keep->id, 'name' => '50% sweet', 'price_delta' => '0']],
        ]];
        self::assertTrue(ProductOptionService::sync($product, $posted));
        $group = $product->getOptionGroups()->with('choices')->one();
        self::assertSame(1, count($group->choices));
        self::assertSame($keep->id, $group->choices[0]->id);
        self::assertSame('50% sweet', $group->choices[0]->name);

        self::assertTrue(ProductOptionService::sync($product, []));
        self::assertSame(0, (int) $product->getOptionGroups()->count());
    }

    public function testEditorRejectsGroupWithoutChoicesAndMissingInventoryAmount(): void
    {
        $product = $this->product('Tea');
        $milk = $this->milk();

        self::assertFalse(ProductOptionService::sync($product, [['name' => 'Size', 'choices' => []]]));
        self::assertTrue($product->hasErrors('optionGroups'));

        $product->clearErrors();
        $posted = [['name' => 'Size', 'choices' => [['name' => 'Large', 'stock_item' => (string) $milk->id, 'stock_quantity' => '']]]];
        self::assertFalse(ProductOptionService::sync($product, $posted));
        self::assertTrue($product->hasErrors('optionGroups'));
    }
}
