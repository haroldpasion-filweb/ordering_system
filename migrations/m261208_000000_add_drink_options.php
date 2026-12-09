<?php

use yii\db\Migration;

/**
 * Stores the customer's drink customization (size, temperature, sweetness, milk, extras)
 * as JSON on cart lines and on the order items created from them.
 */
class m261208_000000_add_drink_options extends Migration
{
    public function safeUp(): void
    {
        $this->addColumn('{{%cart_items}}', 'options', $this->text()->null()->after('quantity'));
        $this->addColumn('{{%order_items}}', 'options', $this->text()->null()->after('quantity'));
    }

    public function safeDown(): void
    {
        $this->dropColumn('{{%order_items}}', 'options');
        $this->dropColumn('{{%cart_items}}', 'options');
    }
}
