<?php

namespace common\models;

use common\helpers\FilterCacheHelper;
use yii\db\ActiveRecord;

/**
 * Per-category display sort order for filter properties.
 *
 * @property int $id
 * @property int $category_id
 * @property int $property_id
 * @property int $sort
 * @property int $is_quick
 *
 * @property Category $category
 * @property ProductProperty $property
 */
class CategoryFilterProperty extends ActiveRecord
{
    public static function tableName()
    {
        return 'category_filter_property';
    }

    public function rules()
    {
        return [
            [['category_id', 'property_id'], 'required'],
            [['category_id', 'property_id', 'sort'], 'integer'],
            ['sort', 'default', 'value' => 0],
            ['is_quick', 'default', 'value' => 0],
            [
                'is_quick',
                'filter',
                'filter' => function ($value) {
                    return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
                },
            ],
            ['is_quick', 'in', 'range' => [0, 1]],
            [
                ['category_id'],
                'exist',
                'targetClass' => Category::class,
                'targetAttribute' => 'id',
            ],
            [
                ['property_id'],
                'exist',
                'targetClass' => ProductProperty::class,
                'targetAttribute' => 'id',
            ],
        ];
    }

    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'category_id' => 'Раздел',
            'property_id' => 'Свойство',
            'sort' => 'Сортировка',
            'is_quick' => 'Быстрый фильтр',
        ];
    }

    public function getCategory()
    {
        return $this->hasOne(Category::class, ['id' => 'category_id']);
    }

    public function getProperty()
    {
        return $this->hasOne(ProductProperty::class, ['id' => 'property_id']);
    }

    public function afterSave($insert, $changedAttributes)
    {
        parent::afterSave($insert, $changedAttributes);
        FilterCacheHelper::invalidate();
    }

    public function afterDelete()
    {
        parent::afterDelete();
        FilterCacheHelper::invalidate();
    }
}
