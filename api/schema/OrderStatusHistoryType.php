<?php

namespace api\schema;

use common\models\Order;
use common\models\OrderStatusHistory;
use GraphQL\Type\Definition\Type;

/**
 * Class OrderStatusHistoryType
 * @package api\schema
 */
class OrderStatusHistoryType extends BasicType
{
    public function __construct($pagination = false)
    {
        $config = [
            'description' => 'Історія статусів замовлення',
            'fields' => function () {
                return [
                    'id' => Type::int(),
                    'order_id' => Type::int(),
                    'status' => Type::int(),
                    'status_name' => [
                        self::FIELD_TYPE => Type::string(),
                        self::FIELD_RESOLVE => function (OrderStatusHistory $model) {
                            $statuses = Order::statuses();
                            return $statuses[$model->status]['name'] ?? '';
                        }
                    ],
                    'status_class' => [
                        self::FIELD_TYPE => Type::string(),
                        self::FIELD_RESOLVE => function (OrderStatusHistory $model) {
                            $statuses = Order::statuses();
                            return $statuses[$model->status]['class'] ?? '';
                        }
                    ],
                    'carrier' => Type::string(),
                    'ttn' => Type::string(),
                    'tracking_url' => [
                        self::FIELD_TYPE => Type::string(),
                        self::FIELD_RESOLVE => function (OrderStatusHistory $model) {
                            if (empty($model->ttn) || empty($model->carrier)) {
                                return null;
                            }
                            if (stripos($model->carrier, 'Нова Пошта') !== false || stripos($model->carrier, 'Nova Poshta') !== false) {
                                return 'https://novaposhta.ua/tracking/' . urlencode(trim($model->ttn));
                            }
                            if (stripos($model->carrier, 'Міст') !== false || stripos($model->carrier, 'Meest') !== false) {
                                return 'https://ua.meest.com/parcel-track';
                            }
                            return null;
                        }
                    ],
                    'carrier_signature' => [
                        self::FIELD_TYPE => Type::string(),
                        self::FIELD_RESOLVE => function (OrderStatusHistory $model) {
                            if ($model->status === Order::STATUS_V2_SHIPPED && !empty($model->carrier)) {
                                $sig = "Передано перевізнику: {$model->carrier}";
                                if (!empty($model->ttn)) {
                                    $sig .= ", ТТН {$model->ttn}";
                                }
                                return $sig;
                            }
                            return null;
                        }
                    ],
                    'created_at' => Type::int(),
                    'formatted_date' => [
                        self::FIELD_TYPE => Type::string(),
                        self::FIELD_RESOLVE => function (OrderStatusHistory $model) {
                            return $model->created_at ? date('d.m.Y', $model->created_at) : '';
                        }
                    ],
                ];
            }
        ];
        parent::__construct($config, $pagination);
    }
}
