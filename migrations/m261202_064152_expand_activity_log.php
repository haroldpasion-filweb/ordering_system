<?php

use yii\db\Migration;

class m261202_064152_expand_activity_log extends Migration
{
    public function safeUp(): void
    {
        $this->alterColumn('{{%activity_log}}', 'event', $this->string(32)->notNull());
        $this->alterColumn('{{%activity_log}}', 'route', $this->string(255)->null());
        $this->addColumn('{{%activity_log}}', 'source', $this->string(10)->notNull()->defaultValue('web'));
        $this->addColumn('{{%activity_log}}', 'method', $this->string(10)->null());
        $this->addColumn('{{%activity_log}}', 'status_code', $this->smallInteger()->null());
        $this->addColumn('{{%activity_log}}', 'summary', $this->string(255)->null());
        $this->createIndex('idx-activity_log-created-at-id', '{{%activity_log}}', ['created_at', 'id']);
        $this->createIndex('idx-activity_log-source-id', '{{%activity_log}}', ['source', 'id']);
    }

    public function safeDown(): bool
    {
        echo "Expanded activity log columns cannot be safely removed without losing audit data.\n";
        return false;
    }
}
