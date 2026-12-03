<?php

declare(strict_types=1);

use yii\db\Migration;

/**
 * Stores FCM registration tokens for the mobile app's push notifications.
 */
class m261204_000000_create_device_token_table extends Migration
{
    public function safeUp(): void
    {
        $this->createTable('{{%device_token}}', [
            'id' => $this->primaryKey(),
            'user_id' => $this->integer()->notNull(),
            'token' => $this->string(255)->notNull(),
            'platform' => $this->string(16)->notNull()->defaultValue('android'),
            'created_at' => $this->integer()->notNull(),
            'updated_at' => $this->integer()->notNull(),
        ]);
        $this->createIndex('uq-device_token-token', '{{%device_token}}', 'token', true);
        $this->createIndex('idx-device_token-user_id', '{{%device_token}}', 'user_id');
        $this->addForeignKey(
            'fk-device_token-user_id',
            '{{%device_token}}',
            'user_id',
            '{{%users}}',
            'id',
            'CASCADE',
            'CASCADE',
        );
    }

    public function safeDown(): void
    {
        $this->dropTable('{{%device_token}}');
    }
}
