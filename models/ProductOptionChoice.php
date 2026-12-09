<?php

declare(strict_types=1);

namespace app\models;

use yii\behaviors\BlameableBehavior;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * One answer inside an option group, such as "Large" or "Oat milk".
 *
 * Price and inventory changes are relative to the product's base price and recipe, per single
 * product. A negative inventory quantity means the choice uses less than the recipe (for example
 * "Small" uses 30 ml less milk).
 *
 * @property int $id
 * @property int $group_id
 * @property string $name
 * @property string $price_delta
 * @property bool $is_default
 * @property int $sort_order
 * @property int|null $inventory_id
 * @property int $inventory_quantity
 * @property int $created_at
 * @property int $updated_at
 *
 * @property-read ProductOptionGroup $group
 * @property-read Inventory|null $inventory
 */
class ProductOptionChoice extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%product_option_choice}}';
    }

    public function behaviors(): array
    {
        return [
            BlameableBehavior::class,
            TimestampBehavior::class,
        ];
    }

    public function rules(): array
    {
        return [
            [['group_id', 'name'], 'required'],
            [['name'], 'trim'],
            [['name'], 'string', 'max' => 60],
            [['group_id', 'sort_order'], 'integer'],
            [['price_delta'], 'number', 'min' => -99999999.99, 'max' => 99999999.99],
            [['price_delta'], 'default', 'value' => 0],
            [['is_default'], 'boolean'],
            [['inventory_id'], 'default', 'value' => null],
            [['inventory_id'], 'integer'],
            [
                ['inventory_id'],
                'exist',
                'skipOnEmpty' => true,
                'skipOnError' => true,
                'targetClass' => Inventory::class,
                'targetAttribute' => ['inventory_id' => 'id'],
            ],
            [
                ['inventory_quantity'],
                'default',
                'value' => 0,
                'when' => static fn(self $model): bool => $model->inventory_id === null || $model->inventory_id === '',
            ],
            [['inventory_quantity'], 'integer', 'min' => -1000000, 'max' => 1000000],
            [
                ['inventory_quantity'],
                'required',
                'when' => static fn(self $model): bool => $model->inventory_id !== null && $model->inventory_id !== '',
                'message' => 'Enter how much inventory this choice uses.',
            ],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'name' => 'Choice name',
            'price_delta' => 'Price change',
            'inventory_id' => 'Inventory item',
            'inventory_quantity' => 'Inventory used',
        ];
    }

    public function getGroup(): ActiveQuery
    {
        return $this->hasOne(ProductOptionGroup::class, ['id' => 'group_id']);
    }

    public function getInventory(): ActiveQuery
    {
        return $this->hasOne(Inventory::class, ['id' => 'inventory_id']);
    }
}
