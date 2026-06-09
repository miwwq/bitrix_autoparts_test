<?php
define('NO_KEEP_STATISTIC', true);
define('NO_AGENT_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');

use Bitrix\Main\Loader;

if (!Loader::includeModule('iblock')) {
    http_response_code(500);
    echo 'Модуль iblock не установлен';
    return;
}

$row = CIBlock::GetList([], ['CODE' => 'autoparts_catalog', 'CHECK_PERMISSIONS' => 'N'])->Fetch();
$catalogIblockId = $row ? (int)$row['ID'] : 0;

if ($catalogIblockId <= 0) {
    http_response_code(404);
    echo 'Каталог не установлен';
    return;
}

global $APPLICATION, $autopartsCatalogFilter;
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
        'IS_AJAX' => 'Y',
    ],
    false
);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_after.php');
