<?php

use yii\db\Migration;

// phpcs:ignore Squiz.Classes.ValidClassName.NotPascalCase
class m261201_000000_add_user_profile_image_columns extends Migration
{
    public function safeUp(): void
    {
        $this->addColumn('{{%users}}', 'image_data', 'MEDIUMBLOB NULL');
        $this->addColumn('{{%users}}', 'image_mime', $this->string(100)->null());
        $this->addColumn('{{%users}}', 'image_name', $this->string(255)->null());
    }

    public function safeDown(): void
    {
        $this->dropColumn('{{%users}}', 'image_name');
        $this->dropColumn('{{%users}}', 'image_mime');
        $this->dropColumn('{{%users}}', 'image_data');
    }
}
