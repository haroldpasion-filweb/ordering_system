<?php

declare(strict_types=1);

namespace app\models;

use yii\behaviors\BlameableBehavior;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * Reward catalog item customers can redeem with loyalty points.
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property int $point_cost
 * @property int|null $product_id
 * @property int $status
 * @property int|null $expires_at
 * @property int $created_at
 * @property int $updated_at
 */
class Reward extends ActiveRecord
{
    public const STATUS_ACTIVE = 10;
    public const STATUS_INACTIVE = 0;

    public static function tableName(): string
    {
        return '{{%reward}}';
    }

    public static function availableQuery(): ActiveQuery
    {
        return static::find()
            ->innerJoin(['p' => '{{%products}}'], 'p.id = reward.product_id')
            ->where(['reward.status' => self::STATUS_ACTIVE, 'p.status' => Product::STATUS_ACTIVE])
            ->andWhere(['or', ['reward.expires_at' => null], ['>', 'reward.expires_at', time()]]);
    }

    public function behaviors(): array
    {
        return [BlameableBehavior::class, TimestampBehavior::class];
    }

    public function rules(): array
    {
        return [
            [['name', 'point_cost', 'product_id'], 'required'],
            [['point_cost', 'status', 'product_id'], 'integer'],
            [['point_cost'], 'integer', 'min' => 1],
            [['product_id'], 'exist', 'skipOnError' => true, 'targetClass' => Product::class, 'targetAttribute' => ['product_id' => 'id']],
            [['status'], 'default', 'value' => self::STATUS_ACTIVE],
            [['status'], 'in', 'range' => [self::STATUS_INACTIVE, self::STATUS_ACTIVE]],
            [['name'], 'string', 'max' => 100],
            [['name'], 'unique'],
            [['description'], 'string'],
            [['description'], 'default', 'value' => null],
            [['expires_at'], 'filter', 'filter' => static function (mixed $value): int|string|null {
                if ($value === null || $value === '') {
                    return null;
                }
                if (is_numeric($value)) {
                    return (int) $value;
                }
                try {
                    return (new \DateTimeImmutable((string) $value, new \DateTimeZone(\Yii::$app->formatter->timeZone)))->getTimestamp();
                } catch (\Exception) {
                    return 'invalid';
                }
            }],
            [['expires_at'], 'integer', 'message' => 'Available until must be a valid date and time.'],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'id' => 'ID',
            'name' => 'Reward',
            'description' => 'Description',
            'point_cost' => 'Points required',
            'product_id' => 'Menu product',
            'status' => 'Status',
            'expires_at' => 'Available until',
            'created_at' => 'Created at',
            'updated_at' => 'Updated at',
        ];
    }

    public function getProduct(): \yii\db\ActiveQuery
    {
        return $this->hasOne(Product::class, ['id' => 'product_id']);
    }

    public function isActive(): bool
    {
        return (int) $this->status === self::STATUS_ACTIVE;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && (int) $this->expires_at <= time();
    }

    public function isRedeemable(): bool
    {
        return $this->isActive()
            && !$this->isExpired()
            && $this->product !== null
            && (int) $this->product->status === Product::STATUS_ACTIVE;
    }

    public function getStatusLabel(): string
    {
        return $this->isActive() ? 'Active' : 'Disabled';
    }
}
