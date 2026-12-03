<?php

namespace api\controllers\v1;

use api\controllers\PublicController;
use common\helpers\FilterCacheHelper;
use common\models\Category;
use common\models\CategoryFilterProperty;
use common\models\Product;
use common\models\ProductCategory;
use common\models\ProductFilters;
use common\models\ProductProperty;
use common\models\ProductPropertyValue;
use Yii;
use yii\db\Expression;
use yii\db\Query;
use yii\helpers\Inflector;
use yii\web\UnauthorizedHttpException;

/**
 * JSON API for AI agent catalog filter management.
 */
class AiFilterController extends PublicController
{
    /**
     * Validate static API token on all requests except CORS preflight.
     *
     * @param \yii\base\Action $action
     * @return bool
     * @throws UnauthorizedHttpException
     */
    public function beforeAction($action)
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        if (Yii::$app->request->isOptions) {
            return true;
        }

        $expectedToken = (string)(Yii::$app->params['aiFilterApiToken'] ?? '');
        $providedToken = $this->extractApiToken();

        if ($expectedToken === '' || $providedToken === '' || !hash_equals($expectedToken, $providedToken)) {
            throw new UnauthorizedHttpException('Invalid or missing AI Filter API token.');
        }

        return true;
    }

    /**
     * Endpoint 1: Get products with filtering by main product fields and filter properties.
     *
     * @return array
     */
    public function actionProducts()
    {
        $data = $this->getRequestData();

        $query = Product::find()->alias('product');
        $query->andWhere(['product.is_buffer' => 0]);

        if (isset($data['id']) && $data['id'] !== '' && $data['id'] !== null) {
            $ids = $this->normalizeIntList($data['id']);
            if (empty($ids)) {
                $query->andWhere('0 = 1');
            } else {
                $query->andWhere(['product.id' => $ids]);
            }
        }

        if (isset($data['name']) && trim((string)$data['name']) !== '') {
            $query->andWhere(['like', 'product.name', trim((string)$data['name'])]);
        }

        if (isset($data['sku']) && $data['sku'] !== '' && $data['sku'] !== null) {
            if (is_array($data['sku'])) {
                $skus = array_values(array_filter(array_map('trim', $data['sku']), function ($v) {
                    return $v !== '';
                }));
                $query->andWhere(empty($skus) ? '0 = 1' : ['product.sku' => $skus]);
            } else {
                $sku = trim((string)$data['sku']);
                if ($sku !== '') {
                    $query->andWhere(['product.sku' => $sku]);
                }
            }
        }

        if (isset($data['brand_id']) && $data['brand_id'] !== '' && $data['brand_id'] !== null) {
            $brandIds = $this->normalizeIntList($data['brand_id']);
            $query->andWhere(empty($brandIds) ? '0 = 1' : ['product.brand_id' => $brandIds]);
        }

        if (isset($data['deleted']) && $data['deleted'] !== '' && $data['deleted'] !== null) {
            $deletedValues = $this->normalizeIntList($data['deleted']);
            if (empty($deletedValues)) {
                $query->andWhere('0 = 1');
            } else {
                $query->andWhere(['product.deleted' => $deletedValues]);
            }
        }

        if (array_key_exists('is_available', $data) && $data['is_available'] !== '' && $data['is_available'] !== null) {
            $isAvailable = filter_var($data['is_available'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isAvailable !== null) {
                $query->andWhere($isAvailable
                    ? ['product.deleted' => Product::STATUS_ACTIVE]
                    : ['!=', 'product.deleted', Product::STATUS_ACTIVE]
                );
            }
        }

        if (array_key_exists('is_visible', $data) && $data['is_visible'] !== '' && $data['is_visible'] !== null) {
            $isVisible = filter_var($data['is_visible'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isVisible !== null) {
                $query->andWhere($isVisible
                    ? ['!=', 'product.deleted', Product::STATUS_HIDDEN]
                    : ['product.deleted' => Product::STATUS_HIDDEN]
                );
            }
        }

        if (array_key_exists('in_stock', $data) && $data['in_stock'] !== '' && $data['in_stock'] !== null) {
            $inStock = filter_var($data['in_stock'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($inStock !== null) {
                if ($inStock) {
                    $query->andWhere([
                        'or',
                        ['>', 'product.leftovers', 0],
                        ['>', 'product.leftovers_salvi', 0],
                        ['>', 'product.leftovers_supplier', 0],
                    ]);
                } else {
                    $query->andWhere([
                        'and',
                        ['<=', new Expression('COALESCE(product.leftovers, 0)'), 0],
                        ['<=', new Expression('COALESCE(product.leftovers_salvi, 0)'), 0],
                        ['<=', new Expression('COALESCE(product.leftovers_supplier, 0)'), 0],
                    ]);
                }
            }
        }

        if (isset($data['category_id']) && $data['category_id'] !== '' && $data['category_id'] !== null) {
            $categoryIds = $this->normalizeIntList($data['category_id']);
            if (empty($categoryIds)) {
                $query->andWhere('0 = 1');
            } else {
                $subQuery = (new Query())
                    ->select(new Expression('1'))
                    ->from(['pc' => ProductCategory::tableName()])
                    ->where('pc.product_id = product.id')
                    ->andWhere(['pc.category_id' => $categoryIds]);
                $query->andWhere(['exists', $subQuery]);
            }
        }

        if (array_key_exists('has_filters', $data) && $data['has_filters'] !== '' && $data['has_filters'] !== null) {
            $hasFilters = filter_var($data['has_filters'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($hasFilters !== null) {
                $filterSubQuery = (new Query())
                    ->select(new Expression('1'))
                    ->from(['pf_exist' => ProductFilters::tableName()])
                    ->where('pf_exist.product_id = product.id');
                $query->andWhere([$hasFilters ? 'exists' : 'not exists', $filterSubQuery]);
            }
        }

        if (!empty($data['filters']) && is_array($data['filters'])) {
            $this->applyProductPropertyFilters($query, $data['filters']);
        }

        $page = max(1, (int)($data['page'] ?? 1));
        $perPage = min(500, max(1, (int)($data['per_page'] ?? 50)));

        $total = (int)(clone $query)->count();
        $totalPages = $perPage > 0 ? (int)ceil($total / $perPage) : 0;

        $products = $query
            ->with([
                'brand',
                'unit',
                'image',
                'images',
                'productFilters.property',
                'productFilters.value',
            ])
            ->orderBy(['product.id' => SORT_ASC])
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->all();

        $categoriesByProduct = $this->loadCategoriesForProducts($products);

        $items = [];
        foreach ($products as $product) {
            $items[] = $this->serializeProduct($product, $categoriesByProduct[$product->id] ?? []);
        }

        return $this->successResponse([
            'data' => [
                'items' => $items,
                'pagination' => [
                    'total' => $total,
                    'page' => $page,
                    'per_page' => $perPage,
                    'total_pages' => $totalPages,
                ],
            ],
        ]);
    }

    /**
     * Endpoint 2: Get all filter properties from product_filter_property.
     *
     * @return array
     */
    public function actionProperties()
    {
        $data = $this->getRequestData();
        $withValues = filter_var($data['with_values'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $properties = ProductProperty::find()
            ->orderBy(['sort' => SORT_ASC, 'id' => SORT_ASC])
            ->asArray()
            ->all();

        $counts = (new Query())
            ->select(['property_id', 'cnt' => new Expression('COUNT(*)')])
            ->from(ProductPropertyValue::tableName())
            ->groupBy('property_id')
            ->indexBy('property_id')
            ->all();

        $valuesByProperty = [];
        if ($withValues) {
            $allValues = ProductPropertyValue::find()
                ->select(['id', 'property_id', 'name', 'slug', 'sort'])
                ->orderBy(['sort' => SORT_ASC, 'id' => SORT_ASC])
                ->asArray()
                ->all();
            foreach ($allValues as $val) {
                $valuesByProperty[(int)$val['property_id']][] = [
                    'id' => (int)$val['id'],
                    'name' => $val['name'],
                    'slug' => $val['slug'],
                    'sort' => (int)$val['sort'],
                ];
            }
        }

        $items = [];
        foreach ($properties as $prop) {
            $propId = (int)$prop['id'];
            $item = [
                'id' => $propId,
                'name' => $prop['name'],
                'slug' => $prop['slug'],
                'sort' => (int)$prop['sort'],
                'display_type' => $prop['display_type'] ?: ProductProperty::DISPLAY_CHECKBOX,
                'values_count' => isset($counts[$propId]) ? (int)$counts[$propId]['cnt'] : 0,
            ];
            if ($withValues) {
                $item['values'] = $valuesByProperty[$propId] ?? [];
            }
            $items[] = $item;
        }

        return $this->successResponse([
            'data' => [
                'items' => $items,
                'available_display_types' => ProductProperty::getDisplayTypes(),
            ],
        ]);
    }

    /**
     * Endpoint 3: Bulk upload/replace filters for an array of products.
     * Always replaces all filter variants for each passed product.
     *
     * @return array
     */
    public function actionUploadFilters()
    {
        $data = $this->getRequestData();
        $productsPayload = $data['products'] ?? null;

        if (!is_array($productsPayload) || empty($productsPayload)) {
            Yii::$app->response->statusCode = 422;
            return $this->failResponse([
                'message' => 'Поле "products" должно быть непустым массивом.',
            ]);
        }

        $results = [];
        $errors = [];
        $anySuccess = false;

        FilterCacheHelper::suspend();
        try {
            foreach ($productsPayload as $index => $productEntry) {
                if (!is_array($productEntry)) {
                    $errors[] = [
                        'index' => $index,
                        'message' => 'Элемент массива products должен быть объектом.',
                    ];
                    continue;
                }

                $productId = (int)($productEntry['product_id'] ?? ($productEntry['id'] ?? 0));
                if ($productId <= 0) {
                    $errors[] = [
                        'index' => $index,
                        'message' => 'Не указан корректный product_id.',
                    ];
                    continue;
                }

                $product = Product::findOne($productId);
                if (!$product) {
                    $errors[] = [
                        'index' => $index,
                        'product_id' => $productId,
                        'message' => 'Товар с указанным product_id не найден.',
                    ];
                    continue;
                }

                $propertiesInput = $productEntry['properties'] ?? ($productEntry['filters'] ?? []);
                if (!is_array($propertiesInput)) {
                    $errors[] = [
                        'index' => $index,
                        'product_id' => $productId,
                        'message' => 'Поле properties должно быть массивом.',
                    ];
                    continue;
                }

                $tx = Yii::$app->db->beginTransaction();
                try {
                    ProductFilters::deleteAll(['product_id' => $product->id]);

                    $assignedPairs = [];
                    $savedCount = 0;

                    foreach ($propertiesInput as $propItem) {
                        if (!is_array($propItem)) {
                            throw new \InvalidArgumentException('Элемент properties должен быть объектом.');
                        }

                        $property = $this->resolveOrCreateProperty($propItem);
                        $rawValues = $propItem['values'] ?? [];
                        if (!is_array($rawValues)) {
                            $rawValues = [$rawValues];
                        }

                        foreach ($rawValues as $rawValue) {
                            $valueName = $this->normalizeValueName($rawValue);
                            if ($valueName === '') {
                                continue;
                            }

                            $explicitSlug = is_array($rawValue) && isset($rawValue['slug'])
                                ? trim((string)$rawValue['slug'])
                                : '';

                            $valueModel = $this->resolveOrCreatePropertyValue($property->id, $valueName, $explicitSlug);

                            $pairKey = $property->id . ':' . $valueModel->id;
                            if (isset($assignedPairs[$pairKey])) {
                                continue;
                            }
                            $assignedPairs[$pairKey] = true;

                            $link = new ProductFilters();
                            $link->product_id = $product->id;
                            $link->property_id = $property->id;
                            $link->value_id = $valueModel->id;
                            if (!$link->save()) {
                                throw new \RuntimeException('Не удалось сохранить связь фильтра: ' . json_encode($link->errors, JSON_UNESCAPED_UNICODE));
                            }
                            $savedCount++;
                        }
                    }

                    $tx->commit();
                    $anySuccess = true;
                    $results[] = [
                        'product_id' => (int)$product->id,
                        'saved_filters_count' => $savedCount,
                    ];
                } catch (\Throwable $e) {
                    $tx->rollBack();
                    $errors[] = [
                        'index' => $index,
                        'product_id' => $productId,
                        'message' => $e->getMessage(),
                    ];
                }
            }
        } finally {
            FilterCacheHelper::resume($anySuccess);
        }

        return [
            'success' => empty($errors),
            'processed_count' => count($results),
            'failed_count' => count($errors),
            'results' => $results,
            'errors' => $errors,
        ];
    }

    /**
     * Endpoint 4: Update filter property (sort, display_type, name, slug).
     *
     * @return array
     */
    public function actionUpdateProperty()
    {
        $data = $this->getRequestData();

        $property = $this->findPropertyFromParams($data);
        if (!$property) {
            Yii::$app->response->statusCode = 404;
            return $this->failResponse([
                'message' => 'Свойство фильтра не найдено (передайте id, property_id или slug).',
            ]);
        }

        if (array_key_exists('sort', $data)) {
            if (!is_numeric($data['sort'])) {
                Yii::$app->response->statusCode = 422;
                return $this->failResponse([
                    'message' => 'Поле sort должно быть целым числом.',
                ]);
            }
            $property->sort = (int)$data['sort'];
        }

        if (array_key_exists('display_type', $data)) {
            $displayType = trim((string)$data['display_type']);
            if (!in_array($displayType, ProductProperty::getDisplayTypes(), true)) {
                Yii::$app->response->statusCode = 422;
                return $this->failResponse([
                    'message' => 'Недопустимый display_type. Допустимые: ' . implode(', ', ProductProperty::getDisplayTypes()),
                ]);
            }
            $property->display_type = $displayType;
        }

        if (array_key_exists('name', $data) && trim((string)$data['name']) !== '') {
            $property->name = trim((string)$data['name']);
        }

        if (array_key_exists('slug', $data) && trim((string)$data['slug']) !== '') {
            $newSlug = trim((string)$data['slug']);
            $duplicate = ProductProperty::find()
                ->where(['slug' => $newSlug])
                ->andWhere(['!=', 'id', $property->id])
                ->exists();
            if ($duplicate) {
                Yii::$app->response->statusCode = 422;
                return $this->failResponse([
                    'message' => 'Свойство с таким slug уже существует.',
                ]);
            }
            $property->slug = $newSlug;
        }

        if (!$property->save()) {
            Yii::$app->response->statusCode = 422;
            return $this->failResponse([
                'message' => 'Ошибка валидации свойства.',
                'errors' => $property->errors,
            ]);
        }

        $this->invalidateFilterCaches();

        return $this->successResponse([
            'data' => [
                'id' => (int)$property->id,
                'name' => $property->name,
                'slug' => $property->slug,
                'sort' => (int)$property->sort,
                'display_type' => $property->display_type,
            ],
        ]);
    }

    /**
     * Endpoint 5: Get categories and their configured / effective filter property ordering.
     *
     * @return array
     */
    public function actionCategories()
    {
        $data = $this->getRequestData();

        $query = Category::find()->alias('c');

        $includeDeleted = filter_var($data['include_deleted'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if (!$includeDeleted) {
            $query->andWhere(['c.delete' => 0]);
        }

        if (isset($data['id']) && $data['id'] !== '' && $data['id'] !== null) {
            $ids = $this->normalizeIntList($data['id']);
            $query->andWhere(empty($ids) ? '0 = 1' : ['c.id' => $ids]);
        }

        if (isset($data['parent_id']) && $data['parent_id'] !== '' && $data['parent_id'] !== null) {
            $query->andWhere(['c.parent_id' => (int)$data['parent_id']]);
        }

        if (isset($data['level']) && $data['level'] !== '' && $data['level'] !== null) {
            $query->andWhere(['c.level' => (int)$data['level']]);
        }

        $onlyWithProducts = filter_var($data['only_with_products'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($onlyWithProducts) {
            $pcSubQuery = (new Query())
                ->select(new Expression('1'))
                ->from(['pc_exist' => ProductCategory::tableName()])
                ->where('pc_exist.category_id = c.id');
            $query->andWhere(['exists', $pcSubQuery]);
        }

        $categories = $query
            ->select(['id', 'uuid', 'name', 'code', 'parent_id', 'level', 'has_child', 'full_path', 'sort', 'delete'])
            ->orderBy(['c.level' => SORT_ASC, 'c.sort' => SORT_ASC, 'c.id' => SORT_ASC])
            ->asArray()
            ->all();

        $categoryIds = array_map(function ($cat) {
            return (int)$cat['id'];
        }, $categories);

        $customByCategory = [];
        $usedByCategory = [];

        if (!empty($categoryIds)) {
            $customRows = (new Query())
                ->select([
                    'cfp.category_id',
                    'cfp.property_id',
                    'category_sort' => 'cfp.sort',
                    'cfp.is_quick',
                    'pp.name',
                    'pp.slug',
                    'global_sort' => 'pp.sort',
                    'pp.display_type',
                ])
                ->from(['cfp' => CategoryFilterProperty::tableName()])
                ->innerJoin(['pp' => ProductProperty::tableName()], 'pp.id = cfp.property_id')
                ->where(['cfp.category_id' => $categoryIds])
                ->orderBy(['cfp.category_id' => SORT_ASC, 'cfp.sort' => SORT_ASC, 'pp.sort' => SORT_ASC, 'pp.id' => SORT_ASC])
                ->all();

            foreach ($customRows as $row) {
                $cid = (int)$row['category_id'];
                $pid = (int)$row['property_id'];
                $customByCategory[$cid][$pid] = [
                    'property_id' => $pid,
                    'slug' => $row['slug'],
                    'name' => $row['name'],
                    'display_type' => $row['display_type'] ?: ProductProperty::DISPLAY_CHECKBOX,
                    'category_sort' => (int)$row['category_sort'],
                    'global_sort' => (int)$row['global_sort'],
                    'is_quick' => !empty($row['is_quick']),
                ];
            }

            $usedRows = (new Query())
                ->select([
                    'pc.category_id',
                    'pp.id AS property_id',
                    'pp.name',
                    'pp.slug',
                    'global_sort' => 'pp.sort',
                    'pp.display_type',
                ])
                ->distinct()
                ->from(['pc' => ProductCategory::tableName()])
                ->innerJoin(['pf' => ProductFilters::tableName()], 'pf.product_id = pc.product_id')
                ->innerJoin(['pp' => ProductProperty::tableName()], 'pp.id = pf.property_id')
                ->where(['pc.category_id' => $categoryIds])
                ->all();

            foreach ($usedRows as $row) {
                $cid = (int)$row['category_id'];
                $pid = (int)$row['property_id'];
                $usedByCategory[$cid][$pid] = [
                    'property_id' => $pid,
                    'slug' => $row['slug'],
                    'name' => $row['name'],
                    'display_type' => $row['display_type'] ?: ProductProperty::DISPLAY_CHECKBOX,
                    'global_sort' => (int)$row['global_sort'],
                ];
            }
        }

        $items = [];
        foreach ($categories as $cat) {
            $cid = (int)$cat['id'];
            $customMap = $customByCategory[$cid] ?? [];
            $usedMap = $usedByCategory[$cid] ?? [];

            $effectiveMap = [];
            foreach ($customMap as $pid => $propData) {
                $effectiveMap[$pid] = $propData;
                $effectiveMap[$pid]['has_custom_sort'] = true;
            }
            foreach ($usedMap as $pid => $propData) {
                if (!isset($effectiveMap[$pid])) {
                    $propData['category_sort'] = null;
                    $propData['is_quick'] = false;
                    $propData['has_custom_sort'] = false;
                    $effectiveMap[$pid] = $propData;
                }
            }

            $effectiveList = array_values($effectiveMap);
            usort($effectiveList, function ($a, $b) {
                $aHas = $a['category_sort'] !== null;
                $bHas = $b['category_sort'] !== null;
                if ($aHas !== $bHas) {
                    return $aHas ? -1 : 1;
                }
                if ($aHas && $bHas && $a['category_sort'] !== $b['category_sort']) {
                    return $a['category_sort'] <=> $b['category_sort'];
                }
                if ($a['global_sort'] !== $b['global_sort']) {
                    return $a['global_sort'] <=> $b['global_sort'];
                }
                return strcmp((string)$a['name'], (string)$b['name']);
            });

            $items[] = [
                'id' => $cid,
                'uuid' => $cat['uuid'],
                'name' => $cat['name'],
                'code' => $cat['code'],
                'parent_id' => (int)$cat['parent_id'],
                'level' => (int)$cat['level'],
                'has_child' => (int)$cat['has_child'],
                'full_path' => $cat['full_path'],
                'deleted' => (int)$cat['delete'],
                'custom_properties' => array_values($customMap),
                'effective_properties' => $effectiveList,
            ];
        }

        return $this->successResponse([
            'data' => [
                'items' => $items,
            ],
        ]);
    }

    /**
     * Endpoint 6: Set custom property sort order for a category.
     *
     * @return array
     */
    public function actionUpdateCategoryProperties()
    {
        $data = $this->getRequestData();

        $categoryId = (int)($data['category_id'] ?? 0);
        if ($categoryId <= 0) {
            Yii::$app->response->statusCode = 422;
            return $this->failResponse([
                'message' => 'Необходимо передать корректный category_id.',
            ]);
        }

        $category = Category::findOne($categoryId);
        if (!$category) {
            Yii::$app->response->statusCode = 404;
            return $this->failResponse([
                'message' => 'Раздел (категория) с указанным category_id не найден.',
            ]);
        }

        $propertiesInput = $data['properties'] ?? null;
        if (!is_array($propertiesInput)) {
            Yii::$app->response->statusCode = 422;
            return $this->failResponse([
                'message' => 'Поле properties должно быть массивом (допускается пустой массив [] для сброса).',
            ]);
        }

        $rowsToInsert = [];
        $seenPropertyIds = [];
        $autoSort = 1;

        foreach ($propertiesInput as $item) {
            if (is_numeric($item)) {
                $property = ProductProperty::findOne((int)$item);
                $sort = $autoSort++;
                $isQuick = false;
            } elseif (is_array($item)) {
                $property = $this->findPropertyFromParams($item);
                $sort = isset($item['sort']) ? (int)$item['sort'] : $autoSort++;
                $isQuick = !empty($item['is_quick']) && filter_var($item['is_quick'], FILTER_VALIDATE_BOOLEAN);
            } else {
                Yii::$app->response->statusCode = 422;
                return $this->failResponse([
                    'message' => 'Каждый элемент properties должен быть объектом {property_id|slug, sort?, is_quick?} или числовым property_id.',
                ]);
            }

            if (!$property) {
                Yii::$app->response->statusCode = 422;
                return $this->failResponse([
                    'message' => 'Одно из указанных свойств фильтра не найдено.',
                ]);
            }

            $pid = (int)$property->id;
            if (isset($seenPropertyIds[$pid])) {
                continue;
            }
            $seenPropertyIds[$pid] = true;

            $rowsToInsert[] = [
                'property' => $property,
                'sort' => $sort,
                'is_quick' => $isQuick,
            ];
        }

        FilterCacheHelper::suspend();
        $committed = false;
        $tx = Yii::$app->db->beginTransaction();
        try {
            CategoryFilterProperty::deleteAll(['category_id' => $category->id]);

            foreach ($rowsToInsert as $row) {
                $cfg = new CategoryFilterProperty();
                $cfg->category_id = $category->id;
                $cfg->property_id = $row['property']->id;
                $cfg->sort = $row['sort'];
                $cfg->is_quick = $row['is_quick'] ? 1 : 0;
                if (!$cfg->save()) {
                    throw new \RuntimeException('Ошибка сохранения порядка свойств: ' . json_encode($cfg->errors, JSON_UNESCAPED_UNICODE));
                }
            }

            $tx->commit();
            $committed = true;
        } catch (\Throwable $e) {
            $tx->rollBack();
            Yii::$app->response->statusCode = 500;
            return $this->failResponse([
                'message' => $e->getMessage(),
            ]);
        } finally {
            FilterCacheHelper::resume($committed);
        }

        usort($rowsToInsert, function ($a, $b) {
            return $a['sort'] <=> $b['sort'];
        });

        $savedList = array_map(function ($row) {
            return [
                'property_id' => (int)$row['property']->id,
                'slug' => $row['property']->slug,
                'name' => $row['property']->name,
                'display_type' => $row['property']->display_type ?: ProductProperty::DISPLAY_CHECKBOX,
                'category_sort' => (int)$row['sort'],
                'is_quick' => (bool)$row['is_quick'],
            ];
        }, $rowsToInsert);

        return $this->successResponse([
            'data' => [
                'category_id' => (int)$category->id,
                'category_name' => $category->name,
                'custom_properties' => $savedList,
            ],
        ]);
    }

    /**
     * Endpoint 7: Set quick filter properties for a category without overwriting existing property sort order.
     *
     * @return array
     */
    public function actionUpdateCategoryQuickFilters()
    {
        $data = $this->getRequestData();

        $categoryId = (int)($data['category_id'] ?? 0);
        if ($categoryId <= 0) {
            Yii::$app->response->statusCode = 422;
            return $this->failResponse([
                'message' => 'Необходимо передать корректный category_id.',
            ]);
        }

        $category = Category::findOne($categoryId);
        if (!$category) {
            Yii::$app->response->statusCode = 404;
            return $this->failResponse([
                'message' => 'Раздел (категория) с указанным category_id не найден.',
            ]);
        }

        $propertiesInput = $data['property_ids'] ?? ($data['properties'] ?? null);
        if (!is_array($propertiesInput)) {
            Yii::$app->response->statusCode = 422;
            return $this->failResponse([
                'message' => 'Поле property_ids (или properties) должно быть массивом (передайте [] для очистки быстрых фильтров).',
            ]);
        }

        $targetProperties = [];
        $seenPropertyIds = [];

        foreach ($propertiesInput as $item) {
            if (is_numeric($item)) {
                $property = ProductProperty::findOne((int)$item);
            } elseif (is_array($item)) {
                $property = $this->findPropertyFromParams($item);
            } elseif (is_string($item) && trim($item) !== '') {
                $property = $this->findPropertyByKey($item);
            } else {
                Yii::$app->response->statusCode = 422;
                return $this->failResponse([
                    'message' => 'Каждый элемент должен быть property_id, slug или объектом {property_id|id|slug}.',
                ]);
            }

            if (!$property) {
                Yii::$app->response->statusCode = 422;
                return $this->failResponse([
                    'message' => 'Одно из указанных свойств фильтра не найдено.',
                ]);
            }

            $pid = (int)$property->id;
            if (!isset($seenPropertyIds[$pid])) {
                $seenPropertyIds[$pid] = true;
                $targetProperties[] = $property;
            }
        }

        FilterCacheHelper::suspend();
        $committed = false;
        $tx = Yii::$app->db->beginTransaction();
        try {
            CategoryFilterProperty::updateAll(
                ['is_quick' => 0],
                ['category_id' => $category->id]
            );

            foreach ($targetProperties as $property) {
                $cfg = CategoryFilterProperty::find()
                    ->where([
                        'category_id' => $category->id,
                        'property_id' => $property->id,
                    ])
                    ->one();

                if (!$cfg) {
                    $cfg = new CategoryFilterProperty();
                    $cfg->category_id = $category->id;
                    $cfg->property_id = $property->id;
                    $cfg->sort = (int)$property->sort;
                }

                $cfg->is_quick = 1;
                if (!$cfg->save()) {
                    throw new \RuntimeException('Ошибка сохранения быстрого фильтра: ' . json_encode($cfg->errors, JSON_UNESCAPED_UNICODE));
                }
            }

            $tx->commit();
            $committed = true;
        } catch (\Throwable $e) {
            $tx->rollBack();
            Yii::$app->response->statusCode = 500;
            return $this->failResponse([
                'message' => $e->getMessage(),
            ]);
        } finally {
            FilterCacheHelper::resume($committed);
        }

        $quickList = array_map(function (ProductProperty $property) {
            return [
                'property_id' => (int)$property->id,
                'slug' => $property->slug,
                'name' => $property->name,
                'display_type' => $property->display_type ?: ProductProperty::DISPLAY_CHECKBOX,
                'is_quick' => true,
            ];
        }, $targetProperties);

        return $this->successResponse([
            'data' => [
                'category_id' => (int)$category->id,
                'category_name' => $category->name,
                'quick_properties' => $quickList,
            ],
        ]);
    }

    /**
     * Machine-readable JSON specification of the AI Filter API.
     *
     * @return array
     */
    public function actionDocs()
    {
        return $this->successResponse([
            'data' => [
                'title' => 'Salvi AI Filter API',
                'version' => '1.0',
                'format' => 'JSON',
                'auth' => [
                    'type' => 'static_token',
                    'headers' => [
                        'Authorization: Bearer <token>',
                        'X-Api-Token: <token>',
                        'X-API-Key: <token>',
                    ],
                ],
                'display_types' => ProductProperty::getDisplayTypes(),
                'endpoints' => [
                    [
                        'name' => 'Get products',
                        'method' => 'GET / POST',
                        'path' => '/v1/ai-filter/products',
                        'params' => [
                            'id' => 'int | int[] | comma-separated string',
                            'name' => 'string (LIKE search on product.name)',
                            'sku' => 'string | string[] (exact match)',
                            'category_id' => 'int | int[] | comma-separated string',
                            'brand_id' => 'int | int[] | comma-separated string',
                            'deleted' => '0 (active) | 1 (not available) | 2 (hidden) | int[] | comma-separated string',
                            'is_available' => 'bool (true/1 => deleted=0; false/0 => deleted!=0)',
                            'is_visible' => 'bool (true/1 => deleted!=2; false/0 => deleted=2)',
                            'in_stock' => 'bool (true/1 => leftovers>0 or leftovers_salvi>0 or leftovers_supplier>0; false/0 => all<=0)',
                            'has_filters' => 'bool (true/1 or false/0)',
                            'filters' => 'object map {property_id|slug|name: string|string[]} or array of {property_id|slug|property, values|value|value_ids}',
                            'page' => 'int (default 1)',
                            'per_page' => 'int (default 50, max 500)',
                        ],
                    ],
                    [
                        'name' => 'Get all filter properties',
                        'method' => 'GET',
                        'path' => '/v1/ai-filter/properties',
                        'params' => [
                            'with_values' => 'bool (0|1, include values[] list)',
                        ],
                    ],
                    [
                        'name' => 'Upload/replace filters for products',
                        'method' => 'POST',
                        'path' => '/v1/ai-filter/upload-filters',
                        'notes' => 'Always pass the full list of properties/values per product; old product_filters rows for each passed product are replaced.',
                        'body' => [
                            'products' => [
                                [
                                    'product_id' => 'int (alias: id)',
                                    'properties' => [
                                        'alias: filters',
                                        [
                                            'property_id' => 'optional int (must exist if provided)',
                                            'name' => 'string (alias: attr; creates property if missing when property_id not given)',
                                            'slug' => 'optional string',
                                            'values' => [
                                                'array of string | string[] (joined by ", ") | {name|value, slug?}',
                                                ['лимон', 'малина'],
                                                'лимон-малина',
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    [
                        'name' => 'Update filter property',
                        'method' => 'POST / PUT / PATCH',
                        'path' => '/v1/ai-filter/update-property',
                        'notes' => 'Identify property by id, property_id, or slug; invalidates catalog filter caches automatically.',
                        'body' => [
                            'id' => 'int (or property_id / slug)',
                            'sort' => 'optional int',
                            'display_type' => 'optional: ' . implode(' | ', ProductProperty::getDisplayTypes()),
                            'name' => 'optional string',
                            'slug' => 'optional unique string',
                        ],
                    ],
                    [
                        'name' => 'Get categories and their filter property order',
                        'method' => 'GET',
                        'path' => '/v1/ai-filter/categories',
                        'params' => [
                            'id' => 'int | int[] | comma-separated string',
                            'parent_id' => 'int',
                            'level' => 'int',
                            'only_with_products' => 'bool (0|1)',
                            'include_deleted' => 'bool (0|1)',
                        ],
                    ],
                    [
                        'name' => 'Set category filter property sort order and quick flags',
                        'method' => 'POST / PUT / PATCH',
                        'path' => '/v1/ai-filter/update-category-properties',
                        'notes' => 'Replaces custom property order/quick flags for category_id and invalidates catalog caches automatically.',
                        'body' => [
                            'category_id' => 'required int',
                            'properties' => [
                                'array of {property_id|id, sort?, is_quick?} | {slug, sort?, is_quick?} | int property_id (auto sort 1..N, is_quick=false); [] resets to global sort',
                                ['property_id' => 2, 'sort' => 1, 'is_quick' => false],
                                ['slug' => 'vkus', 'sort' => 2, 'is_quick' => true],
                            ],
                        ],
                    ],
                    [
                        'name' => 'Set quick filters for a category without changing sort order',
                        'method' => 'POST / PUT / PATCH',
                        'path' => '/v1/ai-filter/update-category-quick-filters',
                        'notes' => 'Sets is_quick=1 on specified properties for category_id (and 0 on others) without overwriting existing category_sort.',
                        'body' => [
                            'category_id' => 'required int',
                            'property_ids' => 'array (alias: properties) of int property_id | string slug | {property_id|id|slug}; [] clears quick filters',
                        ],
                    ],
                    [
                        'name' => 'Clear filter and catalog caches',
                        'method' => 'POST',
                        'path' => '/v1/ai-filter/clear-cache',
                    ],
                ],
            ],
        ]);
    }

    /**
     * Explicit endpoint to flush filter and catalog caches.
     *
     * @return array
     */
    public function actionClearCache()
    {
        $this->invalidateFilterCaches();

        return $this->successResponse([
            'message' => 'Кэш фильтров и каталога сброшен.',
        ]);
    }

    /**
     * Extract static API token from request headers.
     *
     * @return string
     */
    private function extractApiToken()
    {
        $headers = Yii::$app->request->headers;

        $authHeader = (string)$headers->get('Authorization', '');
        if ($authHeader !== '' && preg_match('/^\s*Bearer\s+(.+)\s*$/i', $authHeader, $matches)) {
            return trim($matches[1]);
        }

        $xToken = trim((string)$headers->get('X-Api-Token', ''));
        if ($xToken !== '') {
            return $xToken;
        }

        return trim((string)$headers->get('X-API-Key', ''));
    }

    /**
     * Merge query parameters and JSON/POST body parameters.
     *
     * @return array
     */
    private function getRequestData()
    {
        $get = Yii::$app->request->get();
        $body = Yii::$app->request->getBodyParams();
        if (!is_array($body) || empty($body)) {
            $raw = Yii::$app->request->getRawBody();
            if ($raw !== '' && $raw !== false) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $body = $decoded;
                }
            }
        }
        if (!is_array($body)) {
            $body = [];
        }

        return array_merge($get, $body);
    }

    /**
     * Normalize scalar, comma-separated string, or array into unique positive integers.
     *
     * @param mixed $raw
     * @return int[]
     */
    private function normalizeIntList($raw)
    {
        if (is_array($raw)) {
            $items = $raw;
        } else {
            $items = explode(',', (string)$raw);
        }

        $result = [];
        foreach ($items as $item) {
            $trimmed = trim((string)$item);
            if ($trimmed === '' || !is_numeric($trimmed)) {
                continue;
            }
            $result[] = (int)$trimmed;
        }

        return array_values(array_unique($result));
    }

    /**
     * Apply filter property conditions onto product query.
     *
     * @param \yii\db\ActiveQuery $query
     * @param array $filters
     * @return void
     */
    private function applyProductPropertyFilters($query, array $filters)
    {
        $normalized = [];

        foreach ($filters as $key => $entry) {
            if (is_array($entry) && (isset($entry['property']) || isset($entry['property_id']) || isset($entry['slug']))) {
                $propKey = $entry['property_id'] ?? ($entry['slug'] ?? ($entry['property'] ?? null));
                $byIdsOnly = isset($entry['value_ids']);
                $rawVals = $entry['value_ids'] ?? ($entry['values'] ?? ($entry['value'] ?? []));
                $normalized[] = [
                    'property_key' => $propKey,
                    'values' => is_array($rawVals) ? $rawVals : [$rawVals],
                    'by_ids_only' => $byIdsOnly,
                ];
            } else {
                $rawVals = is_array($entry) ? $entry : explode(',', (string)$entry);
                $normalized[] = [
                    'property_key' => $key,
                    'values' => $rawVals,
                    'by_ids_only' => false,
                ];
            }
        }

        $aliasIdx = 0;
        foreach ($normalized as $condition) {
            $property = $this->findPropertyByKey($condition['property_key']);
            if (!$property) {
                $query->andWhere('0 = 1');
                return;
            }

            $valueIds = $this->resolveValueIds(
                (int)$property->id,
                $condition['values'],
                $condition['by_ids_only']
            );

            if (empty($valueIds)) {
                $query->andWhere('0 = 1');
                return;
            }

            $alias = 'ai_pf_' . $aliasIdx++;
            $query->innerJoin(
                ProductFilters::tableName() . ' ' . $alias,
                $alias . '.product_id = product.id'
            );
            $query->andWhere([$alias . '.property_id' => $property->id]);
            $query->andWhere([$alias . '.value_id' => $valueIds]);
        }

        if ($aliasIdx > 0) {
            $query->groupBy('product.id');
        }
    }

    /**
     * Find ProductProperty by id, slug, or name.
     *
     * @param mixed $key
     * @return ProductProperty|null
     */
    private function findPropertyByKey($key)
    {
        if ($key === null || $key === '') {
            return null;
        }

        if (is_numeric($key)) {
            $byId = ProductProperty::findOne((int)$key);
            if ($byId) {
                return $byId;
            }
        }

        $strKey = trim((string)$key);
        if ($strKey === '') {
            return null;
        }

        $bySlug = ProductProperty::find()->where(['slug' => $strKey])->one();
        if ($bySlug) {
            return $bySlug;
        }

        $byName = ProductProperty::find()->where(['name' => $strKey])->one();
        if ($byName) {
            return $byName;
        }

        $slugified = Inflector::slug($strKey);
        if ($slugified !== '') {
            return ProductProperty::find()->where(['slug' => $slugified])->one();
        }

        return null;
    }

    /**
     * Resolve value IDs for a given property from names, slugs, or IDs.
     *
     * @param int $propertyId
     * @param array $rawValues
     * @param bool $byIdsOnly
     * @return int[]
     */
    private function resolveValueIds($propertyId, array $rawValues, $byIdsOnly = false)
    {
        $strings = [];
        $slugs = [];
        $ints = [];

        foreach ($rawValues as $val) {
            $trimmed = trim((string)$val);
            if ($trimmed === '') {
                continue;
            }
            if (is_numeric($trimmed)) {
                $ints[] = (int)$trimmed;
            }
            $strings[] = $trimmed;
            $slug = Inflector::slug(str_replace(',', '-', $trimmed));
            if ($slug !== '') {
                $slugs[] = $slug;
            }
        }

        if ($byIdsOnly) {
            if (empty($ints)) {
                return [];
            }
            return array_map('intval', ProductPropertyValue::find()
                ->select('id')
                ->where(['property_id' => $propertyId, 'id' => $ints])
                ->column());
        }

        if (empty($strings)) {
            return [];
        }

        $matched = ProductPropertyValue::find()
            ->select('id')
            ->where(['property_id' => $propertyId])
            ->andWhere([
                'or',
                ['name' => $strings],
                ['slug' => array_values(array_unique(array_merge($strings, $slugs)))],
            ])
            ->column();

        if (empty($matched) && !empty($ints)) {
            $matched = ProductPropertyValue::find()
                ->select('id')
                ->where(['property_id' => $propertyId, 'id' => $ints])
                ->column();
        }

        return array_values(array_unique(array_map('intval', $matched)));
    }

    /**
     * Locate property from request payload using id, property_id, or slug.
     *
     * @param array $params
     * @return ProductProperty|null
     */
    private function findPropertyFromParams(array $params)
    {
        $id = $params['property_id'] ?? ($params['id'] ?? null);
        if ($id !== null && $id !== '' && is_numeric($id)) {
            return ProductProperty::findOne((int)$id);
        }

        if (!empty($params['slug'])) {
            return ProductProperty::find()->where(['slug' => trim((string)$params['slug'])])->one();
        }

        return null;
    }

    /**
     * Resolve existing ProductProperty or create a new one.
     *
     * @param array $propItem
     * @return ProductProperty
     */
    private function resolveOrCreateProperty(array $propItem)
    {
        if (!empty($propItem['property_id'])) {
            $property = ProductProperty::findOne((int)$propItem['property_id']);
            if (!$property) {
                throw new \InvalidArgumentException('Свойство с property_id=' . (int)$propItem['property_id'] . ' не найдено.');
            }
            return $property;
        }

        $name = trim((string)($propItem['name'] ?? ($propItem['attr'] ?? '')));
        $slug = trim((string)($propItem['slug'] ?? ''));

        if ($slug === '' && $name !== '') {
            $slug = Inflector::slug($name);
            if ($slug === '') {
                $slug = 'prop-' . substr(md5($name), 0, 12);
            }
        }

        if ($slug !== '') {
            $property = ProductProperty::find()->where(['slug' => $slug])->one();
            if ($property) {
                return $property;
            }
        }

        if ($name !== '') {
            $property = ProductProperty::find()->where(['name' => $name])->one();
            if ($property) {
                return $property;
            }
        }

        if ($name === '') {
            throw new \InvalidArgumentException('Для создания свойства необходимо передать property_id, slug или name.');
        }

        $maxSort = (int)ProductProperty::find()->max('sort');
        $property = new ProductProperty();
        $property->name = $name;
        $property->slug = $slug;
        $property->sort = $maxSort + 1;
        $property->display_type = ProductProperty::DISPLAY_CHECKBOX;

        if (!$property->save()) {
            throw new \RuntimeException('Не удалось создать свойство "' . $name . '": ' . json_encode($property->errors, JSON_UNESCAPED_UNICODE));
        }

        return $property;
    }

    /**
     * Normalize a value item (string, nested string array, or object) into a value name string.
     *
     * @param mixed $rawValue
     * @return string
     */
    private function normalizeValueName($rawValue)
    {
        if (is_array($rawValue)) {
            if (isset($rawValue['name']) || isset($rawValue['value'])) {
                return trim((string)($rawValue['name'] ?? $rawValue['value']));
            }

            $parts = [];
            foreach ($rawValue as $part) {
                if (is_scalar($part)) {
                    $trimmed = trim((string)$part);
                    if ($trimmed !== '') {
                        $parts[] = $trimmed;
                    }
                }
            }

            return implode(', ', $parts);
        }

        if (is_scalar($rawValue)) {
            return trim((string)$rawValue);
        }

        return '';
    }

    /**
     * Resolve existing ProductPropertyValue or create a new one under the property.
     *
     * @param int $propertyId
     * @param string $valueName
     * @param string $explicitSlug
     * @return ProductPropertyValue
     */
    private function resolveOrCreatePropertyValue($propertyId, $valueName, $explicitSlug = '')
    {
        $valueSlug = $explicitSlug !== ''
            ? $explicitSlug
            : Inflector::slug(str_replace(',', '-', $valueName));

        if ($valueSlug === '') {
            $valueSlug = 'val-' . substr(md5($valueName), 0, 12);
        }

        $existing = ProductPropertyValue::find()
            ->where(['property_id' => $propertyId, 'slug' => $valueSlug])
            ->one();

        if ($existing) {
            return $existing;
        }

        $existingByName = ProductPropertyValue::find()
            ->where(['property_id' => $propertyId, 'name' => $valueName])
            ->one();

        if ($existingByName) {
            return $existingByName;
        }

        $maxSort = (int)ProductPropertyValue::find()
            ->where(['property_id' => $propertyId])
            ->max('sort');

        $valueModel = new ProductPropertyValue();
        $valueModel->property_id = $propertyId;
        $valueModel->name = $valueName;
        $valueModel->slug = $valueSlug;
        $valueModel->sort = $maxSort + 1;

        if (!$valueModel->save()) {
            throw new \RuntimeException('Не удалось создать значение "' . $valueName . '": ' . json_encode($valueModel->errors, JSON_UNESCAPED_UNICODE));
        }

        return $valueModel;
    }

    /**
     * Batch-load category metadata for serialized products.
     *
     * @param Product[] $products
     * @return array
     */
    private function loadCategoriesForProducts(array $products)
    {
        if (empty($products)) {
            return [];
        }

        $productIds = array_map(function ($p) {
            return (int)$p->id;
        }, $products);

        $rows = (new Query())
            ->select([
                'pc.product_id',
                'pc.category_id',
                'pc.is_main',
                'c.name',
                'c.code',
                'c.level',
            ])
            ->from(['pc' => ProductCategory::tableName()])
            ->innerJoin(['c' => Category::tableName()], 'c.id = pc.category_id')
            ->where(['pc.product_id' => $productIds])
            ->orderBy(['pc.is_main' => SORT_DESC, 'c.level' => SORT_DESC])
            ->all();

        $result = [];
        foreach ($rows as $row) {
            $pid = (int)$row['product_id'];
            $result[$pid][] = [
                'id' => (int)$row['category_id'],
                'name' => $row['name'],
                'code' => $row['code'],
                'level' => (int)$row['level'],
                'is_main' => (int)$row['is_main'],
            ];
        }

        return $result;
    }

    /**
     * Serialize a Product model with its current grouped filters.
     *
     * @param Product $product
     * @param array $categories
     * @return array
     */
    private function serializeProduct(Product $product, array $categories)
    {
        $groupedFilters = [];
        foreach ($product->productFilters as $pf) {
            if (!$pf->property || !$pf->value) {
                continue;
            }
            $pid = (int)$pf->property_id;
            if (!isset($groupedFilters[$pid])) {
                $groupedFilters[$pid] = [
                    'property_id' => $pid,
                    'property_slug' => $pf->property->slug,
                    'property_name' => $pf->property->name,
                    'display_type' => $pf->property->display_type ?: ProductProperty::DISPLAY_CHECKBOX,
                    'values' => [],
                ];
            }
            $groupedFilters[$pid]['values'][] = [
                'value_id' => (int)$pf->value_id,
                'value_slug' => $pf->value->slug,
                'value_name' => $pf->value->name,
            ];
        }

        $categoryIds = [];
        $mainCategoryId = null;
        foreach ($categories as $cat) {
            $categoryIds[] = $cat['id'];
            if ($cat['is_main'] === 1 && $mainCategoryId === null) {
                $mainCategoryId = $cat['id'];
            }
        }

        $images = [];
        foreach ($product->images as $photo) {
            $url = $this->buildProductImageUrl($photo->name);
            if ($url !== null) {
                $images[] = $url;
            }
        }

        $imageUrl = $product->image ? $this->buildProductImageUrl($product->image->name) : null;
        if ($imageUrl === null && !empty($images)) {
            $imageUrl = $images[0];
        }

        $leftovers = $product->leftovers !== null ? (int)$product->leftovers : 0;
        $leftoversSalvi = $product->leftovers_salvi !== null ? (int)$product->leftovers_salvi : 0;
        $leftoversSupplier = $product->leftovers_supplier !== null ? (int)$product->leftovers_supplier : 0;
        $inStock = $leftovers > 0 || $leftoversSalvi > 0 || $leftoversSupplier > 0;

        return [
            'id' => (int)$product->id,
            'uuid' => $product->uuid,
            'sku' => $product->sku,
            'uktzed' => $product->uktzed,
            'name' => $product->name,
            'description' => $product->description,
            'image_url' => $imageUrl,
            'images' => $images,
            'buy_price' => (float)$product->buy_price,
            'discount_price' => (float)$product->discount_price,
            'brand_id' => $product->brand_id !== null ? (int)$product->brand_id : null,
            'brand_name' => $product->brand ? $product->brand->name : null,
            'unit_id' => $product->unit_id !== null ? (int)$product->unit_id : null,
            'unit_name' => $product->unit ? $product->unit->name : null,
            'deleted' => (int)$product->deleted,
            'is_available' => (int)$product->deleted === Product::STATUS_ACTIVE,
            'is_visible' => (int)$product->deleted !== Product::STATUS_HIDDEN,
            'in_stock' => $inStock,
            'leftovers' => $leftovers,
            'leftovers_salvi' => $leftoversSalvi,
            'leftovers_supplier' => $leftoversSupplier,
            'multiplicity' => $product->multiplicity !== null ? (float)$product->multiplicity : null,
            'strict_multiplicity' => (int)$product->strict_multiplicity,
            'sort' => $product->sort !== null ? (int)$product->sort : null,
            'main_category_id' => $mainCategoryId,
            'category_ids' => $categoryIds,
            'categories' => $categories,
            'filters' => array_values($groupedFilters),
        ];
    }

    /**
     * Build absolute URL for a product photo file name.
     *
     * @param string|null $fileName
     * @return string|null
     */
    private function buildProductImageUrl($fileName)
    {
        $fileName = trim((string)$fileName);
        if ($fileName === '') {
            return null;
        }

        $path = Yii::$app->urlManager->createAbsoluteUrl(['/product/' . $fileName]);
        return str_replace('sapi', 'api', $path);
    }

    /**
     * Clear filter and catalog page caches after filter mutations.
     *
     * @return void
     */
    private function invalidateFilterCaches()
    {
        FilterCacheHelper::invalidate();
    }
}
