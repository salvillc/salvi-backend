<?php

namespace common\models;

use Yii;
use yii\behaviors\TimestampBehavior;
use yii\caching\TagDependency;
use yii\db\ActiveRecord;

/**
 * Class HolidayLogo
 * @package common\models
 *
 * @property int $id
 * @property string $name
 * @property string $img_path
 * @property string $date_from
 * @property string $date_to
 * @property int $active
 * @property int|null $user_create
 * @property int|null $user_update
 * @property int|null $created_at
 * @property int|null $updated_at
 */
class HolidayLogo extends ActiveRecord
{
    const CACHE_KEY = 'ActiveHolidayLogo';
    const UPLOAD_SUBDIR = 'logos';
    const ALLOWED_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'svg', 'webp'];
    const MAX_FILE_SIZE = 5242880; // 5 MB

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return '{{%holiday_logos}}';
    }

    /**
     * {@inheritdoc}
     */
    public function behaviors()
    {
        return [
            TimestampBehavior::class,
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['name', 'img_path', 'date_from', 'date_to'], 'required'],
            [['name'], 'trim'],
            [['name', 'img_path'], 'string', 'max' => 255],
            [['date_from', 'date_to'], 'date', 'format' => 'php:Y-m-d'],
            [['active'], 'integer'],
            [['active'], 'default', 'value' => 1],
            [['user_create', 'user_update', 'created_at', 'updated_at'], 'integer'],
            [['date_to'], 'validateDateRange'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'name' => 'Назва',
            'img_path' => 'Зображення',
            'date_from' => 'Дата початку',
            'date_to' => 'Дата завершення',
            'active' => 'Активність',
            'user_create' => 'Створив',
            'user_update' => 'Оновив',
            'created_at' => 'Створено',
            'updated_at' => 'Оновлено',
        ];
    }

    /**
     * Validates that date_from <= date_to and that active logos do not overlap in dates.
     *
     * @param string $attribute
     */
    public function validateDateRange($attribute)
    {
        if ($this->hasErrors('date_from') || $this->hasErrors('date_to')) {
            return;
        }

        if ($this->date_from > $this->date_to) {
            $this->addError('date_to', 'Дата завершення не може бути раніше дати початку.');
            return;
        }

        if ((int)$this->active !== 1) {
            return;
        }

        $conflict = self::findOverlapping($this->date_from, $this->date_to, $this->id ?: null);
        if ($conflict) {
            $this->addError(
                'date_from',
                sprintf(
                    'Період перетинається з логотипом "%s" (%s — %s).',
                    $conflict->name,
                    $conflict->date_from,
                    $conflict->date_to
                )
            );
        }
    }

    /**
     * Finds an active logo whose date range overlaps [dateFrom, dateTo].
     *
     * @param string $dateFrom
     * @param string $dateTo
     * @param int|null $excludeId
     * @return HolidayLogo|null
     */
    public static function findOverlapping($dateFrom, $dateTo, $excludeId = null)
    {
        $query = self::find()
            ->where(['active' => 1])
            ->andWhere(['<=', 'date_from', $dateTo])
            ->andWhere(['>=', 'date_to', $dateFrom]);

        if ($excludeId !== null) {
            $query->andWhere(['!=', 'id', (int)$excludeId]);
        }

        return $query->one();
    }

    /**
     * Current date in Kyiv timezone (Y-m-d).
     *
     * @return string
     */
    public static function getTodayDate()
    {
        $tz = new \DateTimeZone('Europe/Kiev');
        return (new \DateTimeImmutable('now', $tz))->format('Y-m-d');
    }

    /**
     * Finds the active holiday logo for the given date (defaults to today in Kyiv).
     *
     * @param string|null $date
     * @return HolidayLogo|null
     */
    public static function findActiveForDate($date = null)
    {
        $targetDate = $date ?: self::getTodayDate();

        return self::find()
            ->where(['active' => 1])
            ->andWhere(['<=', 'date_from', $targetDate])
            ->andWhere(['>=', 'date_to', $targetDate])
            ->orderBy(['id' => SORT_DESC])
            ->one();
    }

    /**
     * Absolute storage directory on disk for uploaded logo files.
     *
     * @return string
     */
    public static function getStorageDir()
    {
        return Yii::getAlias('@api/web/' . self::UPLOAD_SUBDIR . '/');
    }

    /**
     * Public absolute URL for this logo image.
     *
     * @return string|null
     */
    public function getImageUrl()
    {
        if (empty($this->img_path)) {
            return null;
        }

        if (strpos($this->img_path, 'http') === 0) {
            return $this->img_path;
        }

        return Yii::$app->urlManager->createAbsoluteUrl(['/' . self::UPLOAD_SUBDIR . '/' . ltrim($this->img_path, '/')]);
    }

    /**
     * Removes the stored image file from disk if it exists.
     */
    public function deleteImageFile()
    {
        if (empty($this->img_path)) {
            return;
        }

        $filePath = self::getStorageDir() . basename($this->img_path);
        if (is_file($filePath)) {
            @unlink($filePath);
        }
    }

    /**
     * Invalidates cached active holiday logo responses.
     */
    public static function invalidateCache()
    {
        try {
            TagDependency::invalidate(Yii::$app->cache, self::CACHE_KEY);
        } catch (\Throwable $e) {
            Yii::warning('Failed to invalidate holiday logo cache: ' . $e->getMessage(), 'logo');
        }
    }

    /**
     * Formats model for API responses.
     *
     * @param string|null $today
     * @return array
     */
    public function toApiArray($today = null)
    {
        $todayDate = $today ?: self::getTodayDate();
        $isCurrent = ((int)$this->active === 1)
            && $this->date_from <= $todayDate
            && $this->date_to >= $todayDate;

        return [
            'id' => (int)$this->id,
            'name' => $this->name,
            'date_from' => $this->date_from,
            'date_to' => $this->date_to,
            'active' => (int)$this->active,
            'is_current' => $isCurrent,
            'img_url' => $this->getImageUrl(),
            'created_at' => $this->created_at ? date('Y-m-d H:i', $this->created_at) : null,
            'updated_at' => $this->updated_at ? date('Y-m-d H:i', $this->updated_at) : null,
        ];
    }
}
