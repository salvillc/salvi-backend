<?php

namespace common\helpers;

use Yii;
use yii\caching\TagDependency;

/**
 * Centralizes invalidation of catalog and filter caches.
 */
class FilterCacheHelper
{
    /** @var bool */
    private static $suspended = false;

    /** @var bool */
    private static $dirty = false;

    /**
     * Suspend immediate cache invalidation during batch operations.
     *
     * @return void
     */
    public static function suspend()
    {
        self::$suspended = true;
        self::$dirty = false;
    }

    /**
     * Resume normal invalidation and flush once if changes occurred or $force is true.
     *
     * @param bool $force
     * @return void
     */
    public static function resume($force = false)
    {
        $shouldFlush = $force || self::$dirty;
        self::$suspended = false;
        self::$dirty = false;

        if ($shouldFlush) {
            self::invalidate();
        }
    }

    /**
     * Invalidate all filter metadata and catalog page caches.
     *
     * @return void
     */
    public static function invalidate()
    {
        if (self::$suspended) {
            self::$dirty = true;
            return;
        }

        if (!Yii::$app || !Yii::$app->has('cache') || !Yii::$app->cache) {
            return;
        }

        $cache = Yii::$app->cache;
        $cache->delete('product_filter_properties');
        $cache->delete('product_filter_values');

        $tags = [
            'GetCategoryPage',
            'GetProductByCategoryOnCategoryPage',
            'GetSeasonGoods',
            'CategoryPopular',
            'Get4BlockCategories',
        ];

        foreach ($tags as $tag) {
            TagDependency::invalidate($cache, $tag);
        }
    }
}
