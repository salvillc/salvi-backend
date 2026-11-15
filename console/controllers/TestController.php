<?php
/**
 * Created by PhpStorm.
 * User: tik
 * Date: 17.10.2019
 * Time: 12:50
 */

namespace console\controllers;

use api\helpers\ParseXlsx;
use api\helpers\UserEmailHelper;
use api\job\LocationAddedJob;
use api\models\forms\ManagementProductForm;
use api\models\integration\BrandForm;
use api\models\integration\ProductsForm;
use api\models\integration\UktzedForm;
use common\helpers\CropImageHelper;
use common\models\Attribute;
use common\models\AuthItem;
use common\models\AuthItemParent;
use common\models\Budget;
use common\models\Cart;
use common\models\CartProduct;
use common\models\CatalogLimitation;
use common\models\Category;
use common\models\CategoryExclude;
use common\models\Company;
use common\models\Contract;
use common\models\Locations;
use common\models\Order;
use common\models\OrderProduct;
use common\models\OrderProductChangeHistory;
use common\models\Product;
use common\models\ProductCategory;
use common\models\ProductPhoto;
use common\models\Specification;
use common\models\SpecificationLocation;
use common\models\SpecificationProduct;
use common\models\User;
use GraphQL\Language\AST\Location;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Yii;
use yii\console\Controller;
use yii\helpers\ArrayHelper;

/**
 * Class TestController
 * @package console\controllers
 */
class TestController extends Controller
{
    public function actionGeneratePassword()
    {
        $users = User::find()
            ->where(['company_id' => 136])
            ->andWhere(['!=', 'manager', 1])
            ->all();
        if ($users) {
            foreach ($users as $user) {
                $pass = Yii::$app->security->generateRandomString(16);
                $user->password_difficult = 3;
                $user->setPassword($pass);
                $user->generateAuthKey();
                $user->validate();
                if ($user->save()) {
                    print_r(['email' => $user->email, 'pass' => $pass]);
                }
                UserEmailHelper::createdUser($user, $pass);
            }
        }
    }

//    public function actionIndex()
//    {
//        $executionStartTime = microtime(true);
//
//        $images = ProductPhoto::find()
//            ->all();
//        if ($images) {
//            foreach ($images as $image) {
//                /** @var  $image ProductPhoto */
//                $path = Yii::getAlias('@api') . '/web/product/';
//                $img = $path . $image->name;
//                $imgNew = $path . 'thumb_' . $image->name;
//                $size = filesize($img) / 1024;
//                if ($size > 100) {
//                    try {
//                        CropImageHelper::createThumbnail($img, $img, 260);
////                    unlink($imgNew);
//                    } catch (\Exception $e) {
//                        $result = null;
//                    }
//                }
////                if (is_null($result)) {
////                    copy($img, $imgNew);
////                }
//            }
//        }
//        $executionEndTime = microtime(true);
//        $seconds = $executionEndTime - $executionStartTime;
//        echo "This script took $seconds to execute.";
//    }

    public function actionTest()
    {
     
    	$order  = Order::find()->where(['id' => 39438])->all();
    	
    	foreach ($order as $item)
	    {
		    $item->delete();
	    }
	    
    	
    }
//
//    public function actionIndex()
//    {
//        $exist = ProductPhoto::find()->select(['name'])->asArray()->all();
//        $exist = ArrayHelper::getColumn($exist, 'name');
//        $files = \yii\helpers\FileHelper::findFiles(Yii::getAlias('@api') . '/web/product/');
//        if (isset($files[0])) {
//            echo count($files);
//            foreach ($files as $index => $file) {
//                $nameFicheiro = substr($file, strrpos($file, '/') + 1);
//                $nameFicheiro = substr($nameFicheiro, 1);
//                if (!in_array($nameFicheiro, $exist) && $nameFicheiro != '.gitignore') {
//                    try {
//                        unlink($file);
//                    } catch (\Exception $e) {
//                        echo 'No file' . '\n';
//                    }
//                }
//            }
//        } else {
//            echo "There are no files available for download.";
//        }
//    }
//    public function actionIndex()
//    {
//        $photos = ProductPhoto::find()->where(['product_uuid' => '9afb1b74-f0ab-11e8-80d1-18a90520eefb'])->all();
//        if ($photos) {
//            foreach ($photos as $photo) {
//                $file = Yii::getAlias('@api') . '/web/product/' . $photo->name;
//                unlink($file);
////                $photo->delete();
//            }
//        }
//    }

    public function makeAction()
    {

    }

    public function actionIndex()
    {
        $inputFileName = Yii::getAlias('@api/web/import_files') . DIRECTORY_SEPARATOR . '2.xlsx';

        $reader = new Xlsx();
        $spreadsheet = $reader->load($inputFileName);
        $sheetData = $spreadsheet->getActiveSheet()->toArray(null, true, true, true);
        $headings = array_shift($sheetData);
        array_walk(
            $sheetData,
            function (&$row) use ($headings) {
                $row = array_combine($headings, $row);
            }
        );
        foreach ($sheetData as $k => $data) {
            if (empty(trim($data['name']))) {
                continue;
            }
            $product = Product::find()
                ->where(['name' => trim($data['name'])])
                ->andWhere(['delete' => 0])
                ->andWhere(['is_buffer' => 0])
                ->one();
            if (!$product && !empty(trim($data['sku']))) {
                $product = Product::find()
                    ->where(['sku' => trim($data['sku'])])
                    ->andWhere(['delete' => 0])
                    ->andWhere(['is_buffer' => 0])
                    ->one();
            }
            if (!$product) {
                print_r($data);
            }
        }

        die();
        Product::updateAll(
            ['delete' => 1],
            [
                'and',
                ['<=', 'updated_at', '1588141566'],
                ['is_buffer' => 0]
            ]
        );
        die();
        $location = Locations::find()
            ->where(['id' => 349])
            ->one();
        Yii::$app->queue->push(new LocationAddedJob([
            'location' => $location
        ]));
        die();
//        $categories = Category::find()
//            ->orderBy('id DESC')
//            ->all();
//        $duplicates = [];
//        foreach ($categories as $k => $category) {
//            unset($categories[$k]);
//            foreach ($categories as $categoryOneMore) {
//                if ($category->name == $categoryOneMore->name) {
//                    $duplicates[] = [
//                        'old' => $categoryOneMore->uuid,
//                        'old_id' => $categoryOneMore->id,
//                        'new' => $category->uuid
//                    ];
//                }
//            }
//        }
//        if ($duplicates) {
//            foreach ($duplicates as $duplicate) {
//                $newUuid = $duplicate['new'];
//                $oldUuid = $duplicate['old'];
//                $oldId = $duplicate['old_id'];
//                Category::deleteAll(['uuid' => $newUuid]);
//                Category::updateAll(['uuid' => $newUuid], ['uuid' => $oldUuid]);
//                Attribute::updateAll(
//                    ['category_uuid' => $newUuid, 'category_id' => $oldId],
//                    ['category_uuid' => $oldUuid]
//                );
//                CatalogLimitation::updateAll(
//                    ['category_uuid' => $newUuid, 'category_id' => $oldId],
//                    ['category_uuid' => $oldUuid]
//                );
//                OrderProduct::updateAll(['parent_category_uuid' => $newUuid], ['parent_category_uuid' => $oldUuid]);
//                ProductCategory::updateAll(
//                    ['category_uuid' => $newUuid, 'category_id' => $oldId],
//                    ['category_uuid' => $oldUuid]
//                );
//                CategoryExclude::deleteAll(['category_uuid' => $newUuid]);
//                CategoryExclude::updateAll(
//                    ['category_uuid' => $newUuid, 'category_id' => $oldId],
//                    ['category_uuid' => $oldUuid]
//                );
//            }
//        }
//        print_r($duplicates);
//        return;
        $arr = [
            'products' => [
                0 => [
                    'uuid'        => 'ce35ed99-259d-11ea-a23b-00155dd08a09',
//                    'uktzed' => null,
                    'props'       => [
                        0 => [
                            'attr'  => 'Р’РµСЃ',
                            'value' => '200РіСЂ',
                        ],
                    ],
                    'name'        => 'Р“СѓРјРєРё РґР»СЏ РіСЂРѕС€РµР№ Delta by AXENT 200РіСЂ D4621',
                    'category'    => '72dd7723-2587-11ea-a23b-00155dd08a09',
//                    'brand' => null,
                    'description' => '',
                    'unit'        => [
                        'uuid' => '1e474069-2568-11ea-a23b-00155dd08a09',
                        'name' => 'РїР°С‡',
                    ],
                    'buy_price'   => '0',
                    'vat'         => '20%'
                ]
            ]
        ];
        $model = new ProductsForm();
        if ($model->load($arr, '') && $model->validate()) {
            $result = $model->save();
            print_r($result);
        }
        $model->validate();
        print_r($model->errors);
        return;
        $a = 0;
        $b = 0;
        if ($a > 0) {
            $this->makeAction();
        } elseif ($a > 1) {
            $this->makeAction();
        } elseif ($b > 2) {
            $this->makeAction();
        } elseif ($b > 3) {
            $this->makeAction();
        } elseif ($a > 4) {
            $this->makeAction();
        }
        die();
        print_r(AuthItem::translate('директор'));
        die();
        $query = Product::find()
            ->where(['id' => 1])
            ->createCommand()
            ->getRawSql();
        $sql = Product::findBySql($query . '  FOR UPDATE')->one();
        print_r($sql);
        die();
        $budget = Budget::find()
            ->where(['company_id' => 64])
            ->active()
            ->asArray()
            ->all();
        print_r($budget);
        die();
        ParseXlsx::updateCatalog('prod3.xlsx');
        die();
        $cart = Cart::find()
            ->where(['!=', 'order_id', 0])
            ->all();
        $orders = Order::find()
            ->where(['status' => Order::STATUS_OPEN])
            ->andWhere(['not in', 'id', ArrayHelper::getColumn($cart, 'order_id')])
            ->all();
        if ($orders) {
            foreach ($orders as $order) {
                $model = new Cart([
                    'company_id' => $order->company_id,
                    'order_id'   => $order->id,
                    'user_id'    => 0,
                    'total'      => $order->total_sum
                ]);
                $model->save();
            }
        }
        $carts = Cart::find()
            ->where(['in', 'order_id', ArrayHelper::getColumn($orders, 'id')])
            ->all();
        if ($carts) {
            foreach ($carts as $cart) {
                $products = OrderProduct::find()
                    ->where(['order_id' => $cart->order_id])
                    ->all();
                if ($products) {
                    foreach ($products as $product) {
                        $model = new CartProduct([
                            'cart_id'      => $cart->id,
                            'status'       => CartProduct::STATUS_AT_ORDER,
                            'price'        => $product->price,
                            'total_sum'    => $product->total_sum,
                            'product_id'   => $product->id,
                            'product_uuid' => $product->product_uuid,
                            'quantity'     => $product->quantity,
                            'new_quantity' => 0
                        ]);
                        $model->save();
                    }
                }
            }
        }
    }

    /**
     * Выводит реальные заказы из БД и генерирует валидный тестовый JSON для POST /integration/update-orders.
     * Запуск: php yii test/order-sample [id]
     *
     * @param int|null $id
     */
    public function actionOrderSample($id = null)
    {
        $query = Order::find()
            ->joinWith(['product'])
            ->where(['not', ['order_product.id' => null]]);

        if ($id) {
            $query->andWhere(['order.id' => (int)$id]);
        } else {
            $query->orderBy(['order.id' => SORT_DESC])->limit(3);
        }

        $orders = $query->all();
        if (empty($orders)) {
            echo "Заказы с товарами не найдены.\n";
            return;
        }

        echo "\n=== НАЙДЕННЫЕ РЕАЛЬНЫЕ ЗАКАЗЫ ИЗ БД ДЛЯ ТЕСТА ===\n";
        $payloadOrders = [];

        foreach ($orders as $order) {
            echo "\n--------------------------------------------------\n";
            echo "Заказ ID: {$order->id}\n";
            echo "Текущий статус: {$order->status} (" . (Order::statuses()[$order->status]['name'] ?? 'неизвестен') . ")\n";
            echo "Сумма в БД: {$order->total_sum} грн\n";
            echo "Дата доставки: " . ($order->delivery_date ? date('d.m.Y', $order->delivery_date) : 'не указана') . "\n";
            echo "Товары (" . count($order->product) . " поз.):\n";

            $orderProductsData = [];
            $totalCalc = 0;

            foreach ($order->product as $idx => $p) {
                echo "  [#{$idx}] UUID: {$p->product_uuid} | Название: {$p->name} | Кол-во: {$p->quantity} | Цена: {$p->price}\n";

                $qty = (float)$p->quantity;
                $price = (float)$p->price;
                // Тестовый сценарий: 1-я позиция частично отгружена, остальные полностью
                $shipped = ($idx === 0 && $qty > 1) ? 1.0 : $qty;
                $dateShipped = date('d.m.Y');
                $dateExpected = ($shipped < $qty) ? date('d.m.Y', strtotime('+3 days')) : '';

                $orderProductsData[] = [
                    'uuid' => (string)$p->product_uuid,
                    'quantity' => $qty,
                    'price' => $price,
                    'quantity_shipped' => $shipped,
                    'date_shipped' => $dateShipped,
                    'date_expected' => $dateExpected,
                    'canceled' => false,
                ];

                $totalCalc += round($qty * $price, 2);
            }

            $payloadOrders[] = [
                'id' => (int)$order->id,
                'status' => 40, // 40 - Частково відвантажено
                'total' => round($totalCalc, 2),
                'delivery_date' => date('d.m.Y', strtotime('+2 days')),
                'carrier' => 'Нова Пошта',
                'ttn' => '',
                'products' => $orderProductsData,
            ];
        }

        $sampleJson = json_encode(['orders' => $payloadOrders], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        echo "\n======================================================\n";
        echo "ГОТОВЫЙ ДЕМО JSON ДЛЯ ТЕСТИРОВАНИЯ (POST /integration/update-orders):\n";
        echo "======================================================\n";
        echo $sampleJson . "\n\n";

        $outPath = Yii::getAlias('@runtime') . '/demo_1c_update.json';
        @file_put_contents($outPath, $sampleJson);
        echo "JSON также сохранен в файл: {$outPath}\n\n";
    }

    /**
     * Прямой тест применения демо-пакета через код (без внешнего HTTP запроса).
     * Запуск: php yii test/test-import [id]
     *
     * @param int|null $id
     */
    /**
     * @param int|null $id
     * @param int $changes
     */
    public function actionTestImport($id = null, $changes = 1)
    {
        $query = Order::find()
            ->joinWith(['product'])
            ->where(['not', ['order_product.id' => null]]);

        if ($id) {
            $query->andWhere(['order.id' => (int)$id]);
        } else {
            $query->orderBy(['order.id' => SORT_DESC])->limit(1);
        }

        /** @var Order|null $order */
        $order = $query->one();
        if (!$order) {
            echo "Заказ не найден.\n";
            return;
        }

        echo "\n=== ТЕСТ ИМПОРТА 1С ДЛЯ ЗАКАЗА №{$order->id} ===\n";
        echo "Статус ДО: {$order->status} (" . (Order::statuses()[$order->status]['name'] ?? '') . ")\n";
        echo "Перевозчик ДО: '{$order->carrier}' | ТТН ДО: '{$order->ttn}'\n";

        // Формируем тестовый пакет
        $productsData = [];
        $total = 0;
        foreach ($order->product as $idx => $p) {
            $qty = (float)$p->quantity;
            $price = (float)$p->price;
            $shipped = ($idx === 0 && $qty > 1) ? 1.0 : $qty;
            $productsData[] = [
                'uuid' => (string)$p->product_uuid,
                'quantity' => $qty,
                'price' => $price,
                'quantity_shipped' => $shipped,
                'date_shipped' => date('d.m.Y'),
                'date_expected' => ($shipped < $qty) ? date('d.m.Y', strtotime('+2 days')) : '',
                'canceled' => false,
            ];
            $total += round($qty * $price, 2);
        }

        $mockPayload = [
            'orders' => [
                [
                    'id' => (int)$order->id,
                    'status' => 40, // Частково відвантажено
                    'total' => round($total, 2),
                    'delivery_date' => date('d.m.Y', strtotime('+2 days')),
                    'carrier' => 'Нова Пошта',
                    'ttn' => '',
                    'products' => $productsData,
                ]
            ]
        ];

        // Вызываем actionUpdateOrders напрямую с тестовым пакетом
        $controller = new \api\controllers\v1\IntegrationController('integration', Yii::$app);
        $res = $controller->actionUpdateOrders($mockPayload);

        echo "\nОтвет эндпоинта actionUpdateOrders():\n";
        print_r($res);

        // Проверяем состояние в БД после импорта
        $order->refresh();
        echo "\nСтатус ПОСЛЕ: {$order->status} (" . (Order::statuses()[$order->status]['name'] ?? '') . ")\n";
        echo "Перевозчик ПОСЛЕ: '{$order->carrier}'\n";
        echo "Режим отображения getDisplayMode(): '{$order->getDisplayMode()}'\n";
        echo "Счётчики чипов getChipsCounters():\n";
        print_r($order->getChipsCounters());

        $history = \common\models\OrderStatusHistory::find()->where(['order_id' => $order->id])->all();
        echo "История статусов в БД (order_status_history) count: " . count($history) . "\n";
        foreach ($history as $h) {
            echo "  - Статус: {$h->status} | Время: " . date('Y-m-d H:i:s', $h->created_at) . " | Перевозчик: {$h->carrier}\n";
        }

        // Если включен флаг изменений (по умолчанию включен), импортируем изменения в БД
        if ($changes) {
            $this->importChangesForOrder($order);
        }

        echo "\n=== ТЕСТ УСПЕШНО ЗАВЕРШЕН ===\n";
    }

    /**
     * Отдельное действие для импорта тестовых изменений в order_product_change_history
     * @param int $id
     */
    public function actionTestChanges($id = 14169)
    {
        $order = Order::findOne((int)$id);
        if (!$order) {
            echo "Заказ №{$id} не найден.\n";
            return;
        }

        $this->importChangesForOrder($order);
    }

    /**
     * @param Order $order
     */
    private function importChangesForOrder($order)
    {
        echo "\n=== ИМПОРТ ИСТОРИИ ИЗМЕНЕНИЙ (order_product_change_history) ДЛЯ ЗАКАЗА №{$order->id} ===\n";

        // Очищаем старые тестовые записи для этого заказа
        OrderProductChangeHistory::deleteAll(['order_id' => $order->id]);

        // Очищаем старые тестовые позиции OrderProduct для этого заказа
        OrderProduct::deleteAll([
            'order_id' => $order->id,
            'product_uuid' => [
                'mock-uuid-zefir-1',
                'mock-uuid-zefir-2',
                'mock-uuid-kasha',
                'mock-uuid-kozinak-300',
                'mock-uuid-kozinak-1kg',
            ]
        ]);

        // Ищем реальные товары с фото в заказе или в каталоге для подвязки картинок к добавленным/удаленным позициям
        $sampleProd1 = null;
        $sampleProd2 = null;

        if (!empty($order->product)) {
            foreach ($order->product as $op) {
                if ($op->product && $op->product->getImages()->count() > 0) {
                    if (!$sampleProd1) {
                        $sampleProd1 = $op->product;
                    } elseif (!$sampleProd2 && $op->product->id !== $sampleProd1->id) {
                        $sampleProd2 = $op->product;
                        break;
                    }
                }
            }
        }

        if (!$sampleProd1 || !$sampleProd2) {
            $sampleProducts = Product::find()->where(['not', ['sku' => null]])->limit(30)->all();
            foreach ($sampleProducts as $sp) {
                if ($sp->getImages()->count() > 0) {
                    if (!$sampleProd1) {
                        $sampleProd1 = $sp;
                    } elseif (!$sampleProd2 && (!$sampleProd1 || $sp->id !== $sampleProd1->id)) {
                        $sampleProd2 = $sp;
                        break;
                    }
                }
            }
        }
        if (!$sampleProd1) $sampleProd1 = $sampleProducts[0] ?? null;
        if (!$sampleProd2) $sampleProd2 = $sampleProducts[1] ?? $sampleProd1;

        $changesData = [
            [
                'name' => 'Зефір КОРИСНА КОНДИТЕРКА Білий в шоколаді, 600 гр.',
                'quantity' => 1.000,
                'price' => 530.32,
                'total_sum' => 530.32,
                'type_event' => 'add',
                'is_note' => 0, // Не подтверждено -> голубой фон (#B3D4FC) и иконка (i)
                'product_id' => 0,
                'product_uuid' => 'mock-uuid-zefir-1',
            ],
            [
                'name' => 'Зефір КОРИСНА КОНДИТЕРКА Білий в кокосовій стружці, 500 гр.',
                'quantity' => 1.000,
                'price' => 378.85,
                'total_sum' => 378.85,
                'type_event' => 'add',
                'is_note' => 0, // Не подтверждено -> голубой фон (#B3D4FC) и иконка (i)
                'product_id' => 0,
                'product_uuid' => 'mock-uuid-zefir-2',
            ],
            [
                'name' => 'Каша вівсяна Аха миттєвого приготування з вершками та лохиною 40г',
                'quantity' => 1.000,
                'price' => 20.40,
                'total_sum' => 20.40,
                'type_event' => 'add',
                'is_note' => 1, // Обычный добавленный товар -> фото и белый фон
                'product_id' => $sampleProd1 ? $sampleProd1->id : 0,
                'product_uuid' => $sampleProd1 ? $sampleProd1->uuid : 'mock-uuid-kasha',
            ],
            [
                'name' => 'Козинаки насіння з кунжутом Royal Nuts 300 гр',
                'quantity' => 3.000,
                'price' => 214.00,
                'total_sum' => 642.00,
                'type_event' => 'add',
                'is_note' => 1, // Обычный добавленный товар -> фото и белый фон
                'product_id' => $sampleProd2 ? $sampleProd2->id : 0,
                'product_uuid' => $sampleProd2 ? $sampleProd2->uuid : 'mock-uuid-kozinak-300',
            ],
            [
                'name' => 'Козинаки насіння з кунжутом Royal Nuts 1 кг',
                'quantity' => 1.000,
                'price' => 642.00,
                'total_sum' => 642.00,
                'type_event' => 'delete',
                'is_note' => 1, // Удаленный товар -> зачеркнуто
                'product_id' => $sampleProd2 ? $sampleProd2->id : 0,
                'product_uuid' => $sampleProd2 ? $sampleProd2->uuid : 'mock-uuid-kozinak-1kg',
            ],
        ];

        $savedCount = 0;
        $now = time();
        $dateShipped = date('d.m.Y');
        $dateExpected = date('d.m.Y', strtotime('+2 days'));

        foreach ($changesData as $c) {
            // 1. Запись в историю изменений (вкладка "Зміни")
            $h = new OrderProductChangeHistory();
            $h->order_id = $order->id;
            $h->product_id = $c['product_id'];
            $h->product_uuid = $c['product_uuid'];
            $h->name = $c['name'];
            $h->quantity = $c['quantity'];
            $h->price = $c['price'];
            $h->total_sum = $c['total_sum'];
            $h->type_event = $c['type_event'];
            $h->is_note = $c['is_note'];
            $h->created_at = $now;
            if ($h->save(false)) {
                $savedCount++;
                $tag = $h->type_event === 'add' ? '+ [ДОБАВЛЕН]' : '- [УДАЛЕН]';
                echo "  {$tag} {$h->name} ({$h->quantity} шт, {$h->total_sum} грн, is_note={$h->is_note})\n";
            }

            // 2. Создание позиции заказа в order_product (вкладка "Товари")
            if ($c['type_event'] === 'add') {
                $op = new OrderProduct();
                $op->order_id = $order->id;
                $op->product_id = $c['product_id'];
                $op->product_uuid = $c['product_uuid'];
                $op->name = $c['name'];
                $op->quantity = $c['quantity'];
                $op->price = $c['price'];
                $op->total_sum = $c['total_sum'];
                $op->quantity_shipped = ($c['is_note'] == 0) ? 0 : $c['quantity'];
                $op->date_shipped = ($c['is_note'] == 0) ? null : $dateShipped;
                $op->date_expected = ($c['is_note'] == 0) ? $dateExpected : null;
                $op->canceled = 0;
                $op->catalog = ($c['is_note'] == 0) ? 0 : 1; // 0 = спец. товар / замена (значок спецификации)
                $op->created_at = $now;
                $op->updated_at = $now;
                $op->save(false);
            } elseif ($c['type_event'] === 'delete') {
                // Отмененная позиция (canceled = 1, не отображается на вкладке "Товари" согласно ТЗ)
                $op = new OrderProduct();
                $op->order_id = $order->id;
                $op->product_id = $c['product_id'];
                $op->product_uuid = $c['product_uuid'];
                $op->name = $c['name'];
                $op->quantity = $c['quantity'];
                $op->price = $c['price'];
                $op->total_sum = $c['total_sum'];
                $op->quantity_shipped = 0;
                $op->canceled = 1;
                $op->canceled_at = $now;
                $op->catalog = 1;
                $op->created_at = $now;
                $op->updated_at = $now;
                $op->save(false);
            }
        }

        // Пересчитываем общую сумму заказа по неотмененным позициям
        $newTotal = (float)OrderProduct::find()
            ->where(['order_id' => $order->id, 'canceled' => 0])
            ->sum('total_sum');
        $order->total_sum = round($newTotal, 2);
        if ($order->cart) {
            $order->cart->total = (string)$order->total_sum;
            $order->cart->save(false);
        }
        $order->save(false);

        echo "Успешно сохранено {$savedCount} записей изменений в БД (order_product_change_history).\n";
        echo "Позиции заказа в order_product актуализированы (добавлено 4 товара в общий список, 1 отменен).\n";
        echo "Новая сумма заказа: {$order->total_sum} грн.\n";
    }
}
