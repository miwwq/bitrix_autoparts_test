<?php
define('BX_COMPOSITE_DISABLE', true);
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php');

use Bitrix\Main\Loader;

if (!Loader::includeModule('iblock')) {
    echo 'Модуль iblock не установлен';
    require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');
    return;
}

$row = CIBlock::GetList([], ['CODE' => 'autoparts_catalog', 'CHECK_PERMISSIONS' => 'N'])->Fetch();
$catalogIblockId = $row ? (int)$row['ID'] : 0;
$elementCode = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_GET['ELEMENT_CODE'] ?? ''));

if ($catalogIblockId <= 0 || $elementCode === '') {
    \Bitrix\Iblock\Component\Tools::process404('Товар не найден', true, true, true);
    require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');
    return;
}

$APPLICATION->IncludeComponent(
    'bitrix:catalog.element',
    'autoparts_detail',
    [
        'IBLOCK_TYPE' => 'autoparts_test',
        'IBLOCK_ID' => $catalogIblockId,
        'ELEMENT_CODE' => $elementCode,
        'ELEMENT_ID' => '',
        'PROPERTY_CODE' => ['BRAND', 'ARTICLE', 'PRICE', 'STOCK', 'GALLERY', 'COMPATIBILITY'],
        'CACHE_TYPE' => 'A',
        'CACHE_TIME' => '36000000',
        'CACHE_GROUPS' => 'Y',
        'SET_TITLE' => 'Y',
        'SET_BROWSER_TITLE' => 'Y',
        'ADD_SECTIONS_CHAIN' => 'N',
        'DETAIL_URL' => '/autoparts/detail.php?ELEMENT_CODE=#ELEMENT_CODE#',
    ],
    false
);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');
