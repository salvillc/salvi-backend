<?php

use yii\db\Migration;

/**
 * Class m261204_100000_create_holiday_logos_table
 */
class m261204_100000_create_holiday_logos_table extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $tableOptions = null;
        if ($this->db->driverName === 'mysql') {
            $tableOptions = 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB';
        }

        $this->createTable('{{%holiday_logos}}', [
            'id' => $this->primaryKey(),
            'name' => $this->string(255)->notNull(),
            'img_path' => $this->string(255)->notNull(),
            'date_from' => $this->date()->notNull(),
            'date_to' => $this->date()->notNull(),
            'active' => $this->tinyInteger(1)->notNull()->defaultValue(1),
            'user_create' => $this->integer()->defaultValue(null),
            'user_update' => $this->integer()->defaultValue(null),
            'created_at' => $this->integer(11)->defaultValue(null),
            'updated_at' => $this->integer(11)->defaultValue(null),
        ], $tableOptions);

        $this->createIndex('idx_holiday_logos_dates', '{{%holiday_logos}}', ['date_from', 'date_to']);
        $this->createIndex('idx_holiday_logos_active', '{{%holiday_logos}}', 'active');
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropTable('{{%holiday_logos}}');
    }
}
