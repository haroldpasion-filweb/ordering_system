<?php

use yii\db\Migration;

class m261203_010000_add_activity_log_username_snapshot extends Migration
{
    public function safeUp(): void
    {
        $table = $this->db->getTableSchema('{{%activity_log}}', true);
        if ($table === null) {
            throw new \RuntimeException('The activity_log table does not exist.');
        }
        if (!isset($table->columns['username_snapshot'])) {
            $this->addColumn('{{%activity_log}}', 'username_snapshot', $this->string(59)->null());
            return;
        }
        $column = $table->columns['username_snapshot'];
        if ($column->type !== \yii\db\Schema::TYPE_STRING || $column->size < 59 || !$column->allowNull) {
            throw new \RuntimeException('The existing username_snapshot column is incompatible.');
        }
    }

    public function safeDown(): bool
    {
        echo "Username snapshots cannot be removed without losing audit data.\n";
        return false;
    }
}
