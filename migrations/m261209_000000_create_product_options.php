<?php

declare(strict_types=1);

use yii\db\Migration;

/**
 * Per-product customization: each product owns its option groups (Size, Temperature, ...) and
 * their choices. A choice can change the price and use inventory (for example "Large" uses
 * 60 more ml of milk). Replaces the fixed, category-based drink catalog.
 */
class m261209_000000_create_product_options extends Migration
{
    public function safeUp(): void
    {
        $this->createTable('{{%product_option_group}}', [
            'id' => $this->primaryKey(),
            'product_id' => $this->integer()->notNull(),
            'name' => $this->string(60)->notNull(),
            'is_multiple' => $this->boolean()->notNull()->defaultValue(false),
            'sort_order' => $this->integer()->notNull()->defaultValue(0),
            'created_at' => $this->integer()->notNull(),
            'updated_at' => $this->integer()->notNull(),
            'created_by' => $this->integer()->null(),
            'updated_by' => $this->integer()->null(),
        ]);
        $this->createIndex('{{%idx-product_option_group-product_id}}', '{{%product_option_group}}', 'product_id');
        $this->addForeignKey(
            '{{%fk-product_option_group-product_id}}',
            '{{%product_option_group}}',
            'product_id',
            '{{%products}}',
            'id',
            'CASCADE',
        );

        $this->createTable('{{%product_option_choice}}', [
            'id' => $this->primaryKey(),
            'group_id' => $this->integer()->notNull(),
            'name' => $this->string(60)->notNull(),
            'price_delta' => $this->decimal(10, 2)->notNull()->defaultValue(0),
            'is_default' => $this->boolean()->notNull()->defaultValue(false),
            'sort_order' => $this->integer()->notNull()->defaultValue(0),
            'inventory_id' => $this->integer()->null(),
            'inventory_quantity' => $this->integer()->notNull()->defaultValue(0),
            'created_at' => $this->integer()->notNull(),
            'updated_at' => $this->integer()->notNull(),
            'created_by' => $this->integer()->null(),
            'updated_by' => $this->integer()->null(),
        ]);
        $this->createIndex('{{%idx-product_option_choice-group_id}}', '{{%product_option_choice}}', 'group_id');
        $this->createIndex('{{%idx-product_option_choice-inventory_id}}', '{{%product_option_choice}}', 'inventory_id');
        $this->addForeignKey(
            '{{%fk-product_option_choice-group_id}}',
            '{{%product_option_choice}}',
            'group_id',
            '{{%product_option_group}}',
            'id',
            'CASCADE',
        );
        $this->addForeignKey(
            '{{%fk-product_option_choice-inventory_id}}',
            '{{%product_option_choice}}',
            'inventory_id',
            '{{%inventory}}',
            'id',
            'SET NULL',
        );
    }

    public function safeDown(): void
    {
        $this->dropForeignKey('{{%fk-product_option_choice-inventory_id}}', '{{%product_option_choice}}');
        $this->dropForeignKey('{{%fk-product_option_choice-group_id}}', '{{%product_option_choice}}');
        $this->dropTable('{{%product_option_choice}}');
        $this->dropForeignKey('{{%fk-product_option_group-product_id}}', '{{%product_option_group}}');
        $this->dropTable('{{%product_option_group}}');
    }
}
