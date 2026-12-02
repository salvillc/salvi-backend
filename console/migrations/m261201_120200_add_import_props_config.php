<?php

use yii\db\Migration;

/**
 * Class m261201_120200_add_import_props_config
 */
class m261201_120200_add_import_props_config extends Migration
{
    const PARAM_IMPORT_PROPS_ENABLED = 3;

    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $exists = (new \yii\db\Query())
            ->from('config')
            ->where(['params' => self::PARAM_IMPORT_PROPS_ENABLED])
            ->exists();

        if (!$exists) {
            $this->insert('config', [
                'params' => self::PARAM_IMPORT_PROPS_ENABLED,
                'value' => '1',
            ]);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->delete('config', [
            'params' => self::PARAM_IMPORT_PROPS_ENABLED,
        ]);
    }
}
