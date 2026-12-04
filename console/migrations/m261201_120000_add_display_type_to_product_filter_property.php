<?php

use yii\db\Migration;

/**
 * Class m261201_120000_add_display_type_to_product_filter_property
 */
class m261201_120000_add_display_type_to_product_filter_property extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->addColumn(
            'product_filter_property',
            'display_type',
            $this->string(32)->notNull()->defaultValue('checkbox')->after('slug')
        );
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropColumn('product_filter_property', 'display_type');
    }
}
