<?php

declare(strict_types=1);

use yii\db\Migration;

/**
 * Adds an optional end time to limited-time rewards.
 */
class m261204_010000_add_reward_expires_at extends Migration
{
    public function safeUp(): void
    {
        $table = $this->db->getTableSchema('{{%reward}}', true);
        if ($table !== null && !isset($table->columns['expires_at'])) {
            $this->addColumn('{{%reward}}', 'expires_at', $this->integer()->null());
        }
    }

    public function safeDown(): void
    {
        $this->dropColumn('{{%reward}}', 'expires_at');
    }
}
