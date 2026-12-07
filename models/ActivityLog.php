<?php

declare(strict_types=1);

namespace app\models;

use yii\behaviors\BlameableBehavior;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string|null $ip_address
 * @property string|null $username_snapshot
 * @property string $event
 * @property string|null $route
 * @property int $created_at
 * @property string $source
 * @property string|null $method
 * @property int|null $status_code
 * @property string|null $summary
 * @property-read User|null $user
 */
class ActivityLog extends ActiveRecord
{
    public const VISIT = 'visit';
    public const LOGIN = 'login';
    public const LOGOUT = 'logout';
    public const REGISTER = 'register';
    public const PROFILE_VIEWED = 'profile_view';
    public const PROFILE_UPDATED = 'profile_update';
    public const PASSWORD_CHANGED = 'password_change';
    public const ACCOUNT_DEACTIVATED = 'account_deactivate';
    public const ACTION_CREATE = 'action_create';
    public const ACTION_UPDATE = 'action_update';
    public const ACTION_DELETE = 'action_delete';
    public const ACTION_FAILED = 'action_failed';
    public const REWARD_CREATED = 'reward_created';
    public const REWARD_UPDATED = 'reward_updated';
    public const REWARD_DISABLED = 'reward_disabled';
    public const POINTS_ADJUSTED = 'points_adjusted';
    public const REWARD_REDEEMED = 'reward_redeemed';

    public static function eventLabels(): array
    {
        return [
            self::VISIT => 'Page visit',
            self::LOGIN => 'Login',
            self::LOGOUT => 'Logout',
            self::REGISTER => 'Register',
            self::PROFILE_VIEWED => 'Profile viewed',
            self::PROFILE_UPDATED => 'Profile updated',
            self::PASSWORD_CHANGED => 'Password changed',
            self::ACCOUNT_DEACTIVATED => 'Account deactivated',
            self::ACTION_CREATE => 'Created',
            self::ACTION_UPDATE => 'Updated',
            self::ACTION_DELETE => 'Deleted',
            self::ACTION_FAILED => 'Action failed',
            self::REWARD_CREATED => 'Reward created',
            self::REWARD_UPDATED => 'Reward updated',
            self::REWARD_DISABLED => 'Reward disabled',
            self::POINTS_ADJUSTED => 'Points adjusted',
            self::REWARD_REDEEMED => 'Reward redeemed',
        ];
    }

    public static function tableName(): string
    {
        return '{{%activity_log}}';
    }

    public function behaviors(): array
    {
        return [BlameableBehavior::class];
    }

    public function getUser(): ActiveQuery
    {
        return $this->hasOne(User::class, ['id' => 'user_id']);
    }

    public function actorLabel(): string
    {
        if ($this->username_snapshot !== null && $this->username_snapshot !== '') {
            return $this->username_snapshot;
        }
        $user = $this->__get('user');
        return $user instanceof User ? $user->username : 'Unknown';
    }

    public function eventLabel(): string
    {
        return self::eventLabels()[$this->event] ?? ucfirst(str_replace('_', ' ', (string) $this->event));
    }
}
