<?php

if (PHP_SAPI !== 'cli') {
    die("Run from CLI only\n");
}

$_SERVER['DOCUMENT_ROOT'] = $_SERVER['DOCUMENT_ROOT'] ?: dirname(__DIR__, 2);

define('NO_KEEP_STATISTIC', true);
define('NO_AGENT_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);

require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Iblock\ElementTable;
use Bitrix\Iblock\IblockTable;
use Bitrix\Iblock\SectionTable;
use Bitrix\Main\Application;
use Bitrix\Main\Loader;

final class AutopartsCommerceMlImporter
{
    private const CATALOG_IBLOCK_CODE = 'autoparts_catalog';
    private const BRANDS_IBLOCK_CODE = 'autoparts_brands';
    private const MODELS_IBLOCK_CODE = 'autoparts_models';
    private const DEFAULT_FILE = '/upload/1c_import/import.xml';
    private const DEFAULT_BATCH_SIZE = 500;

    private int $catalogIblockId;
    private int $brandsIblockId;
    private int $modelsIblockId;
    private string $filePath;
    private int $batchSize;

    private array $existingByXmlId = [];
    private array $existingByArticle = [];
    private array $brandCache = [];
    private array $sectionCache = [];
    private array $modelCache = [];
    private array $seenElementIds = [];

    private array $stats = [
        'created' => 0,
        'updated' => 0,
        'deactivated' => 0,
        'skipped' => 0,
        'errors' => [],
    ];

    public function __construct(array $options)
    {
        if (!Loader::includeModule('iblock')) {
            throw new RuntimeException('Module iblock is not installed');
        }

        $this->filePath = $this->resolvePath($options['file'] ?? self::DEFAULT_FILE);
        $this->batchSize = max(1, (int)($options['batch-size'] ?? self::DEFAULT_BATCH_SIZE));
        $this->catalogIblockId = $this->getIblockId(self::CATALOG_IBLOCK_CODE);
        $this->brandsIblockId = $this->getIblockId(self::BRANDS_IBLOCK_CODE);
        $this->modelsIblockId = $this->getIblockId(self::MODELS_IBLOCK_CODE);
    }

    public function run(): array
    {
        $startedAt = microtime(true);

        if (!is_file($this->filePath)) {
            throw new RuntimeException('Import file not found: ' . $this->filePath);
        }

        $this->loadExistingElements();
        $this->loadBrands();

        if (class_exists('XMLReader')) {
            $this->readByXmlReader();
        } else {
            $this->readBySimpleXmlFallback();
        }

        $this->deactivateMissingProducts();
        BXClearCache(true, '/bitrix/catalog.section');
        BXClearCache(true, '/bitrix/catalog.element');

        $this->stats['duration'] = round(microtime(true) - $startedAt, 3);
        $this->writeLog();

        return $this->stats;
    }

    private function readByXmlReader(): void
    {
        $batch = [];
        $reader = new XMLReader();
        if (!$reader->open($this->filePath, null, LIBXML_NONET | LIBXML_NOCDATA)) {
            throw new RuntimeException('Cannot open XML file: ' . $this->filePath);
        }

        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'Товар') {
                continue;
            }

            try {
                $node = $reader->expand();
                if (!$node) {
                    throw new RuntimeException('Cannot expand product node');
                }

                $batch[] = $this->parseProduct(simplexml_import_dom($node));
                if (count($batch) >= $this->batchSize) {
                    $this->processBatch($batch);
                    $batch = [];
                }
            } catch (Throwable $exception) {
                $this->addError('parse', $exception->getMessage());
            }
        }
        $reader->close();

        if ($batch) {
            $this->processBatch($batch);
        }
    }

    private function readBySimpleXmlFallback(): void
    {
        $xml = simplexml_load_file($this->filePath, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        if (!$xml) {
            throw new RuntimeException('Cannot parse XML file: ' . $this->filePath);
        }

        $batch = [];
        foreach ($xml->{'Каталог'}->{'Товары'}->{'Товар'} as $node) {
            try {
                $batch[] = $this->parseProduct($node);
                if (count($batch) >= $this->batchSize) {
                    $this->processBatch($batch);
                    $batch = [];
                }
            } catch (Throwable $exception) {
                $this->addError('parse', $exception->getMessage());
            }
        }

        if ($batch) {
            $this->processBatch($batch);
        }
    }

    private function processBatch(array $batch): void
    {
        foreach ($batch as $product) {
            $connection = Application::getConnection();
            $connection->startTransaction();

            try {
                $elementId = $this->findElementId($product['article']);
                if ($elementId > 0) {
                    $changed = $this->updateProduct($elementId, $product);
                    $this->seenElementIds[$elementId] = true;
                    $this->stats[$changed ? 'updated' : 'skipped']++;
                } else {
                    $elementId = $this->createProduct($product);
                    $this->seenElementIds[$elementId] = true;
                    $this->stats['created']++;
                }

                $connection->commitTransaction();
            } catch (Throwable $exception) {
                $connection->rollbackTransaction();
                $this->addError($product['article'] ?: 'unknown', $exception->getMessage());
            }
        }
    }

    private function parseProduct(SimpleXMLElement $node): array
    {
        $article = $this->firstText($node, ['Артикул', 'Ид', 'XML_ID']);
        $name = $this->firstText($node, ['Наименование', 'Название']);

        if ($article === '') {
            throw new RuntimeException('Product article is empty');
        }
        if ($name === '') {
            throw new RuntimeException('Product name is empty for article ' . $article);
        }

        $brand = $this->firstText($node, ['Бренд']);
        if ($brand === '') {
            $brand = $this->requisite($node, ['Бренд', 'Brand']);
        }

        $sectionCode = $this->groupCode($node);
        $sectionName = $this->requisite($node, ['Раздел', 'Категория']);

        return [
            'article' => $article,
            'name' => $name,
            'code' => $this->code($name . '-' . $article),
            'description' => $this->firstText($node, ['Описание']),
            'brand' => $brand,
            'brand_country' => $this->requisite($node, ['Страна', 'Страна производителя']),
            'price' => $this->number($this->price($node)),
            'stock' => (int)$this->number($this->firstText($node, ['Количество', 'Остаток'])),
            'section_code' => $sectionCode,
            'section_name' => $sectionName ?: $sectionCode,
            'compatibility' => $this->compatibility($node),
        ];
    }

    private function createProduct(array $product): int
    {
        $fields = $this->elementFields($product);
        $fields['CODE'] = $this->uniqueCode($product['code']);

        $element = new CIBlockElement();
        $elementId = (int)$element->Add($fields);
        if ($elementId <= 0) {
            throw new RuntimeException($element->LAST_ERROR);
        }

        $this->setProperties($elementId, $product);
        $this->rememberElement($elementId, $product['article']);

        return $elementId;
    }

    private function updateProduct(int $elementId, array $product): bool
    {
        $current = ElementTable::getByPrimary($elementId, [
            'select' => ['ID', 'ACTIVE', 'XML_ID', 'NAME', 'IBLOCK_SECTION_ID', 'PREVIEW_TEXT', 'DETAIL_TEXT'],
        ])->fetch();

        if (!$current) {
            throw new RuntimeException('Element not found: ' . $elementId);
        }

        $target = $this->elementFields($product);
        unset($target['IBLOCK_ID'], $target['CODE']);

        $fieldChanges = [];
        foreach ($target as $field => $value) {
            if ((string)($current[$field] ?? '') !== (string)$value) {
                $fieldChanges[$field] = $value;
            }
        }

        $changed = false;
        if ($fieldChanges) {
            $element = new CIBlockElement();
            if (!$element->Update($elementId, $fieldChanges)) {
                throw new RuntimeException($element->LAST_ERROR);
            }
            $changed = true;
        }

        if ($this->setProperties($elementId, $product)) {
            $changed = true;
        }

        $this->rememberElement($elementId, $product['article']);

        return $changed;
    }

    private function elementFields(array $product): array
    {
        $sectionId = $this->sectionId($product['section_code'], $product['section_name']);

        $fields = [
            'IBLOCK_ID' => $this->catalogIblockId,
            'ACTIVE' => 'Y',
            'XML_ID' => $product['article'],
            'NAME' => $product['name'],
            'CODE' => $product['code'],
            'PREVIEW_TEXT' => $product['description'],
            'DETAIL_TEXT' => $product['description'],
        ];

        if ($sectionId > 0) {
            $fields['IBLOCK_SECTION_ID'] = $sectionId;
        }

        return $fields;
    }

    private function setProperties(int $elementId, array $product): bool
    {
        $brandId = $product['brand'] !== '' ? $this->brandId($product['brand'], $product['brand_country']) : false;
        $compatibility = $this->modelSectionIds($product['compatibility']);

        $target = [
            'ARTICLE' => $product['article'],
            'BRAND' => $brandId,
            'PRICE' => $product['price'],
            'STOCK' => $product['stock'],
            'COMPATIBILITY' => $compatibility,
        ];

        $current = $this->properties($elementId);
        $changes = [];

        foreach ($target as $code => $value) {
            if (!$this->sameProperty($current[$code] ?? [], $value)) {
                $changes[$code] = $value;
            }
        }

        if (!$changes) {
            return false;
        }

        CIBlockElement::SetPropertyValuesEx($elementId, $this->catalogIblockId, $changes);
        return true;
    }

    private function deactivateMissingProducts(): void
    {
        $result = ElementTable::getList([
            'filter' => ['=IBLOCK_ID' => $this->catalogIblockId, '=ACTIVE' => 'Y'],
            'select' => ['ID'],
            'order' => ['ID' => 'ASC'],
        ]);

        while ($row = $result->fetch()) {
            $id = (int)$row['ID'];
            if (isset($this->seenElementIds[$id])) {
                continue;
            }

            $element = new CIBlockElement();
            if ($element->Update($id, ['ACTIVE' => 'N'])) {
                $this->stats['deactivated']++;
            } else {
                $this->addError((string)$id, $element->LAST_ERROR);
            }
        }
    }

    private function loadExistingElements(): void
    {
        $result = ElementTable::getList([
            'filter' => ['=IBLOCK_ID' => $this->catalogIblockId],
            'select' => ['ID', 'XML_ID'],
            'order' => ['ID' => 'ASC'],
        ]);

        while ($row = $result->fetch()) {
            $id = (int)$row['ID'];
            $xmlId = trim((string)$row['XML_ID']);
            if ($xmlId !== '') {
                $this->existingByXmlId[$xmlId] = $id;
            }
        }

        $legacy = CIBlockElement::GetList(
            [],
            ['IBLOCK_ID' => $this->catalogIblockId, 'CHECK_PERMISSIONS' => 'N'],
            false,
            false,
            ['ID', 'PROPERTY_ARTICLE']
        );
        while ($row = $legacy->Fetch()) {
            $article = trim((string)$row['PROPERTY_ARTICLE_VALUE']);
            if ($article !== '') {
                $this->existingByArticle[$article] = (int)$row['ID'];
            }
        }
    }

    private function loadBrands(): void
    {
        $result = ElementTable::getList([
            'filter' => ['=IBLOCK_ID' => $this->brandsIblockId, '=ACTIVE' => 'Y'],
            'select' => ['ID', 'NAME'],
            'order' => ['NAME' => 'ASC'],
        ]);

        while ($row = $result->fetch()) {
            $this->brandCache[mb_strtolower((string)$row['NAME'])] = (int)$row['ID'];
        }
    }

    private function findElementId(string $article): int
    {
        return $this->existingByXmlId[$article] ?? $this->existingByArticle[$article] ?? 0;
    }

    private function rememberElement(int $elementId, string $article): void
    {
        $this->existingByXmlId[$article] = $elementId;
        $this->existingByArticle[$article] = $elementId;
    }

    private function brandId(string $name, string $country): int
    {
        $key = mb_strtolower($name);
        if (isset($this->brandCache[$key])) {
            return $this->brandCache[$key];
        }

        $element = new CIBlockElement();
        $brandId = (int)$element->Add([
            'IBLOCK_ID' => $this->brandsIblockId,
            'ACTIVE' => 'Y',
            'XML_ID' => $this->code($name),
            'NAME' => $name,
            'CODE' => $this->uniqueCode($this->code($name), $this->brandsIblockId),
        ]);

        if ($brandId <= 0) {
            throw new RuntimeException('Cannot create brand ' . $name . ': ' . $element->LAST_ERROR);
        }

        if ($country !== '') {
            CIBlockElement::SetPropertyValuesEx($brandId, $this->brandsIblockId, ['COUNTRY' => $country]);
        }

        return $this->brandCache[$key] = $brandId;
    }

    private function sectionId(string $code, string $name): int
    {
        if ($code === '' && $name === '') {
            return 0;
        }

        $key = $code ?: mb_strtolower($name);
        if (isset($this->sectionCache[$key])) {
            return $this->sectionCache[$key];
        }

        $filter = ['=IBLOCK_ID' => $this->catalogIblockId];
        if ($code !== '') {
            $filter['=CODE'] = $code;
        } else {
            $filter['=NAME'] = $name;
        }

        $row = SectionTable::getList(['filter' => $filter, 'select' => ['ID'], 'limit' => 1])->fetch();
        if ($row) {
            return $this->sectionCache[$key] = (int)$row['ID'];
        }

        $result = SectionTable::add([
            'IBLOCK_ID' => $this->catalogIblockId,
            'ACTIVE' => 'Y',
            'NAME' => $name ?: $code,
            'CODE' => $code ?: $this->code($name),
        ]);

        if (!$result->isSuccess()) {
            throw new RuntimeException('Cannot create section ' . ($name ?: $code) . ': ' . implode('; ', $result->getErrorMessages()));
        }

        return $this->sectionCache[$key] = (int)$result->getId();
    }

    private function modelSectionIds(array $models): array
    {
        $ids = [];
        foreach ($models as $model) {
            $model = trim($model);
            if ($model === '') {
                continue;
            }

            $key = mb_strtolower($model);
            if (!isset($this->modelCache[$key])) {
                $filter = ['=IBLOCK_ID' => $this->modelsIblockId];
                if (preg_match('/^[a-z0-9_-]+$/i', $model)) {
                    $filter['=CODE'] = $model;
                } else {
                    $filter['=NAME'] = $model;
                }

                $row = SectionTable::getList(['filter' => $filter, 'select' => ['ID'], 'limit' => 1])->fetch();
                if (!$row) {
                    $add = SectionTable::add([
                        'IBLOCK_ID' => $this->modelsIblockId,
                        'ACTIVE' => 'Y',
                        'NAME' => $model,
                        'CODE' => $this->code($model),
                    ]);
                    if (!$add->isSuccess()) {
                        throw new RuntimeException('Cannot create model section ' . $model . ': ' . implode('; ', $add->getErrorMessages()));
                    }
                    $this->modelCache[$key] = (int)$add->getId();
                } else {
                    $this->modelCache[$key] = (int)$row['ID'];
                }
            }

            $ids[] = $this->modelCache[$key];
        }

        return array_values(array_unique($ids));
    }

    private function properties(int $elementId): array
    {
        $result = [];
        $props = CIBlockElement::GetProperty($this->catalogIblockId, $elementId, ['sort' => 'asc'], []);
        while ($prop = $props->Fetch()) {
            if ($prop['VALUE'] !== null && $prop['VALUE'] !== '') {
                $result[$prop['CODE']][] = $prop['VALUE'];
            }
        }

        return $result;
    }

    private function sameProperty(array $current, $target): bool
    {
        if (is_array($target)) {
            $left = array_map('intval', $current);
            $right = array_map('intval', $target);
            sort($left);
            sort($right);
            return $left === $right;
        }

        if (is_numeric($target)) {
            return (float)($current[0] ?? 0) === (float)$target;
        }

        return (string)($current[0] ?? '') === (string)$target;
    }

    private function getIblockId(string $code): int
    {
        $row = IblockTable::getList([
            'filter' => ['=CODE' => $code],
            'select' => ['ID'],
            'limit' => 1,
        ])->fetch();

        if (!$row) {
            throw new RuntimeException('Iblock not found: ' . $code);
        }

        return (int)$row['ID'];
    }

    private function firstText(SimpleXMLElement $node, array $names): string
    {
        foreach ($names as $name) {
            if (isset($node->{$name}) && trim((string)$node->{$name}) !== '') {
                return trim((string)$node->{$name});
            }
        }

        return '';
    }

    private function requisite(SimpleXMLElement $node, array $names): string
    {
        if (!isset($node->{'ЗначенияРеквизитов'}->{'ЗначениеРеквизита'})) {
            return '';
        }

        foreach ($node->{'ЗначенияРеквизитов'}->{'ЗначениеРеквизита'} as $item) {
            $name = trim((string)$item->{'Наименование'});
            if (in_array($name, $names, true)) {
                return trim((string)$item->{'Значение'});
            }
        }

        return '';
    }

    private function groupCode(SimpleXMLElement $node): string
    {
        if (isset($node->{'Группы'}->{'Ид'})) {
            return trim((string)$node->{'Группы'}->{'Ид'});
        }

        return $this->firstText($node, ['Группа', 'Раздел', 'Категория']);
    }

    private function price(SimpleXMLElement $node): string
    {
        if (isset($node->{'Цены'}->{'Цена'})) {
            foreach ($node->{'Цены'}->{'Цена'} as $price) {
                if (isset($price->{'ЦенаЗаЕдиницу'})) {
                    return trim((string)$price->{'ЦенаЗаЕдиницу'});
                }
            }
        }

        return $this->firstText($node, ['Цена']);
    }

    private function compatibility(SimpleXMLElement $node): array
    {
        $values = [];

        if (isset($node->{'Совместимость'}->{'Модель'})) {
            foreach ($node->{'Совместимость'}->{'Модель'} as $model) {
                $code = trim((string)$model['Код']);
                $values[] = $code ?: trim((string)$model);
            }
        } elseif (isset($node->{'Совместимость'})) {
            $values = preg_split('/[,;|]+/u', trim((string)$node->{'Совместимость'})) ?: [];
        }

        $requisite = $this->requisite($node, ['Совместимость']);
        if ($requisite !== '') {
            $values = array_merge($values, preg_split('/[,;|]+/u', $requisite) ?: []);
        }

        return array_values(array_filter(array_map('trim', $values)));
    }

    private function number(string $value): float
    {
        $value = str_replace(["\xc2\xa0", ' '], '', $value);
        $value = str_replace(',', '.', $value);
        return is_numeric($value) ? (float)$value : 0.0;
    }

    private function code(string $value): string
    {
        $code = CUtil::translit($value, 'ru', [
            'replace_space' => '-',
            'replace_other' => '-',
            'change_case' => 'L',
        ]);
        $code = trim(preg_replace('/-+/', '-', $code), '-');

        return $code !== '' ? $code : 'item-' . md5($value);
    }

    private function uniqueCode(string $baseCode, ?int $iblockId = null): string
    {
        $iblockId = $iblockId ?: $this->catalogIblockId;
        $code = $baseCode;
        $index = 1;

        while (ElementTable::getList([
            'filter' => ['=IBLOCK_ID' => $iblockId, '=CODE' => $code],
            'select' => ['ID'],
            'limit' => 1,
        ])->fetch()) {
            $index++;
            $code = $baseCode . '-' . $index;
        }

        return $code;
    }

    private function resolvePath(string $path): string
    {
        if (preg_match('~^[A-Z]:[\\\\/]~i', $path)) {
            return $path;
        }

        if (str_starts_with($path, $_SERVER['DOCUMENT_ROOT'])) {
            return $path;
        }

        if (str_starts_with($path, '/')) {
            return $_SERVER['DOCUMENT_ROOT'] . $path;
        }

        return $_SERVER['DOCUMENT_ROOT'] . '/' . $path;
    }

    private function addError(string $item, string $message): void
    {
        $this->stats['errors'][] = [
            'item' => $item,
            'message' => $message,
        ];
    }

    private function writeLog(): void
    {
        $dir = $_SERVER['DOCUMENT_ROOT'] . '/upload/1c_import/logs';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $payload = [
            'finished_at' => date('c'),
            'file' => $this->filePath,
            'batch_size' => $this->batchSize,
            'stats' => $this->stats,
        ];

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        file_put_contents($dir . '/import.log', $json . PHP_EOL, FILE_APPEND);
        file_put_contents($dir . '/import_' . date('Ymd_His') . '.json', $json);
    }
}

try {
    $importer = new AutopartsCommerceMlImporter(getopt('', ['file::', 'batch-size::']) ?: []);
    $result = $importer->run();

    echo 'created=' . $result['created'] . PHP_EOL;
    echo 'updated=' . $result['updated'] . PHP_EOL;
    echo 'skipped=' . $result['skipped'] . PHP_EOL;
    echo 'deactivated=' . $result['deactivated'] . PHP_EOL;
    echo 'errors=' . count($result['errors']) . PHP_EOL;
    echo 'duration=' . $result['duration'] . 's' . PHP_EOL;
} catch (Throwable $exception) {
    fwrite(STDERR, 'Import failed: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
