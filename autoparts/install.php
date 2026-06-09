<?php
if (PHP_SAPI === 'cli' && empty($_SERVER['DOCUMENT_ROOT'])) {
    $_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__);
}

define('NO_KEEP_STATISTIC', true);
define('NO_AGENT_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');

use Bitrix\Main\Loader;

if (!Loader::includeModule('iblock')) {
    die('Модуль iblock не установлен' . PHP_EOL);
}

const AUTOPARTS_TYPE = 'autoparts_test';
const AUTOPARTS_BRANDS = 'autoparts_brands';
const AUTOPARTS_MODELS = 'autoparts_models';
const AUTOPARTS_CATALOG = 'autoparts_catalog';

function ap_out(string $message): void
{
    echo htmlspecialcharsbx($message) . (PHP_SAPI === 'cli' ? PHP_EOL : '<br>');
}

function ap_iblock_id(string $code): int
{
    $row = CIBlock::GetList([], ['CODE' => $code, 'CHECK_PERMISSIONS' => 'N'])->Fetch();
    return $row ? (int)$row['ID'] : 0;
}

function ap_ensure_type(): void
{
    $type = CIBlockType::GetByID(AUTOPARTS_TYPE)->Fetch();
    if ($type) {
        return;
    }

    $iblockType = new CIBlockType();
    $id = $iblockType->Add([
        'ID' => AUTOPARTS_TYPE,
        'SECTIONS' => 'Y',
        'IN_RSS' => 'N',
        'SORT' => 500,
        'LANG' => [
            'ru' => [
                'NAME' => 'Тестовое: автозапчасти',
                'SECTION_NAME' => 'Разделы',
                'ELEMENT_NAME' => 'Элементы',
            ],
            'en' => [
                'NAME' => 'Autoparts test',
                'SECTION_NAME' => 'Sections',
                'ELEMENT_NAME' => 'Elements',
            ],
        ],
    ]);

    if (!$id) {
        throw new RuntimeException($iblockType->LAST_ERROR);
    }
}

function ap_ensure_iblock(string $code, string $name, bool $sections): int
{
    $id = ap_iblock_id($code);
    if ($id > 0) {
        return $id;
    }

    $iblock = new CIBlock();
    $id = (int)$iblock->Add([
        'ACTIVE' => 'Y',
        'NAME' => $name,
        'CODE' => $code,
        'IBLOCK_TYPE_ID' => AUTOPARTS_TYPE,
        'SITE_ID' => ['s1'],
        'SORT' => 500,
        'GROUP_ID' => ['2' => 'R'],
        'INDEX_ELEMENT' => 'Y',
        'INDEX_SECTION' => 'Y',
        'WORKFLOW' => 'N',
        'BIZPROC' => 'N',
        'VERSION' => 2,
        'LIST_PAGE_URL' => '/autoparts/',
        'DETAIL_PAGE_URL' => '/autoparts/detail.php?ELEMENT_CODE=#ELEMENT_CODE#',
        'SECTION_PAGE_URL' => '/autoparts/?SECTION_ID=#SECTION_ID#',
        'FIELDS' => [
            'CODE' => [
                'IS_REQUIRED' => 'Y',
                'DEFAULT_VALUE' => [
                    'UNIQUE' => 'Y',
                    'TRANSLITERATION' => 'Y',
                    'TRANS_LEN' => 80,
                    'TRANS_CASE' => 'L',
                    'TRANS_SPACE' => '-',
                    'TRANS_OTHER' => '-',
                ],
            ],
            'PREVIEW_PICTURE' => ['IS_REQUIRED' => 'N'],
            'DETAIL_PICTURE' => ['IS_REQUIRED' => 'N'],
        ],
    ]);

    if ($id <= 0) {
        throw new RuntimeException($iblock->LAST_ERROR);
    }

    if (!$sections) {
        CIBlock::SetFields($id, ['SECTION_CODE' => ['IS_REQUIRED' => 'N']]);
    }

    return $id;
}

function ap_property_id(int $iblockId, string $code): int
{
    $row = CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId, 'CODE' => $code])->Fetch();
    return $row ? (int)$row['ID'] : 0;
}

function ap_ensure_property(int $iblockId, array $fields): void
{
    if (ap_property_id($iblockId, $fields['CODE']) > 0) {
        return;
    }

    $property = new CIBlockProperty();
    $id = $property->Add($fields + ['IBLOCK_ID' => $iblockId]);
    if (!$id) {
        throw new RuntimeException($property->LAST_ERROR);
    }
}

function ap_asset(string $name, string $label, string $color): array
{
    $dir = $_SERVER['DOCUMENT_ROOT'] . '/upload/autoparts_seed';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    $path = $dir . '/' . $name . '.png';
    $safeColor = preg_replace('/[^a-fA-F0-9]/', '', $color);
    if (strlen($safeColor) !== 6) {
        $safeColor = '1f6f8b';
    }

    $image = imagecreatetruecolor(900, 620);
    $bg = imagecolorallocate($image, 245, 247, 251);
    $fill = imagecolorallocate($image, hexdec(substr($safeColor, 0, 2)), hexdec(substr($safeColor, 2, 2)), hexdec(substr($safeColor, 4, 2)));
    $white = imagecolorallocate($image, 255, 255, 255);

    imagefilledrectangle($image, 0, 0, 899, 619, $bg);
    imagefilledrectangle($image, 56, 56, 844, 564, $fill);

    $font = 5;
    $textWidth = imagefontwidth($font) * strlen($label);
    $x = (int)((900 - $textWidth) / 2);
    $y = (int)((620 - imagefontheight($font)) / 2);
    imagestring($image, $font, max(20, $x), max(20, $y), $label, $white);
    imagepng($image, $path);
    imagedestroy($image);

    return CFile::MakeFileArray($path);
}

function ap_section_id(int $iblockId, string $name, string $code, ?int $parentId = null): int
{
    $filter = ['IBLOCK_ID' => $iblockId, 'CODE' => $code, 'CHECK_PERMISSIONS' => 'N'];
    $row = CIBlockSection::GetList([], $filter)->Fetch();
    if ($row) {
        return (int)$row['ID'];
    }

    $section = new CIBlockSection();
    $fields = [
        'IBLOCK_ID' => $iblockId,
        'ACTIVE' => 'Y',
        'NAME' => $name,
        'CODE' => $code,
    ];
    if ($parentId) {
        $fields['IBLOCK_SECTION_ID'] = $parentId;
    }

    $id = (int)$section->Add($fields);
    if ($id <= 0) {
        throw new RuntimeException($section->LAST_ERROR);
    }

    return $id;
}

function ap_element_id(int $iblockId, string $code): int
{
    $row = CIBlockElement::GetList([], ['IBLOCK_ID' => $iblockId, 'CODE' => $code, 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID'])->Fetch();
    return $row ? (int)$row['ID'] : 0;
}

function ap_brand(int $iblockId, string $name, string $code, string $country, string $color): int
{
    $id = ap_element_id($iblockId, $code);
    if ($id > 0) {
        return $id;
    }

    $element = new CIBlockElement();
    $id = (int)$element->Add([
        'IBLOCK_ID' => $iblockId,
        'ACTIVE' => 'Y',
        'NAME' => $name,
        'CODE' => $code,
        'PREVIEW_PICTURE' => ap_asset('brand-' . $code, $name, $color),
        'PROPERTY_VALUES' => ['COUNTRY' => $country],
    ]);

    if ($id <= 0) {
        throw new RuntimeException($element->LAST_ERROR);
    }

    return $id;
}

function ap_product(int $iblockId, array $item): void
{
    if (ap_element_id($iblockId, $item['code']) > 0) {
        return;
    }

    $gallery = [];
    foreach ([1, 2, 3] as $index) {
        $gallery[] = ap_asset('product-' . $item['code'] . '-' . $index, $item['name'], $item['color']);
    }

    $element = new CIBlockElement();
    $id = (int)$element->Add([
        'IBLOCK_ID' => $iblockId,
        'IBLOCK_SECTION_ID' => $item['section'],
        'ACTIVE' => 'Y',
        'NAME' => $item['name'],
        'CODE' => $item['code'],
        'XML_ID' => $item['article'],
        'SORT' => $item['sort'],
        'PREVIEW_TEXT' => $item['text'],
        'DETAIL_TEXT' => $item['text'] . ' Подходит для регулярного обслуживания и замены штатной детали.',
        'DETAIL_PICTURE' => $gallery[0],
        'PROPERTY_VALUES' => [
            'BRAND' => $item['brand'],
            'ARTICLE' => $item['article'],
            'COMPATIBILITY' => $item['models'],
            'PRICE' => $item['price'],
            'STOCK' => $item['stock'],
            'GALLERY' => $gallery,
        ],
    ]);

    if ($id <= 0) {
        throw new RuntimeException($element->LAST_ERROR);
    }
}

try {
    ap_ensure_type();

    $brandsIblockId = ap_ensure_iblock(AUTOPARTS_BRANDS, 'Бренды', false);
    $modelsIblockId = ap_ensure_iblock(AUTOPARTS_MODELS, 'Модели авто', true);
    $catalogIblockId = ap_ensure_iblock(AUTOPARTS_CATALOG, 'Каталог автозапчастей', true);

    ap_ensure_property($brandsIblockId, [
        'NAME' => 'Страна производителя',
        'CODE' => 'COUNTRY',
        'PROPERTY_TYPE' => 'S',
        'SORT' => 100,
    ]);

    ap_ensure_property($catalogIblockId, [
        'NAME' => 'Бренд',
        'CODE' => 'BRAND',
        'PROPERTY_TYPE' => 'E',
        'LINK_IBLOCK_ID' => $brandsIblockId,
        'SORT' => 100,
    ]);
    ap_ensure_property($catalogIblockId, ['NAME' => 'Артикул', 'CODE' => 'ARTICLE', 'PROPERTY_TYPE' => 'S', 'SORT' => 110]);
    ap_ensure_property($catalogIblockId, [
        'NAME' => 'Совместимость',
        'CODE' => 'COMPATIBILITY',
        'PROPERTY_TYPE' => 'G',
        'LINK_IBLOCK_ID' => $modelsIblockId,
        'MULTIPLE' => 'Y',
        'SORT' => 120,
    ]);
    ap_ensure_property($catalogIblockId, ['NAME' => 'Цена', 'CODE' => 'PRICE', 'PROPERTY_TYPE' => 'N', 'SORT' => 130]);
    ap_ensure_property($catalogIblockId, ['NAME' => 'Наличие на складе', 'CODE' => 'STOCK', 'PROPERTY_TYPE' => 'N', 'SORT' => 140]);
    ap_ensure_property($catalogIblockId, [
        'NAME' => 'Фотогалерея',
        'CODE' => 'GALLERY',
        'PROPERTY_TYPE' => 'F',
        'MULTIPLE' => 'Y',
        'FILE_TYPE' => 'jpg, jpeg, png, webp',
        'SORT' => 150,
    ]);

    $brandIds = [
        'bosch' => ap_brand($brandsIblockId, 'Bosch', 'bosch', 'Германия', '1f6f8b'),
        'mahle' => ap_brand($brandsIblockId, 'Mahle', 'mahle', 'Германия', '29524a'),
        'ngk' => ap_brand($brandsIblockId, 'NGK', 'ngk', 'Япония', 'bf3030'),
    ];

    $modelRoot = ap_section_id($modelsIblockId, 'Модели авто', 'models');
    $modelIds = [
        ap_section_id($modelsIblockId, 'Toyota Camry XV70', 'toyota-camry-xv70', $modelRoot),
        ap_section_id($modelsIblockId, 'Volkswagen Polo V', 'volkswagen-polo-v', $modelRoot),
        ap_section_id($modelsIblockId, 'Kia Rio IV', 'kia-rio-iv', $modelRoot),
        ap_section_id($modelsIblockId, 'Hyundai Solaris II', 'hyundai-solaris-ii', $modelRoot),
        ap_section_id($modelsIblockId, 'Skoda Octavia A7', 'skoda-octavia-a7', $modelRoot),
    ];

    $sections = [
        'brakes' => ap_section_id($catalogIblockId, 'Тормозная система', 'brakes'),
        'filters' => ap_section_id($catalogIblockId, 'Фильтры', 'filters'),
        'ignition' => ap_section_id($catalogIblockId, 'Зажигание', 'ignition'),
        'suspension' => ap_section_id($catalogIblockId, 'Подвеска', 'suspension'),
    ];

    $products = [
        ['name' => 'Тормозные колодки Bosch QuietCast', 'code' => 'bosch-quietcast-pads', 'brand' => $brandIds['bosch'], 'article' => 'BOS-0986-494', 'price' => 5400, 'stock' => 12, 'section' => $sections['brakes'], 'models' => [$modelIds[0], $modelIds[2]], 'sort' => 100, 'color' => '1f6f8b', 'text' => 'Комплект передних тормозных колодок с низким уровнем шума.'],
        ['name' => 'Датчик ABS Bosch ActiveLine', 'code' => 'bosch-abs-activeline', 'brand' => $brandIds['bosch'], 'article' => 'BOS-0265-007', 'price' => 3200, 'stock' => 7, 'section' => $sections['brakes'], 'models' => [$modelIds[1], $modelIds[4]], 'sort' => 110, 'color' => '1f6f8b', 'text' => 'Датчик скорости колеса с влагозащищенным разъемом.'],
        ['name' => 'Свеча зажигания Bosch Platinum', 'code' => 'bosch-platinum-spark', 'brand' => $brandIds['bosch'], 'article' => 'BOS-FR7KPP33', 'price' => 890, 'stock' => 48, 'section' => $sections['ignition'], 'models' => [$modelIds[0], $modelIds[3]], 'sort' => 120, 'color' => '1f6f8b', 'text' => 'Платиновая свеча зажигания для стабильного запуска.'],
        ['name' => 'Фильтр салона Bosch Comfort', 'code' => 'bosch-comfort-cabin', 'brand' => $brandIds['bosch'], 'article' => 'BOS-1987-432', 'price' => 1450, 'stock' => 0, 'section' => $sections['filters'], 'models' => [$modelIds[2], $modelIds[3]], 'sort' => 130, 'color' => '1f6f8b', 'text' => 'Салонный фильтр с плотной очисткой городского воздуха.'],
        ['name' => 'Щетка стеклоочистителя Bosch AeroTwin', 'code' => 'bosch-aerotwin-blade', 'brand' => $brandIds['bosch'], 'article' => 'BOS-AR604S', 'price' => 2100, 'stock' => 22, 'section' => $sections['suspension'], 'models' => [$modelIds[1], $modelIds[3]], 'sort' => 140, 'color' => '1f6f8b', 'text' => 'Бескаркасная щетка с равномерным прижимом по всей длине.'],
        ['name' => 'Масляный фильтр Mahle OC90', 'code' => 'mahle-oc90-oil-filter', 'brand' => $brandIds['mahle'], 'article' => 'MAH-OC90', 'price' => 760, 'stock' => 36, 'section' => $sections['filters'], 'models' => [$modelIds[0], $modelIds[4]], 'sort' => 150, 'color' => '29524a', 'text' => 'Масляный фильтр с усиленным фильтрующим элементом.'],
        ['name' => 'Воздушный фильтр Mahle LX1780', 'code' => 'mahle-lx1780-air-filter', 'brand' => $brandIds['mahle'], 'article' => 'MAH-LX1780', 'price' => 1240, 'stock' => 19, 'section' => $sections['filters'], 'models' => [$modelIds[1], $modelIds[2]], 'sort' => 160, 'color' => '29524a', 'text' => 'Воздушный фильтр для защиты двигателя от пыли.'],
        ['name' => 'Топливный фильтр Mahle KL156', 'code' => 'mahle-kl156-fuel-filter', 'brand' => $brandIds['mahle'], 'article' => 'MAH-KL156', 'price' => 1890, 'stock' => 5, 'section' => $sections['filters'], 'models' => [$modelIds[3], $modelIds[4]], 'sort' => 170, 'color' => '29524a', 'text' => 'Топливный фильтр тонкой очистки для инжекторных систем.'],
        ['name' => 'Термостат Mahle TX1487', 'code' => 'mahle-tx1487-thermostat', 'brand' => $brandIds['mahle'], 'article' => 'MAH-TX1487', 'price' => 2780, 'stock' => 11, 'section' => $sections['suspension'], 'models' => [$modelIds[0], $modelIds[3]], 'sort' => 180, 'color' => '29524a', 'text' => 'Термостат с точной температурой открытия.'],
        ['name' => 'Фильтр салона Mahle LAK490', 'code' => 'mahle-lak490-cabin-filter', 'brand' => $brandIds['mahle'], 'article' => 'MAH-LAK490', 'price' => 1340, 'stock' => 0, 'section' => $sections['filters'], 'models' => [$modelIds[1], $modelIds[2]], 'sort' => 190, 'color' => '29524a', 'text' => 'Угольный салонный фильтр против запахов и пыльцы.'],
        ['name' => 'Свеча зажигания NGK Iridium IX', 'code' => 'ngk-iridium-ix', 'brand' => $brandIds['ngk'], 'article' => 'NGK-BKR6EIX', 'price' => 1180, 'stock' => 64, 'section' => $sections['ignition'], 'models' => [$modelIds[0], $modelIds[1]], 'sort' => 200, 'color' => 'bf3030', 'text' => 'Иридиевая свеча для ровной работы двигателя.'],
        ['name' => 'Катушка зажигания NGK U5055', 'code' => 'ngk-u5055-ignition-coil', 'brand' => $brandIds['ngk'], 'article' => 'NGK-U5055', 'price' => 4100, 'stock' => 8, 'section' => $sections['ignition'], 'models' => [$modelIds[2], $modelIds[3]], 'sort' => 210, 'color' => 'bf3030', 'text' => 'Индивидуальная катушка зажигания с устойчивой искрой.'],
        ['name' => 'Датчик кислорода NGK NTK', 'code' => 'ngk-ntk-oxygen-sensor', 'brand' => $brandIds['ngk'], 'article' => 'NGK-OZA624', 'price' => 6200, 'stock' => 4, 'section' => $sections['ignition'], 'models' => [$modelIds[0], $modelIds[4]], 'sort' => 220, 'color' => 'bf3030', 'text' => 'Лямбда-зонд для контроля состава выхлопных газов.'],
        ['name' => 'Провод высоковольтный NGK RC', 'code' => 'ngk-rc-ignition-wire', 'brand' => $brandIds['ngk'], 'article' => 'NGK-RC1107', 'price' => 2550, 'stock' => 15, 'section' => $sections['ignition'], 'models' => [$modelIds[1], $modelIds[3]], 'sort' => 230, 'color' => 'bf3030', 'text' => 'Комплект высоковольтных проводов с надежной изоляцией.'],
        ['name' => 'Свеча накаливания NGK Y8002', 'code' => 'ngk-y8002-glow-plug', 'brand' => $brandIds['ngk'], 'article' => 'NGK-Y8002', 'price' => 970, 'stock' => 0, 'section' => $sections['ignition'], 'models' => [$modelIds[2], $modelIds[4]], 'sort' => 240, 'color' => 'bf3030', 'text' => 'Свеча накаливания для уверенного холодного пуска.'],
    ];

    foreach ($products as $product) {
        ap_product($catalogIblockId, $product);
    }

    BXClearCache(true, '/bitrix/catalog.section');
    BXClearCache(true, '/bitrix/catalog.element');

    ap_out('Готово. Каталог доступен по адресу /autoparts/');
} catch (Throwable $exception) {
    ap_out('Ошибка: ' . $exception->getMessage());
    http_response_code(500);
}
