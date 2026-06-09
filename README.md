# Каталог автозапчастей на 1C-Битрикс

Проект развернут в отдельном разделе `/autoparts/`.

## Запуск

Проект уже развернут на стенде. Каталог доступен по адресу:

```text
/autoparts/
```

Если проект разворачивается заново на чистой установке Битрикса и инфоблоков еще нет, один раз выполнить первичную инициализацию:

```text
/autoparts/install.php
```

Этот файл создает тип инфоблоков, каталог, справочник брендов, модели авто, свойства и демо-товары. На уже подготовленном стенде для работы каталога он не требуется.

## Каталог

- список товаров на `bitrix:catalog.section`
- детальная страница на `bitrix:catalog.element`
- AJAX-фильтр по бренду, наличию и цене
- блок похожих товаров того же бренда
- демо-данные: 3 бренда и 15 товаров

## Кэш

Кэш каталога включен через штатный кэш Битрикса:

- `CACHE_TYPE = A`
- `CACHE_TIME = 36000000`
- `CACHE_FILTER = Y`
- `CACHE_GROUPS = Y`

Фильтр передается через глобальную переменную `autopartsCatalogFilter`, поэтому разные наборы фильтров кэшируются отдельно.

## Импорт из 1С

Консольный импортёр:

```bash
php /home/bitrix/www/local/scripts/autoparts_1c_import.php
```

По умолчанию он читает файл:

```bash
/home/bitrix/www/upload/1c_import/import.xml
```

Можно передать другой файл и размер пачки:

```bash
php /home/bitrix/www/local/scripts/autoparts_1c_import.php --file=/upload/1c_import/import.xml --batch-size=500
```

Пример cron-запуска:

```cron
*/15 * * * * /usr/bin/php /home/bitrix/www/local/scripts/autoparts_1c_import.php >/dev/null 2>&1
```

Что делает импортёр:

- читает CommerceML 2 через `XMLReader`, без загрузки всего файла в память;
- обрабатывает товары пачками;
- ищет товар по артикулу, который используется как `XML_ID`;
- создает новые товары;
- обновляет существующие только при изменении полей или свойств;
- деактивирует товары, которых нет в XML;
- пишет лог в `/upload/1c_import/logs/`.

В основном потоке используется D7 API (`Bitrix\Iblock\IblockTable`, `ElementTable`, `SectionTable`) для поиска инфоблоков, элементов и разделов. Запись элементов выполняется через `CIBlockElement::Add/Update`, потому что текущая редакция Битрикса запрещает изменение элементов через `ElementTable`. Значения свойств записываются через `CIBlockElement::SetPropertyValuesEx`.

Тестовая выгрузка лежит в `upload/1c_import/import.xml`.

## Файлы

- `autoparts/index.php`
- `autoparts/ajax.php`
- `autoparts/detail.php`
- `autoparts/install.php`
- `local/scripts/autoparts_1c_import.php`
- `upload/1c_import/import.xml`
- `local/templates/.default/components/bitrix/catalog.section/autoparts_catalog/`
- `local/templates/.default/components/bitrix/catalog.element/autoparts_detail/`
