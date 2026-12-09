<?php

declare(strict_types=1);

namespace app\services;

use app\exceptions\InsufficientInventoryException;
use app\models\Inventory;
use app\models\InventoryTransaction;
use app\models\Order;
use app\models\Product;
use app\models\ProductIngredient;
use Yii;

final class ProductIngredientService
{
    /**
     * Replaces a product's recipe with the submitted rows.
     *
     * @param array<array{inventory_id?: mixed, quantity_required?: mixed}> $rows
     */
    public static function sync(Product $product, array $rows): bool
    {
        $transaction = Yii::$app->db->beginTransaction();
        try {
            ProductIngredient::deleteAll(['product_id' => $product->id]);

            $models = [];
            $seen = [];
            foreach ($rows as $index => $row) {
                $inventoryId = trim((string) ($row['inventory_id'] ?? ''));
                $quantity = trim((string) ($row['quantity_required'] ?? ''));
                if ($inventoryId === '' && $quantity === '') {
                    continue;
                }

                $model = new ProductIngredient([
                    'product_id' => (int) $product->id,
                    'inventory_id' => $inventoryId,
                    'quantity_required' => $quantity,
                ]);
                if (!$model->validate()) {
                    $product->addError('ingredients', 'Ingredient ' . ($index + 1) . ': ' . implode(' ', $model->getFirstErrors()));
                    $transaction->rollBack();

                    return false;
                }
                $inventoryKey = (int) $model->inventory_id;
                if (isset($seen[$inventoryKey])) {
                    $product->addError('ingredients', 'Ingredient ' . ($index + 1) . ': this inventory item is already part of the recipe.');
                    $transaction->rollBack();

                    return false;
                }

                $seen[$inventoryKey] = true;
                $models[] = $model;
            }

            foreach ($models as $model) {
                if (!$model->save(false)) {
                    $product->addError('ingredients', 'Ingredients could not be saved.');
                    $transaction->rollBack();

                    return false;
                }
            }

            $transaction->commit();

            return true;
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * Blocks completion when stock cannot cover every ingredient.
     */
    public static function validate(Order $order): void
    {
        self::assertStock(self::requirements($order));
    }

    /**
     * Checks stock for a proposed basket before it is written to the cart.
     *
     * @param array<int, int> $quantities product ID => quantity
     * @param array<int, array<string, string|list<string>>> $selections product ID => chosen options
     */
    public static function validateQuantities(array $quantities, array $selections = []): void
    {
        $effects = [];
        foreach ($selections as $productId => $selection) {
            $effects[(int) $productId] = ProductOptions::effects($selection);
        }
        self::assertStock(self::requirementsForQuantities($quantities, $effects));
    }

    /**
     * Applies one DEDUCT movement per inventory item; call inside the order transaction.
     */
    public static function deduct(Order $order): void
    {
        $needs = self::requirements($order);
        if ($needs === []) {
            return;
        }

        $inventory = self::lockedInventory(array_keys($needs));
        $reference = sprintf('Order %s (ID %d)', $order->order_number, $order->id);
        foreach ($needs as $inventoryId => $need) {
            $item = $inventory[$inventoryId] ?? null;
            if ($item === null) {
                throw new \RuntimeException('An ingredient is no longer available.');
            }

            InventoryService::recordMovement(
                $item,
                -$need['needed'],
                InventoryTransaction::TYPE_DEDUCT,
                $reference,
                (int) $order->id,
            );
        }
    }

    /**
     * @param array<int, array{name: string, needed: int}> $needs
     */
    private static function assertStock(array $needs): void
    {
        if ($needs === []) {
            return;
        }

        $inventory = self::lockedInventory(array_keys($needs));
        $shortages = [];
        foreach ($needs as $inventoryId => $need) {
            $available = isset($inventory[$inventoryId])
                ? (int) $inventory[$inventoryId]->current_stock
                : 0;
            if ($available < $need['needed']) {
                $shortages[] = [
                    'name' => $need['name'],
                    'needed' => $need['needed'],
                    'available' => $available,
                ];
            }
        }

        if ($shortages !== []) {
            throw new InsufficientInventoryException($shortages);
        }
    }

    /**
     * @return array<int, array{name: string, needed: int}>
     */
    private static function requirements(Order $order): array
    {
        $quantities = [];
        $extraNeeds = [];
        $items = $order->getItems()->select(['product_id', 'quantity', 'options'])->asArray()->all();
        foreach ($items as $item) {
            $productId = (int) $item['product_id'];
            $quantity = (int) $item['quantity'];
            $quantities[$productId] = ($quantities[$productId] ?? 0) + $quantity;
            // Chosen options use inventory too (a Large uses more milk, an extra shot uses coffee).
            // Effects come from the snapshot taken when the order was placed.
            foreach (ProductOptions::snapshotEffects($item['options'] ?? null) as $effect) {
                $extraNeeds[] = ['inventory_id' => $effect['inventory_id'], 'needed' => $effect['quantity'] * $quantity];
            }
        }

        return self::requirementsForQuantities($quantities, [], $extraNeeds);
    }

    /**
     * @param array<int, int> $quantities product ID => quantity
     * @param array<int, list<array{inventory_id: int, quantity: int}>> $effects product ID => inventory use per product from its options
     * @param list<array{inventory_id: int, needed: int}> $extraNeeds ready-made option needs (already multiplied by quantity)
     * @return array<int, array{name: string, needed: int}>
     */
    private static function requirementsForQuantities(array $quantities, array $effects = [], array $extraNeeds = []): array
    {
        foreach ($effects as $productId => $productEffects) {
            foreach ($productEffects as $effect) {
                $extraNeeds[] = [
                    'inventory_id' => $effect['inventory_id'],
                    'needed' => $effect['quantity'] * ($quantities[(int) $productId] ?? 0),
                ];
            }
        }
        $needs = [];
        $ingredients = ProductIngredient::find()
            ->where(['product_id' => array_keys($quantities)])
            ->with('inventory')
            ->all();

        foreach ($ingredients as $ingredient) {
            $quantity = $quantities[(int) $ingredient->product_id] ?? 0;
            if ($quantity <= 0) {
                continue;
            }

            $inventoryId = (int) $ingredient->inventory_id;
            if (!isset($needs[$inventoryId])) {
                $needs[$inventoryId] = [
                    'name' => $ingredient->inventory?->name ?? 'Inventory item #' . $inventoryId,
                    'needed' => 0,
                ];
            }
            $needs[$inventoryId]['needed'] += (int) $ingredient->quantity_required * $quantity;
        }

        $unnamed = [];
        foreach ($extraNeeds as $extra) {
            $inventoryId = (int) $extra['inventory_id'];
            if (!isset($needs[$inventoryId])) {
                $needs[$inventoryId] = ['name' => 'Inventory item #' . $inventoryId, 'needed' => 0];
                $unnamed[] = $inventoryId;
            }
            $needs[$inventoryId]['needed'] += (int) $extra['needed'];
        }
        if ($unnamed !== []) {
            foreach (Inventory::find()->where(['id' => $unnamed])->all() as $item) {
                $needs[(int) $item->id]['name'] = $item->name;
            }
        }

        // A smaller size can use less than the recipe, but never less than nothing.
        return array_filter($needs, static fn(array $need): bool => $need['needed'] > 0);
    }

    /**
     * @param list<int> $ids
     * @return array<int, Inventory>
     */
    private static function lockedInventory(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $names = [];
        $params = [];
        foreach (array_values($ids) as $index => $id) {
            $name = ':inventory' . $index;
            $names[] = $name;
            $params[$name] = $id;
        }
        Yii::$app->db->createCommand(
            'SELECT [[id]] FROM {{%inventory}} WHERE [[id]] IN (' . implode(', ', $names) . ') FOR UPDATE',
            $params,
        )->queryColumn();

        /** @var array<int, Inventory> $inventory */
        $inventory = Inventory::find()->where(['id' => $ids])->indexBy('id')->all();

        return $inventory;
    }
}
