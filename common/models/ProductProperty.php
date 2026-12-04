<?php
namespace common\models;

use common\helpers\FilterCacheHelper;
use yii\db\ActiveRecord;

class ProductProperty extends ActiveRecord
{
    const DISPLAY_CHECKBOX = 'checkbox';
    const DISPLAY_RADIO_BUTTON = 'radio-button';
    const DISPLAY_TILE = 'tile';
    const DISPLAY_SLIDER = 'slider';
    const DISPLAY_NUMBER_RANGE = 'number-range';
    const DISPLAY_TOGGLE = 'toggle';
    const DISPLAY_SELECT = 'select';

    public static function getDisplayTypes()
    {
        return [
            self::DISPLAY_CHECKBOX,
            self::DISPLAY_RADIO_BUTTON,
            self::DISPLAY_TILE,
            self::DISPLAY_SLIDER,
            self::DISPLAY_NUMBER_RANGE,
            self::DISPLAY_TOGGLE,
            self::DISPLAY_SELECT,
        ];
    }

    public static function tableName()
    {
        return 'product_filter_property';
    }

    public function rules()
    {
        return [
            [['name', 'sort', 'slug'], 'required'],
            [['sort'], 'integer'],
            ['sort', 'default', 'value' => 0],
            [['name', 'slug'], 'string', 'max' => 255],
            ['display_type', 'string', 'max' => 32],
            ['display_type', 'default', 'value' => self::DISPLAY_CHECKBOX],
            ['display_type', 'in', 'range' => self::getDisplayTypes()],
        ];
    }

    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'name' => 'Наименоваине товара',
            'sort' => 'Сортировка',
            'slug' => 'code',
            'display_type' => 'Тип отображения',
        ];
    }

    public function getValues()
    {
        return $this->hasMany(ProductPropertyValue::class, ['property_id' => 'id']);
    }

    public function getProductFilters()
    {
        return $this->hasMany(ProductFilters::class, ['property_id' => 'id']);
    }

    public function getCategoryFilterProperties()
    {
        return $this->hasMany(CategoryFilterProperty::class, ['property_id' => 'id']);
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