<?php

declare(strict_types=1);

namespace app\models;

use yii\behaviors\BlameableBehavior;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * One customization question on a product, such as "Size" or "Add-ons".
 *
 * @property int $id
 * @property int $product_id
 * @property string $name
 * @property bool $is_multiple Customer may pick several choices (add-ons) instead of exactly one.
 * @property int $sort_order
 * @property int $created_at
 * @property int $updated_at
 *
 * @property-read Product $product
 * @property-read ProductOptionChoice[] $choices
 */
class ProductOptionGroup extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%product_option_group}}';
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
            [['product_id', 'name'], 'required'],
            [['name'], 'trim'],
            [['name'], 'string', 'max' => 60],
            [['product_id', 'sort_order'], 'integer'],
            [['is_multiple'], 'boolean'],
        ];
    }

    public function getProduct(): ActiveQuery
    {
        return $this->hasOne(Product::class, ['id' => 'product_id']);
    }

    public function getChoices(): ActiveQuery
    {
        return $this->hasMany(ProductOptionChoice::class, ['group_id' => 'id'])
            ->orderBy(['sort_order' => SORT_ASC, 'id' => SORT_ASC]);
    }
}
