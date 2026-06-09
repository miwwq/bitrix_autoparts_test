<?php
define('BX_COMPOSITE_DISABLE', true);
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php');

use Bitrix\Main\Loader;

$APPLICATION->SetTitle('Каталог автозапчастей');

if (!Loader::includeModule('iblock')) {
    echo 'Модуль iblock не установлен';
    require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');
    return;
}

function autoparts_get_iblock_id(string $code): int
{
    $row = CIBlock::GetList([], ['CODE' => $code, 'CHECK_PERMISSIONS' => 'N'])->Fetch();
    return $row ? (int)$row['ID'] : 0;
}

$catalogIblockId = autoparts_get_iblock_id('autoparts_catalog');

if ($catalogIblockId <= 0) {
    echo '<div class="container py-5">Запустите установщик <a href="/autoparts/install.php">/autoparts/install.php</a>.</div>';
    require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');
    return;
}

global $autopartsCatalogFilter;
$autopartsCatalogFilter = ['ACTIVE' => 'Y'];

$brand = (int)($_GET['brand'] ?? 0);
$priceFrom = trim((string)($_GET['price_from'] ?? ''));
$priceTo = trim((string)($_GET['price_to'] ?? ''));
$stockOnly = (string)($_GET['stock'] ?? '') === 'Y';

if ($brand > 0) {
    $autopartsCatalogFilter['PROPERTY_BRAND'] = $brand;
}

if ($stockOnly) {
    $autopartsCatalogFilter['>PROPERTY_STOCK'] = 0;
}

if ($priceFrom !== '' && is_numeric($priceFrom)) {
    $autopartsCatalogFilter['>=PROPERTY_PRICE'] = (float)$priceFrom;
}

if ($priceTo !== '' && is_numeric($priceTo)) {
    $autopartsCatalogFilter['<=PROPERTY_PRICE'] = (float)$priceTo;
}

$APPLICATION->IncludeComponent(
    'bitrix:catalog.section',
    'autoparts_catalog',
    [
        'IBLOCK_TYPE' => 'autoparts_test',
        'IBLOCK_ID' => $catalogIblockId,
        'SECTION_ID' => '',
        'SECTION_CODE' => '',
        'SHOW_ALL_WO_SECTION' => 'Y',
        'INCLUDE_SUBSECTIONS' => 'Y',
        'FILTER_NAME' => 'autopartsCatalogFilter',
        'CACHE_TYPE' => 'A',
        'CACHE_TIME' => '36000000',
        'CACHE_FILTER' => 'Y',
        'CACHE_GROUPS' => 'Y',
        'PAGE_ELEMENT_COUNT' => '24',
        'ELEMENT_SORT_FIELD' => 'sort',
        'ELEMENT_SORT_ORDER' => 'asc',
        'ELEMENT_SORT_FIELD2' => 'name',
        'ELEMENT_SORT_ORDER2' => 'asc',
        'PROPERTY_CODE' => ['BRAND', 'ARTICLE', 'PRICE', 'STOCK', 'GALLERY', 'COMPATIBILITY'],
        'DETAIL_URL' => '/autoparts/detail.php?ELEMENT_CODE=#ELEMENT_CODE#',
        'SET_TITLE' => 'N',
        'ADD_SECTIONS_CHAIN' => 'N',
        'IS_AJAX' => 'N',
    ],
    false
);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');
