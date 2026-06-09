<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\Loader;

Loader::includeModule('iblock');

$this->addExternalCss($templateFolder . '/style.css');
$this->addExternalJs($templateFolder . '/script.js');

if (!function_exists('autopartsDetailGetProps')) {
    function autopartsDetailGetProps(int $iblockId, int $elementId): array
    {
        static $cache = [];

        if (isset($cache[$elementId])) {
            return $cache[$elementId];
        }

        $result = [];
        $props = CIBlockElement::GetProperty($iblockId, $elementId, ['sort' => 'asc'], []);
        while ($prop = $props->Fetch()) {
            $result[$prop['CODE']][] = $prop['VALUE'];
        }

        return $cache[$elementId] = $result;
    }

    function autopartsDetailFirst(array $props, string $code, $default = '')
    {
        return $props[$code][0] ?? $default;
    }
}

$props = autopartsDetailGetProps((int)$arResult['IBLOCK_ID'], (int)$arResult['ID']);
$brandId = (int)autopartsDetailFirst($props, 'BRAND', 0);
$brand = null;

if ($brandId > 0) {
    $brand = CIBlockElement::GetList(
        [],
        ['ID' => $brandId, 'ACTIVE' => 'Y', 'CHECK_PERMISSIONS' => 'N'],
        false,
        false,
        ['ID', 'NAME', 'PREVIEW_PICTURE', 'PROPERTY_COUNTRY']
    )->Fetch();
    if ($brand) {
        $brand['LOGO_SRC'] = $brand['PREVIEW_PICTURE'] ? CFile::GetPath($brand['PREVIEW_PICTURE']) : '';
    }
}

$gallery = [];
foreach ((array)($props['GALLERY'] ?? []) as $fileId) {
    $src = CFile::GetPath($fileId);
    if ($src) {
        $gallery[] = $src;
    }
}
if (!$gallery && !empty($arResult['DETAIL_PICTURE']['SRC'])) {
    $gallery[] = $arResult['DETAIL_PICTURE']['SRC'];
}

$price = (float)autopartsDetailFirst($props, 'PRICE', 0);
$stock = (int)autopartsDetailFirst($props, 'STOCK', 0);
$article = (string)autopartsDetailFirst($props, 'ARTICLE', '');

$compatibility = [];
foreach ((array)($props['COMPATIBILITY'] ?? []) as $sectionId) {
    $section = CIBlockSection::GetByID((int)$sectionId)->Fetch();
    if ($section) {
        $compatibility[] = $section['NAME'];
    }
}

$related = [];
if ($brandId > 0) {
    $relatedResult = CIBlockElement::GetList(
        ['RAND' => 'ASC'],
        [
            'IBLOCK_ID' => (int)$arResult['IBLOCK_ID'],
            'ACTIVE' => 'Y',
            'PROPERTY_BRAND' => $brandId,
            '!ID' => (int)$arResult['ID'],
            'CHECK_PERMISSIONS' => 'N',
        ],
        false,
        ['nTopCount' => 6],
        ['ID', 'IBLOCK_ID', 'NAME', 'CODE', 'DETAIL_PICTURE', 'PREVIEW_PICTURE']
    );
    while ($item = $relatedResult->Fetch()) {
        $itemProps = autopartsDetailGetProps((int)$item['IBLOCK_ID'], (int)$item['ID']);
        $item['IMAGE_SRC'] = '';
        $picture = $item['PREVIEW_PICTURE'] ?: $item['DETAIL_PICTURE'];
        if ($picture) {
            $item['IMAGE_SRC'] = CFile::GetPath($picture);
        }
        $item['PRICE'] = (float)autopartsDetailFirst($itemProps, 'PRICE', 0);
        $related[] = $item;
    }
}
?>

<section class="ap-detail">
    <div class="ap-detail-shell">
        <a class="ap-back" href="/autoparts/">Назад в каталог</a>
        <div class="ap-detail-layout">
            <div class="ap-slider" data-ap-slider>
                <div class="ap-slider-main">
                    <?php foreach ($gallery as $index => $src): ?>
                        <img src="<?= htmlspecialcharsbx($src) ?>" alt="<?= htmlspecialcharsbx($arResult['NAME']) ?>" class="<?= $index === 0 ? 'is-active' : '' ?>">
                    <?php endforeach; ?>
                </div>
                <?php if (count($gallery) > 1): ?>
                    <div class="ap-thumbs">
                        <?php foreach ($gallery as $index => $src): ?>
                            <button type="button" class="<?= $index === 0 ? 'is-active' : '' ?>" data-index="<?= $index ?>">
                                <img src="<?= htmlspecialcharsbx($src) ?>" alt="">
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <div class="ap-summary">
                <?php if ($brand): ?>
                    <div class="ap-detail-brand">
                        <?php if (!empty($brand['LOGO_SRC'])): ?>
                            <img src="<?= htmlspecialcharsbx($brand['LOGO_SRC']) ?>" alt="<?= htmlspecialcharsbx($brand['NAME']) ?>">
                        <?php endif; ?>
                        <span><?= htmlspecialcharsbx($brand['NAME']) ?>, <?= htmlspecialcharsbx((string)$brand['PROPERTY_COUNTRY_VALUE']) ?></span>
                    </div>
                <?php endif; ?>
                <h1><?= htmlspecialcharsbx($arResult['NAME']) ?></h1>
                <p class="ap-detail-article">Артикул: <?= htmlspecialcharsbx($article) ?></p>
                <div class="ap-detail-price"><?= number_format($price, 0, '.', ' ') ?> ₽</div>
                <div class="ap-detail-stock <?= $stock > 0 ? 'is-available' : 'is-empty' ?>">
                    <?= $stock > 0 ? 'В наличии: ' . $stock . ' шт.' : 'Нет в наличии' ?>
                </div>
                <?php if ($compatibility): ?>
                    <div class="ap-compatibility">
                        <h2>Совместимость</h2>
                        <ul>
                            <?php foreach ($compatibility as $name): ?>
                                <li><?= htmlspecialcharsbx($name) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                <?php if (!empty($arResult['DETAIL_TEXT'])): ?>
                    <div class="ap-description"><?= $arResult['DETAIL_TEXT'] ?></div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($related): ?>
            <section class="ap-related">
                <h2>Похожие товары</h2>
                <div class="ap-related-grid">
                    <?php foreach ($related as $item): ?>
                        <a class="ap-related-card" href="/autoparts/detail.php?ELEMENT_CODE=<?= urlencode($item['CODE']) ?>">
                            <?php if ($item['IMAGE_SRC']): ?>
                                <img src="<?= htmlspecialcharsbx($item['IMAGE_SRC']) ?>" alt="<?= htmlspecialcharsbx($item['NAME']) ?>">
                            <?php endif; ?>
                            <span><?= htmlspecialcharsbx($item['NAME']) ?></span>
                            <strong><?= number_format((float)$item['PRICE'], 0, '.', ' ') ?> ₽</strong>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    </div>
</section>
