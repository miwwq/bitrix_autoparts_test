<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\Loader;

Loader::includeModule('iblock');

$this->addExternalCss($templateFolder . '/style.css');
$this->addExternalJs($templateFolder . '/script.js');

if (!function_exists('autopartsCatalogGetProps')) {
    function autopartsCatalogGetProps(int $iblockId, int $elementId): array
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

    function autopartsCatalogFirst(array $props, string $code, $default = '')
    {
        return $props[$code][0] ?? $default;
    }
}

$brandIblock = CIBlock::GetList([], ['CODE' => 'autoparts_brands', 'CHECK_PERMISSIONS' => 'N'])->Fetch();
$brands = [];
if ($brandIblock) {
    $brandResult = CIBlockElement::GetList(
        ['NAME' => 'ASC'],
        ['IBLOCK_ID' => (int)$brandIblock['ID'], 'ACTIVE' => 'Y'],
        false,
        false,
        ['ID', 'NAME', 'PREVIEW_PICTURE', 'PROPERTY_COUNTRY']
    );
    while ($brand = $brandResult->Fetch()) {
        $brand['LOGO_SRC'] = $brand['PREVIEW_PICTURE'] ? CFile::GetPath($brand['PREVIEW_PICTURE']) : '';
        $brands[(int)$brand['ID']] = $brand;
    }
}

$currentBrand = (int)($_GET['brand'] ?? 0);
$currentStock = (string)($_GET['stock'] ?? '') === 'Y';
$currentPriceFrom = htmlspecialcharsbx((string)($_GET['price_from'] ?? ''));
$currentPriceTo = htmlspecialcharsbx((string)($_GET['price_to'] ?? ''));
$isAjax = ($arParams['IS_AJAX'] ?? 'N') === 'Y';
?>

<?php if (!$isAjax): ?>
<section class="ap-hero">
    <div class="ap-shell">
        <div>
            <p class="ap-kicker">АвтоЗапчасти</p>
            <h1>Каталог автозапчастей</h1>
            <p>Подбор расходников и компонентов по бренду, цене и наличию на складе.</p>
        </div>
    </div>
</section>

<section class="ap-filterbar">
    <div class="ap-shell">
        <form class="ap-filter" id="autoparts-filter" action="/autoparts/" method="get">
            <label class="ap-field ap-field-brand">
                <span>Бренд</span>
                <select name="brand">
                    <option value="">Все бренды</option>
                    <?php foreach ($brands as $brand): ?>
                        <option value="<?= (int)$brand['ID'] ?>"<?= $currentBrand === (int)$brand['ID'] ? ' selected' : '' ?>>
                            <?= htmlspecialcharsbx($brand['NAME']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="ap-price-row">
                <label class="ap-field ap-field-price">
                    <span>Цена от</span>
                    <input type="number" name="price_from" min="0" step="1" value="<?= $currentPriceFrom ?>">
                </label>
                <label class="ap-field ap-field-price">
                    <span>Цена до</span>
                    <input type="number" name="price_to" min="0" step="1" value="<?= $currentPriceTo ?>">
                </label>
            </div>
            <div class="ap-filter-bottom">
                <label class="ap-check ap-field-stock">
                    <input type="checkbox" name="stock" value="Y"<?= $currentStock ? ' checked' : '' ?>>
                    <span>В наличии</span>
                </label>
                <button class="ap-filter-submit" type="submit">Показать</button>
            </div>
        </form>
    </div>
</section>

<section class="ap-catalog">
    <div class="ap-shell">
        <div class="ap-toolbar">
            <h2>Товары</h2>
            <span id="autoparts-status"><?= count($arResult['ITEMS']) ?> позиций</span>
        </div>
        <div id="autoparts-results">
<?php endif; ?>

<?php if (!empty($arResult['ITEMS'])): ?>
    <div class="ap-grid">
        <?php foreach ($arResult['ITEMS'] as $item): ?>
            <?php
            $elementRow = CIBlockElement::GetList(
                [],
                [
                    'IBLOCK_ID' => (int)$arParams['IBLOCK_ID'],
                    'CODE' => $item['CODE'],
                    'ACTIVE' => 'Y',
                    'CHECK_PERMISSIONS' => 'N',
                ],
                false,
                false,
                ['ID']
            )->Fetch();
            $props = $elementRow ? autopartsCatalogGetProps((int)$arParams['IBLOCK_ID'], (int)$elementRow['ID']) : [];
            $brandId = (int)autopartsCatalogFirst($props, 'BRAND', 0);
            $brand = $brands[$brandId] ?? null;
            $price = (float)autopartsCatalogFirst($props, 'PRICE', 0);
            $stock = (int)autopartsCatalogFirst($props, 'STOCK', 0);
            $article = (string)autopartsCatalogFirst($props, 'ARTICLE', '');
            $gallery = (array)($props['GALLERY'] ?? []);
            $imageId = $item['PREVIEW_PICTURE']['ID'] ?? $item['DETAIL_PICTURE']['ID'] ?? ($gallery[0] ?? 0);
            $imageSrc = $imageId ? CFile::GetPath($imageId) : '';
            $detailUrl = str_replace('#ELEMENT_CODE#', $item['CODE'], $arParams['DETAIL_URL']);
            ?>
            <article class="ap-card">
                <a class="ap-card-image" href="<?= htmlspecialcharsbx($detailUrl) ?>">
                    <?php if ($imageSrc): ?>
                        <img src="<?= htmlspecialcharsbx($imageSrc) ?>" alt="<?= htmlspecialcharsbx($item['NAME']) ?>">
                    <?php else: ?>
                        <span><?= htmlspecialcharsbx($item['NAME']) ?></span>
                    <?php endif; ?>
                </a>
                <div class="ap-card-body">
                    <?php if ($brand): ?>
                        <div class="ap-brand">
                            <?php if (!empty($brand['LOGO_SRC'])): ?>
                                <img src="<?= htmlspecialcharsbx($brand['LOGO_SRC']) ?>" alt="<?= htmlspecialcharsbx($brand['NAME']) ?>">
                            <?php endif; ?>
                            <span><?= htmlspecialcharsbx($brand['NAME']) ?></span>
                        </div>
                    <?php endif; ?>
                    <h3><a href="<?= htmlspecialcharsbx($detailUrl) ?>"><?= htmlspecialcharsbx($item['NAME']) ?></a></h3>
                    <p class="ap-article">Артикул: <?= htmlspecialcharsbx($article) ?></p>
                    <div class="ap-card-footer">
                        <strong><?= number_format($price, 0, '.', ' ') ?> ₽</strong>
                        <span class="<?= $stock > 0 ? 'is-available' : 'is-empty' ?>">
                            <?= $stock > 0 ? 'На складе: ' . $stock : 'Нет в наличии' ?>
                        </span>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="ap-empty">По выбранным условиям товары не найдены.</div>
<?php endif; ?>

<?php if (!$isAjax): ?>
        </div>
    </div>
</section>
<?php endif; ?>
