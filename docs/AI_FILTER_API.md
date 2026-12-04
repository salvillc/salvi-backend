# Salvi AI Filter API Documentation

Документация для ИИ-агента по управлению фильтрами каталога, свойствами и порядком их отображения в разделах.

---

## Общие правила

- **Base URL:** `https://api.salvi.ua/v1/ai-filter` (или ваш домен API + `/v1/ai-filter`)
- **Формат обмена:** `JSON` (`Content-Type: application/json`, `Accept: application/json`)
- **Авторизация:** статический API-токен (настраивается в `api/config/params.php` / `api/config/params-local.php` -> `aiFilterApiToken` или переменная окружения `AI_FILTER_API_TOKEN`).  
  Передавайте токен в одном из HTTP-заголовков:
  - `Authorization: Bearer <TOKEN>`
  - `X-Api-Token: <TOKEN>`
  - `X-API-Key: <TOKEN>`
- **Стандарт ответа:**
  - Успех: `{"success": true, "data": ...}`
  - Ошибка: `{"success": false, "message": "..."}` (HTTP `401`, `404`, `422`, `500`)

---

## Допустимые типы отображения (`display_type`)

Используются в эндпоинтах свойств фильтра (`properties`, `update-property`):

| Значение | Описание |
|---|---|
| `checkbox` | Чекбоксы (множественный выбор, при >8 значений включается поиск в группе) |
| `radio-button` | Радио-кнопки (одиночный выбор + пункт «Усі») |
| `tile` | Плитки/чипсы (удобно для объёмов, веса, фасовки: `200 мл`, `1 л`) |
| `slider` | Ползунок диапазона «від — до» для числовых значений |
| `number-range` | Два числовых поля ввода «від — до» |
| `toggle` | Переключатель (switch) для булевых / односложных опций |
| `select` | Выпадающий список `<select>` |

---

## Эндпоинты

### 1. Получение товаров с фильтрацией

`GET /v1/ai-filter/products` или `POST /v1/ai-filter/products`

Возвращает список товаров с пагинацией и их текущими фильтрами. Параметры можно передавать в query string (для `GET`) или в JSON-теле (для `POST`).

#### Параметры фильтрации и пагинации

Возвращаются только небуферные товары (`is_buffer = 0`), отсортированные по `product.id ASC`.
В `GET`-запросах списочные числовые параметры (`id`, `category_id`, `brand_id`, `deleted`) можно передавать и через запятую (например `?category_id=45,46`).

| Параметр | Тип | Описание |
|---|---|---|
| `id` | `int \| int[] \| string` | ID товара, массив ID или строка через запятую |
| `name` | `string` | Поиск по подстроке в `product.name` (`LIKE`) |
| `sku` | `string \| string[]` | Точный поиск по артикулу (или массив артикулов) |
| `category_id` | `int \| int[] \| string` | ID раздела (категории), массив ID или строка через запятую |
| `brand_id` | `int \| int[] \| string` | ID бренда, массив ID или строка через запятую |
| `deleted` | `int \| int[] \| string` | Статус товара: `0` — активен, `1` — нет в наличии, `2` — скрыт |
| `is_available` | `bool \| 0 \| 1` | Фильтр по доступности: `true`/`1` — только активные (`deleted = 0`), `false`/`0` — недоступные/скрытые (`deleted != 0`) |
| `is_visible` | `bool \| 0 \| 1` | Фильтр по видимости в каталоге: `true`/`1` — не скрытые (`deleted != 2`), `false`/`0` — только скрытые (`deleted = 2`) |
| `in_stock` | `bool \| 0 \| 1` | Фильтр по наличию остатков: `true`/`1` — хотя бы один остаток > 0 (`leftovers > 0` или `leftovers_salvi > 0` или `leftovers_supplier > 0`), `false`/`0` — все остатки `<= 0` |
| `has_filters` | `bool \| 0 \| 1` | `true`/`1` — только товары с заполненными фильтрами; `false`/`0` — только без фильтров |
| `filters` | `object \| array` | Фильтрация по свойствам фильтра и их вариантам (см. форматы ниже) |
| `page` | `int` | Номер страницы (начиная с `1`, по умолчанию `1`) |
| `per_page` | `int` | Количество товаров на странице (по умолчанию `50`, максимум `500`) |

**Форматы `filters`:**
1. Объект `{ "<property_slug | property_name | property_id>": "<value>" | ["<val1>", "<val2>"] }`:
   - Ключ ищется по `id` (если число), `slug` или `name` свойства.
   - Значения ищутся по `name` или `slug` варианта (с fallback на `id`, если значение числовое).
   ```json
   {
     "filters": {
       "vkus": ["малиновый", "лимон-малина"],
       "brand": "Lovare"
     }
   }
   ```
2. Массив объектов:
   - Свойство можно задать ключом `property_id`, `slug` или `property` (ID, slug или название).
   - Значения можно задать ключом `values` / `value` (поиск по `name` / `slug`, fallback на `id`) или `value_ids` (строгий поиск только по `product_filter_value.id`).
   ```json
   {
     "filters": [
       { "property": "Вкус", "values": ["малиновый"] },
       { "property_id": 3, "value_ids": [12, 15] }
     ]
   }
   ```
   Логика: внутри одного свойства — **ИЛИ** (`IN`), между разными свойствами — **И** (`AND`). Если указанное свойство или ни одно из его значений не найдены в БД, возвращается пустая выборка (`items: []`).

#### Пример запроса

```json
POST /v1/ai-filter/products
{
  "category_id": 45,
  "is_available": true,
  "in_stock": true,
  "has_filters": true,
  "filters": {
    "Вкус": ["малиновый"]
  },
  "page": 1,
  "per_page": 20
}
```

#### Пример ответа

```json
{
  "success": true,
  "data": {
    "items": [
      {
        "id": 676,
        "uuid": "...",
        "sku": "TEA-676",
        "uktzed": "0902300000",
        "name": "Чай чёрный Lovare Малина и Лимон",
        "description": "...",
        "image_url": "https://api.salvi.ua/product/tea-676.jpg",
        "images": [
          "https://api.salvi.ua/product/tea-676.jpg",
          "https://api.salvi.ua/product/tea-676-2.jpg"
        ],
        "buy_price": 85.5,
        "discount_price": 0,
        "brand_id": 14,
        "brand_name": "Lovare",
        "unit_id": 1,
        "unit_name": "уп",
        "deleted": 0,
        "is_available": true,
        "is_visible": true,
        "in_stock": true,
        "leftovers": 999,
        "leftovers_salvi": 15,
        "leftovers_supplier": 50,
        "multiplicity": 1,
        "strict_multiplicity": 0,
        "sort": 100,
        "main_category_id": 45,
        "category_ids": [10, 45],
        "categories": [
          { "id": 45, "name": "Чай", "code": "chay", "level": 3, "is_main": 1 }
        ],
        "filters": [
          {
            "property_id": 1,
            "property_slug": "vkus",
            "property_name": "Вкус",
            "display_type": "checkbox",
            "values": [
              { "value_id": 101, "value_slug": "limon-malina", "value_name": "лимон, малина" },
              { "value_id": 102, "value_slug": "limon-malina-2", "value_name": "лимон-малина" }
            ]
          }
        ]
      }
    ],
    "pagination": {
      "total": 1,
      "page": 1,
      "per_page": 20,
      "total_pages": 1
    }
  }
}
```

---

### 2. Получение всех свойств фильтра (`product_filter_property`)

`GET /v1/ai-filter/properties`

Возвращает все свойства из `product_filter_property`, отсортированные по `sort ASC, id ASC`, а также список допустимых `available_display_types`.

#### Параметры (query string)

| Параметр | Тип | Описание |
|---|---|---|
| `with_values` | `0 \| 1 \| bool` | Если `1`/`true`, к каждому свойству добавляется массив всех его вариантов `values` (`id`, `name`, `slug`, `sort`) |

#### Пример ответа

```json
{
  "success": true,
  "data": {
    "items": [
      {
        "id": 1,
        "name": "Вкус",
        "slug": "vkus",
        "sort": 5,
        "display_type": "checkbox",
        "values_count": 24
      },
      {
        "id": 2,
        "name": "Об’єм",
        "slug": "obem",
        "sort": 10,
        "display_type": "tile",
        "values_count": 8
      }
    ],
    "available_display_types": [
      "checkbox",
      "radio-button",
      "tile",
      "slider",
      "number-range",
      "toggle",
      "select"
    ]
  }
}
```

---

### 3. Массовая загрузка фильтров для товаров

`POST /v1/ai-filter/upload-filters`

> **Важно:** Для каждого переданного товара **всегда передавайте полный список его свойств и значений**. Перед записью все старые связи в `product_filters` для этого товара полностью очищаются. Если передать `"properties": []`, все фильтры этого товара будут удалены.

#### Правила формата запроса

- Товар указывается через `product_id` (также принимается алиас `id`).
- Список свойств передаётся в `properties` (также принимается алиас `filters`).
- **Как определяется свойство** внутри элемента `properties`:
  - Если передан `property_id` — свойство ищется строго по `id` (если не найдено, товар попадает в `errors[]`, его старые фильтры откатываются транзакцией).
  - Если `property_id` не передан — поиск идёт по `slug`, затем по `name` (принимается также алиас `attr`). Если свойство не найдено и указан `name`, создаётся новое свойство с `display_type = "checkbox"` и следующим `sort`.
- **Как передаются варианты (`values`)**:
  - Строкой (или массивом строк): `["лимон, малина", "лимон-малина"]`.
  - Вложенным массивом строк: `[["лимон", "малина"], "лимон-малина"]` — элементы вложенного массива объединяются через `", "` в одно значение `"лимон, малина"`.
  - Объектом: `{"name": "лимон, малина", "slug": "limon-malina"}` (принимается также `"value"` вместо `"name"`, `slug` опционален).
  - Повторяющиеся пары `(property_id, value_id)` в рамках одного товара автоматически дедуплицируются.
  - Отсутствующие варианты создаются в `product_filter_value` автоматически.
- **Обработка ошибок по товарам:** каждый товар обрабатывается в отдельной транзакции; успешные попадают в `results[]`, ошибочные — в `errors[]`. Поле `success` равно `true`, только если `failed_count === 0`. Кэш фильтров сбрасывается автоматически, если успешно обновлён хотя бы один товар.

#### Пример запроса

```json
POST /v1/ai-filter/upload-filters
{
  "products": [
    {
      "product_id": 676,
      "properties": [
        {
          "property_id": 1,
          "name": "Вкус",
          "values": [
            ["лимон", "малина"],
            "лимон-малина"
          ]
        },
        {
          "name": "Вес",
          "values": ["100 г"]
        }
      ]
    }
  ]
}
```

#### Пример ответа

```json
{
  "success": true,
  "processed_count": 1,
  "failed_count": 0,
  "results": [
    {
      "product_id": 676,
      "saved_filters_count": 3
    }
  ],
  "errors": []
}
```

---

### 4. Обновление свойства фильтра

`POST /v1/ai-filter/update-property` (также поддерживаются `PUT`, `PATCH`)

Позволяет обновить глобальную сортировку (`sort`), тип отображения (`display_type`), название (`name`) или код (`slug`). После сохранения кэш фильтров и каталога сбрасывается автоматически.

#### Параметры тела запроса

| Параметр | Обязательность | Тип | Описание |
|---|---|---|---|
| `id` / `property_id` / `slug` | Обязателен (один из них) | `int \| string` | Идентификатор свойства (поиск по `id`, `property_id` или `slug`; если не найдено — HTTP `404`) |
| `sort` | Опционально | `int` | Общая сортировка свойства |
| `display_type` | Опционально | `string` | Один из допустимых типов: `checkbox`, `radio-button`, `tile`, `slider`, `number-range`, `toggle`, `select` |
| `name` | Опционально | `string` | Новое название свойства (непустая строка) |
| `slug` | Опционально | `string` | Новый уникальный slug (при совпадении с другим свойством — HTTP `422`) |

#### Пример запроса

```json
POST /v1/ai-filter/update-property
{
  "id": 1,
  "sort": 5,
  "display_type": "checkbox"
}
```

#### Пример ответа

```json
{
  "success": true,
  "data": {
    "id": 1,
    "name": "Вкус",
    "slug": "vkus",
    "sort": 5,
    "display_type": "checkbox"
  }
}
```

---

### 5. Получение разделов (категорий) и порядка их свойств

`GET /v1/ai-filter/categories`

Возвращает разделы из `category` вместе с:
- `custom_properties` — свойства, для которых у этого раздела явно задан свой порядок (в таблице `category_filter_property`);
- `effective_properties` — все свойства, присутствующие на товарах этого раздела, уже отсортированные в том порядке, в котором они реально отображаются в каталоге (сначала заданные в `custom_properties` по `category_sort`, затем остальные по `global_sort`).

#### Параметры (query string)

Разделы сортируются по `level ASC, sort ASC, id ASC`. По умолчанию скрытые/удалённые разделы (`delete = 1`) исключаются.

| Параметр | Тип | Описание |
|---|---|---|
| `id` | `int \| int[] \| string` | ID раздела, массив ID или строка через запятую |
| `parent_id` | `int` | Фильтр по родительскому разделу |
| `level` | `int` | Уровень вложенности (`1`, `2`, `3`) |
| `only_with_products` | `0 \| 1 \| bool` | Если `1`/`true`, вернуть только разделы, к которым привязаны товары |
| `include_deleted` | `0 \| 1 \| bool` | Если `1`/`true`, включать скрытые/удалённые разделы (`delete = 1`) |

#### Пример ответа

```json
{
  "success": true,
  "data": {
    "items": [
      {
        "id": 45,
        "uuid": "...",
        "name": "Чай",
        "code": "chay",
        "parent_id": 10,
        "level": 3,
        "has_child": 0,
        "full_path": "/napoyi/chay",
        "deleted": 0,
        "custom_properties": [
          {
            "property_id": 2,
            "slug": "brand",
            "name": "Бренд",
            "display_type": "checkbox",
            "category_sort": 1,
            "global_sort": 20,
            "is_quick": false
          },
          {
            "property_id": 1,
            "slug": "vkus",
            "name": "Вкус",
            "display_type": "checkbox",
            "category_sort": 2,
            "global_sort": 5,
            "is_quick": true
          }
        ],
        "effective_properties": [
          {
            "property_id": 2,
            "slug": "brand",
            "name": "Бренд",
            "display_type": "checkbox",
            "category_sort": 1,
            "global_sort": 20,
            "is_quick": false,
            "has_custom_sort": true
          },
          {
            "property_id": 1,
            "slug": "vkus",
            "name": "Вкус",
            "display_type": "checkbox",
            "category_sort": 2,
            "global_sort": 5,
            "is_quick": true,
            "has_custom_sort": true
          }
        ]
      }
    ]
  }
}
```

---

### 6. Задание порядка свойств для конкретного раздела

`POST /v1/ai-filter/update-category-properties` (также поддерживаются `PUT`, `PATCH`)

Задаёт собственный порядок свойств только для указанного `category_id` (перезаписывает настройки раздела).  
Если передать `"properties": []`, индивидуальный порядок для раздела сбрасывается и используется глобальный `product_filter_property.sort`.

#### Параметры тела запроса

| Параметр | Обязательность | Тип | Описание |
|---|---|---|---|
| `category_id` | Обязателен | `int` | ID раздела из таблицы `category` (если не найден — HTTP `404`) |
| `properties` | Обязателен | `array` | Массив настроек порядка свойств (`[]` сбрасывает индивидуальный порядок раздела) |

#### Формат элементов `properties`

Каждый элемент массива `properties` можно передать одним из способов (дубликаты одного `property_id` игнорируются, сохраняется первое вхождение):
- Объект по ID: `{ "property_id": 2, "sort": 1, "is_quick": true }` (также принимается `id` вместо `property_id`; `is_quick` опционален, по умолчанию `false`)
- Объект по slug: `{ "slug": "ves", "sort": 3, "is_quick": false }` (если `sort` не указан — подставится автоматически по порядку в массиве: `1, 2, 3...`)
- Просто число `property_id`: `[2, 1, 4]` — порядок задастся автоматически как `1, 2, 3`, `is_quick = false`

После сохранения кэш фильтров и каталога сбрасывается автоматически.

#### Пример запроса

```json
POST /v1/ai-filter/update-category-properties
{
  "category_id": 45,
  "properties": [
    { "property_id": 2, "sort": 1, "is_quick": false },
    { "property_id": 1, "sort": 2, "is_quick": true },
    { "slug": "ves", "sort": 3, "is_quick": false }
  ]
}
```

#### Пример ответа

```json
{
  "success": true,
  "data": {
    "category_id": 45,
    "category_name": "Чай",
    "custom_properties": [
      {
        "property_id": 2,
        "slug": "brand",
        "name": "Бренд",
        "display_type": "checkbox",
        "category_sort": 1,
        "is_quick": false
      },
      {
        "property_id": 1,
        "slug": "vkus",
        "name": "Вкус",
        "display_type": "checkbox",
        "category_sort": 2,
        "is_quick": true
      },
      {
        "property_id": 4,
        "slug": "ves",
        "name": "Вес",
        "display_type": "tile",
        "category_sort": 3,
        "is_quick": false
      }
    ]
  }
}
```

---

### 7. Настройка быстрых фильтров для раздела (без изменения сортировки)

`POST /v1/ai-filter/update-category-quick-filters` (также поддерживаются `PUT`, `PATCH`)

Позволяет отдельно выбрать, какие свойства будут отображаться как быстрые фильтры (чипсы над каталогом) в указанном разделе `category_id`, **не перезаписывая** уже заданный порядок сортировки `sort`.

#### Параметры тела запроса

| Параметр | Обязательность | Тип | Описание |
|---|---|---|---|
| `category_id` | Обязателен | `int` | ID раздела из таблицы `category` (если не найден — HTTP `404`) |
| `property_ids` (алиас `properties`) | Обязателен | `array` | Массив свойств, попадающих в быстрые фильтры (`[]` — отключить быстрые фильтры в разделе). Элемент может быть `int` ID, `string` slug или объектом `{property_id \| id \| slug}` |

- Для всех остальных свойств этого раздела в `category_filter_property` выставляется `is_quick = 0`.
- Если выбранного свойства ещё нет в `category_filter_property`, оно добавляется с `sort = product_filter_property.sort` и `is_quick = 1`.
- После сохранения кэш фильтров и каталога сбрасывается автоматически.

#### Пример запроса

```json
POST /v1/ai-filter/update-category-quick-filters
{
  "category_id": 45,
  "property_ids": [1]
}
```

#### Пример ответа

```json
{
  "success": true,
  "data": {
    "category_id": 45,
    "category_name": "Чай",
    "quick_properties": [
      {
        "property_id": 1,
        "slug": "vkus",
        "name": "Вкус",
        "display_type": "checkbox",
        "is_quick": true
      }
    ]
  }
}
```

---

### 8. Ручной сброс кэша фильтров и каталога

`POST /v1/ai-filter/clear-cache`

Сбрасывает кэш свойств/значений фильтров (`product_filter_properties`, `product_filter_values`) и теги страниц каталога (`GetCategoryPage`, `GetProductByCategoryOnCategoryPage`, `GetSeasonGoods`, `CategoryPopular`, `Get4BlockCategories`).
Эндпоинты `upload-filters`, `update-property`, `update-category-properties` и `update-category-quick-filters` сбрасывают этот кэш автоматически.

---

### 9. Машиночитаемая схема API

`GET /v1/ai-filter/docs`

Возвращает краткую JSON-спецификацию всех эндпоинтов и допустимых `display_type`.
