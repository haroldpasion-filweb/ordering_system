<?php

declare(strict_types=1);

use yii\db\Migration;
use yii\db\Schema;

class m261207_000000_add_activity_log_ip_address extends Migration
{
    public function safeUp(): void
    {
        $table = $this->db->getTableSchema('{{%activity_log}}', true);
        if ($table === null) {
            throw new \RuntimeException('The activity_log table does not exist.');
        }
        if (!isset($table->columns['ip_address'])) {
            $this->addColumn('{{%activity_log}}', 'ip_address', $this->string(45)->null());
            return;
        }
        $column = $table->columns['ip_address'];
        if ($column->type !== Schema::TYPE_STRING || $column->size < 45 || !$column->allowNull) {
            throw new \RuntimeException('The existing ip_address column is incompatible.');
        }
    }

    public function safeDown(): bool
    {
        echo "IP addresses in activity logs cannot be removed without losing audit data.\n";
        return false;
    }
}
