<?php

declare(strict_types=1);

namespace app\services;

use app\models\Order;
use app\models\OrderItem;
use app\models\Product;
use Yii;
use yii\db\IntegrityException;
use yii\web\BadRequestHttpException;

class OrderService
{
    /**
     * Creates a new order with the given user ID and requested items.
     *
     * @param int $userId The ID of the user creating the order.
     * @param array $requestedItems The items requested for the order.
     * @param float|null $unitPriceOverride Optional price for every item, used by reward redemptions.
     * @return Order The created order.
     * @throws BadRequestHttpException If the order cannot be created.
     */
    public function create(
        int $userId,
        array $requestedItems,
        ?string $checkoutToken = null,
        ?float $unitPriceOverride = null,
    ): Order
    {
        if ($checkoutToken !== null) {
            $existing = Order::findOne(['checkout_token' => $checkoutToken]);
            if ($existing !== null) {
                if ((int) $existing->user_id !== $userId) {
                    throw new BadRequestHttpException('Checkout token is invalid.');
                }

                return $existing;
            }
        }

        $requestedItems = OrderItemSelection::selectedItems($requestedItems);
        $transaction = Yii::$app->db->beginTransaction();

        try {
            $products = $this->lockActiveProducts($requestedItems);
            $order = new Order([
                'user_id' => $userId,
                'order_number' => $this->newOrderNumber(),
                'checkout_token' => $checkoutToken,
                'status' => Order::STATUS_PENDING,
                'total_amount' => 0,
            ]);

            if (!$order->save()) {
                throw new BadRequestHttpException('Order could not be created.');
            }
            (new OrderStatusService())->recordCreation(
                $order,
                $userId,
            );

            $total = 0.0;

            foreach ($requestedItems as $requestedItem) {
                $productId = $requestedItem['product_id'];
                $quantity = $requestedItem['quantity'];

                if (!isset($products[$productId])) {
                    throw new BadRequestHttpException(
                        'One or more selected products are invalid.',
                    );
                }

                $product = $products[$productId];
                $options = ProductOptions::normalize($product, $requestedItem['options'] ?? []);
                $unitPrice = $unitPriceOverride ?? ProductOptions::unitPrice($product, $options);
                $total += $unitPrice * $quantity;

                $item = new OrderItem([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'quantity' => $quantity,
                    'options' => ProductOptions::snapshot($product, $options),
                    'unit_price' => number_format($unitPrice, 2, '.', ''),
                    'subtotal' => number_format($unitPrice * $quantity, 2, '.', ''),
                ]);

                if (!$item->save()) {
                    throw new BadRequestHttpException(
                        'Order item could not be saved.',
                    );
                }
            }

            $order->total_amount = number_format($total, 2, '.', '');

            if (!$order->save(false, ['total_amount', 'updated_at', 'updated_by'])) {
                throw new BadRequestHttpException(
                    'Order total could not be saved.',
                );
            }

            (new OrderStatusService())->notifyOrderManagers($order, $userId);
            $transaction->commit();

            return $order;
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }

            if ($checkoutToken !== null && $exception instanceof IntegrityException) {
                $existing = Order::findOne(['checkout_token' => $checkoutToken]);
                if ($existing !== null && (int) $existing->user_id === $userId) {
                    return $existing;
                }
            }

            throw $exception;
        }
    }

    public function update(Order $order, array $requestedItems): Order
    {
        if (!$order->isEditableByCustomer()) {
            throw new BadRequestHttpException(
                'Only pending orders can be edited.',
            );
        }

        $requestedItems = OrderItemSelection::selectedItems($requestedItems);
        $productIds = array_column($requestedItems, 'product_id');

        $products = Product::find()
            ->where([
                'id' => $productIds,
                'status' => Product::STATUS_ACTIVE,
            ])
            ->indexBy('id')
            ->all();

        $transaction = Yii::$app->db->beginTransaction();

        try {
            // Staff may confirm the order after the check above; re-check under a row lock.
            $lockedStatus = Yii::$app->db->createCommand(
                'SELECT [[status]] FROM {{%orders}} WHERE [[id]] = :id FOR UPDATE',
                [':id' => $order->id],
            )->queryScalar();
            if ($lockedStatus !== Order::STATUS_PENDING) {
                throw new BadRequestHttpException('This order was already confirmed and can no longer be edited.');
            }

            $previousOptions = [];
            foreach (OrderItem::find()->where(['order_id' => $order->id])->all() as $previous) {
                $previousOptions[(int) $previous->product_id] = ProductOptions::snapshotSelection($previous->options);
            }
            OrderItem::deleteAll(['order_id' => $order->id]);

            $total = 0.0;

            foreach ($requestedItems as $requestedItem) {
                $productId = $requestedItem['product_id'];
                $quantity = $requestedItem['quantity'];

                if (!isset($products[$productId])) {
                    throw new BadRequestHttpException(
                        'One or more selected products are invalid.',
                    );
                }

                $product = $products[$productId];
                // An edit that only changes quantities keeps the drink customization already on the order.
                $options = !empty($requestedItem['options'])
                    ? ProductOptions::normalize($product, $requestedItem['options'])
                    : ProductOptions::normalize($product, $previousOptions[$productId] ?? [], false);
                $unitPrice = ProductOptions::unitPrice($product, $options);
                $total += $unitPrice * $quantity;

                $item = new OrderItem([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'quantity' => $quantity,
                    'options' => ProductOptions::snapshot($product, $options),
                    'unit_price' => number_format($unitPrice, 2, '.', ''),
                    'subtotal' => number_format($unitPrice * $quantity, 2, '.', ''),
                ]);

                if (!$item->save()) {
                    throw new BadRequestHttpException(
                        'Order item could not be saved.',
                    );
                }

            }

            $order->total_amount = number_format($total, 2, '.', '');
            if (!$order->save(false, ['total_amount', 'updated_at', 'updated_by'])) {
                throw new BadRequestHttpException('Order total could not be saved.');
            }

            $transaction->commit();

            return $order;
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }

            throw $exception;
        }
    }

    private function newOrderNumber(): string
    {
        return sprintf(
            'CB-%s-%s',
            date('Ymd'),
            strtoupper(bin2hex(random_bytes(4))),
        );
    }

    /**
     * @param list<array{product_id: int, quantity: int}> $requestedItems
     * @return array<int, Product>
     */
    private function lockActiveProducts(array $requestedItems): array
    {
        $productIds = array_column($requestedItems, 'product_id');
        $query = Product::find()
            ->select('id')
            ->where([
                'id' => $productIds,
                'status' => Product::STATUS_ACTIVE,
            ]);
        $lockedIds = Yii::$app->db->createCommand(
            $query->createCommand()->getRawSql() . ' FOR UPDATE',
        )->queryColumn();

        return Product::find()
            ->where(['id' => $lockedIds])
            ->indexBy('id')
            ->all();
    }
}
