<?php

use yii\db\Migration;

/**
 * Class m261202_100000_add_is_quick_to_category_filter_property
 */
class m261202_100000_add_is_quick_to_category_filter_property extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->addColumn(
            'category_filter_property',
            'is_quick',
            $this->tinyInteger(1)->notNull()->defaultValue(0)->after('sort')
        );
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropColumn('category_filter_property', 'is_quick');
    }
}
