<?php

declare(strict_types=1);

namespace app\models;

use yii\behaviors\BlameableBehavior;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord;
use yii\db\ActiveQuery;

/**
 * Class OrderItem
 * @package app\models
 *
 * @property int $order_id
 * @property int $product_id
 * @property string $product_name
 * @property int $quantity
 * @property string|null $options JSON drink customization chosen by the customer
 * @property float $unit_price
 * @property float $subtotal
 * @property User|null $createdBy
 * @property User|null $updatedBy
 */
class OrderItem extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%order_items}}';
    }

    public function behaviors(): array
    {
        return [
            [
                'class' => TimestampBehavior::class,
                'updatedAtAttribute' => false,
            ],
            BlameableBehavior::class,
        ];
    }

    public function rules(): array
    {
        return [
            [['order_id', 'product_id', 'product_name', 'quantity', 'unit_price', 'subtotal'], 'required'],
            [['order_id', 'product_id', 'quantity'], 'integer'],
            [['quantity'], 'integer', 'min' => 1],
            [['quantity'], 'integer', 'max' => 99],
            [['product_name'], 'string', 'max' => 150],
            [['options'], 'string'],
            [['unit_price', 'subtotal'], 'number', 'min' => 0],
        ];
    }

    public function getOrder(): ActiveQuery
    {
        return $this->hasOne(Order::class, ['id' => 'order_id']);
    }

    public function getProduct(): ActiveQuery
    {
        return $this->hasOne(Product::class, ['id' => 'product_id']);
    }

    public function getCreatedBy(): ActiveQuery
    {
        return $this->hasOne(User::class, ['id' => 'created_by']);
    }

    public function getUpdatedBy(): ActiveQuery
    {
        return $this->hasOne(User::class, ['id' => 'updated_by']);
    }

    /**
     * Customization as short text for tickets and receipts; empty when none was chosen.
     */
    public function getOptionsLabel(): string
    {
        return \app\services\DrinkOptions::label(\app\services\DrinkOptions::decode($this->options));
    }
}
