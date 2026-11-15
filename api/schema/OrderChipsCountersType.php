<?php

namespace api\schema;

use GraphQL\Type\Definition\Type;

/**
 * Class OrderChipsCountersType
 * @package api\schema
 */
class OrderChipsCountersType extends BasicType
{
    public function __construct($pagination = false)
    {
        $config = [
            'description' => 'Лічильники чипів-фільтрів замовлення',
            'fields' => function () {
                return [
                    'all' => Type::int(),
                    'shipped' => Type::int(),
                    'partially_shipped' => Type::int(),
                    'not_shipped' => Type::int(),
                ];
            }
        ];
        parent::__construct($config, $pagination);
    }
}
