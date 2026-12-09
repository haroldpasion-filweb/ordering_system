<?php

declare(strict_types=1);

use yii\db\Migration;

/**
 * Web sessions move to the database (yii\web\DbSession), so logins survive restarts and
 * redeploys on hosts whose disk is wiped (Render free). Same columns as Yii's own session migration.
 */
class m261210_000000_create_session_table extends Migration
{
    public function safeUp(): void
    {
        $this->createTable('{{%session}}', [
            'id' => $this->string(128)->notNull(),
            'expire' => $this->integer(),
            'data' => $this->binary(),
            'PRIMARY KEY ([[id]])',
        ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $this->createIndex('idx-session-expire', '{{%session}}', 'expire');
    }

    public function safeDown(): void
    {
        $this->dropTable('{{%session}}');
    }
}
