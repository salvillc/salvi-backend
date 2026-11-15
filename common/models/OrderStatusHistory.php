<?php

namespace common\models;

use Yii;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * This is the model class for table "order_status_history".
 *
 * @property int $id
 * @property int $order_id
 * @property int $status
 * @property string|null $carrier
 * @property string|null $ttn
 * @property int $created_at
 *
 * @property-read Order $order
 */
class OrderStatusHistory extends ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'order_status_history';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['order_id', 'status'], 'required'],
            [['order_id', 'status', 'created_at'], 'integer'],
            [['carrier', 'ttn'], 'string', 'max' => 255],
            [['order_id', 'status'], 'unique', 'targetAttribute' => ['order_id', 'status'], 'message' => 'Status already recorded for this order.'],
            [['order_id'], 'exist', 'skipOnError' => true, 'targetClass' => Order::class, 'targetAttribute' => ['order_id' => 'id']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'order_id' => 'Order ID',
            'status' => 'Status Code',
            'carrier' => 'Carrier',
            'ttn' => 'TTN',
            'created_at' => 'Created At',
        ];
    }

    /**
     * @return ActiveQuery
     */
    public function getOrder()
    {
        return $this->hasOne(Order::class, ['id' => 'order_id']);
    }

    /**
     * Records a status transition for an order.
     * Requirement (ТЗ 8.1): Each status is recorded once upon its first occurrence.
     * Subsequent arrivals of the same status code do NOT create a new record and do NOT update the timestamp.
     *
     * @param int $orderId
     * @param int $status
     * @param string|null $carrier
     * @param string|null $ttn
     * @param int|null $timestamp
     * @return OrderStatusHistory|null
     */
    public static function record(int $orderId, int $status, ?string $carrier = null, ?string $ttn = null, ?int $timestamp = null): ?self
    {
        $existing = self::findOne(['order_id' => $orderId, 'status' => $status]);
        if ($existing) {
            // If it's status 50 (Відвантажено в повному обсязі) and carrier/ttn was updated later, update carrier/ttn if missing
            if ($status === Order::STATUS_V2_SHIPPED && (!empty($carrier) || !empty($ttn))) {
                $changed = false;
                if (!empty($carrier) && empty($existing->carrier)) {
                    $existing->carrier = $carrier;
                    $changed = true;
                }
                if (!empty($ttn) && empty($existing->ttn)) {
                    $existing->ttn = $ttn;
                    $changed = true;
                }
                if ($changed) {
                    $existing->save(false);
                }
            }
            return $existing;
        }

        $history = new self();
        $history->order_id = $orderId;
        $history->status = $status;
        $history->carrier = !empty($carrier) ? $carrier : null;
        $history->ttn = !empty($ttn) ? $ttn : null;
        $history->created_at = $timestamp ?: time();

        if ($history->save()) {
            return $history;
        }

        return null;
    }
}
