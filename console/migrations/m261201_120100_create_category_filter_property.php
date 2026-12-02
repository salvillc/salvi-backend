<?php

use yii\db\Migration;

/**
 * Class m261201_120100_create_category_filter_property
 */
class m261201_120100_create_category_filter_property extends Migration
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

        $this->createTable('category_filter_property', [
            'id' => $this->bigPrimaryKey(),
            'category_id' => $this->integer()->notNull(),
            'property_id' => $this->bigInteger()->notNull(),
            'sort' => $this->integer()->notNull()->defaultValue(0),
        ], $tableOptions);

        $this->createIndex(
            'idx-category_filter_property-unique',
            'category_filter_property',
            ['category_id', 'property_id'],
            true
        );

        $this->createIndex(
            'idx-category_filter_property-category_sort',
            'category_filter_property',
            ['category_id', 'sort']
        );

        $this->addForeignKey(
            'fk-category_filter_property-category_id',
            'category_filter_property',
            'category_id',
            'category',
            'id',
            'CASCADE',
            'CASCADE'
        );

        $this->addForeignKey(
            'fk-category_filter_property-property_id',
            'category_filter_property',
            'property_id',
            'product_filter_property',
            'id',
            'CASCADE',
            'CASCADE'
        );
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropForeignKey('fk-category_filter_property-property_id', 'category_filter_property');
        $this->dropForeignKey('fk-category_filter_property-category_id', 'category_filter_property');
        $this->dropIndex('idx-category_filter_property-category_sort', 'category_filter_property');
        $this->dropIndex('idx-category_filter_property-unique', 'category_filter_property');
        $this->dropTable('category_filter_property');
    }
}
