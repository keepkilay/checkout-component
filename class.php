<?php
use Bitrix\Iblock\SectionTable;
use Bitrix\Main\ErrorCollection;
use Bitrix\Main\Errorable;
use Bitrix\Main\Localization\Loc as Loc;
use Bitrix\Main\Loader;
use Bitrix\Main\ORM\Query\Query;

if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();

class checkoutComponent extends \CBitrixComponent implements \Bitrix\Main\Engine\Contract\Controllerable, \Bitrix\Main\Errorable
{
    protected $cacheKeys = [];

    private $arProperties = [];
    private $arErrors = [];
    private $arRequiredFields = [];
    private $arIblockProps = [];
    private $arIblockLinks = [];
    private $errorCollection = [];

    private $rowsPerPage = 5;
    protected $navParams = array();
    protected $returned;

    public function configureActions()
    {
        return [];
    }

    public function onIncludeComponentLang()
    {
        $this->includeComponentLang(basename(__FILE__));
        Loc::loadMessages(__FILE__);
    }

    public function onPrepareComponentParams($params)
    {
        $result = $params;
        if ($params['PAGE_SIZE'])
            $this->rowsPerPage = $params['PAGE_SIZE'];
        return $result;
    }

    protected function readDataFromCache()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            return false;
        }

        global $USER;
        if ($this->arParams['CACHE_TYPE'] == 'N') return false;

        if (is_array($this->cacheAddon))
            $this->cacheAddon[] = $USER->GetUserGroupArray();
        else
            $this->cacheAddon = array($USER->GetUserGroupArray());

        return !($this->startResultCache(false, $this->cacheAddon, md5(serialize($this->arParams))));
    }

    protected function putDataToCache()
    {
        if (is_array($this->cacheKeys) && sizeof($this->cacheKeys) > 0) {
            $this->SetResultCacheKeys($this->cacheKeys);
        }
    }

    protected function abortDataCache()
    {
        $this->AbortResultCache();
    }

    protected function endCache()
    {
        if ($this->arParams['CACHE_TYPE'] == 'N')
            return false;

        $this->endResultCache();
    }

    protected function checkModules()
    {
        if (!Loader::includeModule('iblock'))
            throw new Main\LoaderException(Loc::getMessage('STANDARD_ELEMENTS_LIST_CLASS_IBLOCK_MODULE_NOT_INSTALLED'));
    }

    protected function executeProlog() {}
    protected function checkParams() {}
    protected function executeEpilog() {}

    // -------------------------
    // Helpers
    // -------------------------
    private static function normNumber($v): float
    {
        $s = trim((string)$v);
        $s = str_replace(["\xC2\xA0", ' '], '', $s);
        $s = str_replace(',', '.', $s);
        return (float)$s;
    }

    private static function getOrderIblockId(int $orderId): int
    {
        $row = \CIBlockElement::GetByID($orderId)->GetNext();
        return (int)($row['IBLOCK_ID'] ?? 0);
    }

    private static function getPropNumByCodes(int $iblockId, int $orderId, array $codes, ?string &$src = null): float
    {
        foreach ($codes as $code) {
            $rs = \CIBlockElement::GetProperty($iblockId, $orderId, [], ['CODE' => $code]);
            if ($pr = $rs->GetNext()) {
                $val = $pr['VALUE'] ?? null;
                if (is_array($val)) { $val = reset($val); }
                $src = $code;
                return self::normNumber($val);
            }
        }
        $src = null;
        return 0.0;
    }

    private static function getLang(): string
    {
        $langObj = class_exists('Localization') ? Localization::getInstance() : null;
        $lang    = $langObj ? $langObj->getLanguage() : 'RU';
        $lang = (string)$lang;
        return $lang !== '' ? $lang : 'RU';
    }

    private static function logLine(string $tag, array $data): void
    {
        $line = '[' . date('Y-m-d H:i:s') . "] $tag " . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
        @file_put_contents($_SERVER['DOCUMENT_ROOT'] . '/upload/siu_checkout.log', $line, FILE_APPEND);
    }

    private static function deliveryKeyForLang(string $lang): string
    {
        $lang = strtoupper($lang);
        if ($lang === 'RU') return 'PROPERTY_DELIVERY_PRICE_VALUE';
        // PROPERTY_DELIVERY_PRICE_EN_VALUE / NL / FR
        return 'PROPERTY_DELIVERY_PRICE_' . $lang . '_VALUE';
    }

    private function createUpdateOrder($basketArray, $userIp)
    {
        $el = new \CIBlockElement;
        $orderId = null;

        $arSelect = array("ID", "IBLOCK_ID", "NAME");
        $arFilter = array(
            "IBLOCK_ID" => $this->arParams['ORDERS_IBLOCK_ID'],
            'PROPERTY_USER_IP' => $userIp,
            'PROPERTY_CONFIRMED_ORDER' => false,
            "ACTIVE" => "Y"
        );
        $res = \CIBlockElement::GetList(array(), $arFilter, false, false, $arSelect);
        if ($ob = $res->GetNext()) {
            $orderId = (int)$ob['ID'];
        }

        $PROP = array();
        $PROP['USER_IP'] = $userIp;

        if ($orderId) {
            unset($PROP['ORDER_PRICE'], $PROP['ORDER_PRICE__EN'], $PROP['ORDER_PRICE__NL'], $PROP['ORDER_PRICE__FR']);
        } else {
            $PROP['DELIVERY_PRICE'] = '';
        }

        $items = [];
        foreach ($basketArray as $item) {
            if ($orderId) {
                BasketTable::update($item['ID'], ['ORDER_ID' => $orderId]);
            }

            $PROP['ORDER_PRICE'] = $PROP['ORDER_PRICE'] + ($item['PRICE'] * $item['QUANTITY']);
            $PROP['ORDER_PRICE_ORIGIN'] = $PROP['ORDER_PRICE'];
            $PROP['ORDER_GOODS'][] = $item['ITEM_ID'];

            $PROP['ORDER_PRICE__EN'] = $PROP['ORDER_PRICE__EN'] + ($item['PRICE_EN'] * $item['QUANTITY']);
            $PROP['ORDER_PRICE_ORIGIN__EN'] = $PROP['ORDER_PRICE__EN'];

            $PROP['ORDER_PRICE__NL'] = $PROP['ORDER_PRICE__NL'] + ($item['PRICE_NL'] * $item['QUANTITY']);
            $PROP['ORDER_PRICE_ORIGIN__NL'] = $PROP['ORDER_PRICE__NL'];

            $PROP['ORDER_PRICE__FR'] = $PROP['ORDER_PRICE__FR'] + ($item['PRICE_FR'] * $item['QUANTITY']);
            $PROP['ORDER_PRICE_ORIGIN__FR'] = $PROP['ORDER_PRICE__FR'];

            $items[] = [
                'ID'       => $item['ITEM_ID'],
                'NAME'     => checkoutComponent::getElementNamesByIds($item['ITEM_ID']),
                'PRICE'    => $item['PRICE'],
                'QUANTITY' => $item['QUANTITY']
            ];
        }

        $PROP['ORDER_GOODS_JSON'] = json_encode($items, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_NUMERIC_CHECK);

        if (empty($orderId)) {
            $arLoadProductArray = array(
                'IBLOCK_ID'       => $this->arParams['ORDERS_IBLOCK_ID'],
                'PROPERTY_VALUES' => $PROP,
                'NAME'            => $userIp,
                'ACTIVE'          => 'Y',
            );

            if ($id = $el->Add($arLoadProductArray)) {
                foreach ($basketArray as $item) {
                    BasketTable::update($item['ID'], ['ORDER_ID' => $id]);
                }
                return (int)$id;
            } else {
                throw new \Exception('Ошибка при формировании заказа');
            }
        } else {
            CIBlockElement::SetPropertyValuesEx($orderId, $this->arParams['ORDERS_IBLOCK_ID'], $PROP);
            return $orderId;
        }
    }

    private static function goToPay($order, $test = 1)
    {
        if (empty(ROBOCASSA_SHOP_ID) || empty(ROBOCASSA_PASS)) {
            throw new \Exception('Параметры для оплаты не найдены');
        }

        $orderId = (int)($order['ID'] ?? 0);
        if ($orderId <= 0) {
            throw new \Exception('Не удалось определить ID заказа');
        }

        $iblockId = self::getOrderIblockId($orderId);
        if ($iblockId <= 0) {
            throw new \Exception('Не удалось определить инфоблок заказа');
        }

        $src = null;
        $payRub = self::getPropNumByCodes($iblockId, $orderId, ['ORDER_PRICE'], $src);

        if ($payRub <= 0) {
            self::logLine('PAY_ERROR', [
                'orderId' => $orderId,
                'reason'  => 'ORDER_PRICE empty or <= 0',
                'src'     => $src,
                'payRub'  => $payRub,
            ]);
            throw new \Exception('Некорректная сумма к оплате (ORDER_PRICE пустой или <= 0).');
        }

        $out_sum = number_format($payRub, 2, '.', '');

        $itemsData = $order['ITEMS_DATA'] ?? [];
        if (empty($itemsData)) {
            $itemsData = self::getItems($orderId);
        }

        $totalSum = 0.0;
        foreach ($itemsData as $it) { $totalSum += (float)$it['sum']; }

        $items = [];
        if ($totalSum <= 0) {
            $name = $itemsData[0]['name']['NAME'] ?? 'Товар';
            $qty  = max(1, (int)($itemsData[0]['quantity'] ?? 1));
            $items[] = ['name' => $name, 'quantity' => $qty, 'sum' => (float)$out_sum, 'tax' => 'none'];
        } else {
            $k = (float)$out_sum / $totalSum;
            $acc = 0.0;

            foreach ($itemsData as $it) {
                $s = round((float)$it['sum'] * $k, 2);
                $items[] = [
                    'name'     => $it['name']['NAME'],
                    'quantity' => (int)$it['quantity'],
                    'sum'      => $s,
                    'tax'      => 'none',
                ];
                $acc += $s;
            }

            $diff = round((float)$out_sum - $acc, 2);
            if (abs($diff) > 0.001 && isset($items[0])) {
                $items[0]['sum'] = round($items[0]['sum'] + $diff, 2);
            }
        }

        $receipt = json_encode(['sno' => 'osn', 'items' => $items], JSON_UNESCAPED_UNICODE);

        $promo = '';
        $rsP = \CIBlockElement::GetProperty($iblockId, $orderId, [], ['CODE' => 'PROMOCODE']);
        if ($pr = $rsP->GetNext()) { $promo = (string)($pr['VALUE'] ?? ''); }

        self::logLine('PAY', [
            'orderId' => $orderId,
            'payRub'  => $payRub,
            'out_sum' => $out_sum,
            'promo'   => $promo,
            'src'     => $src,
        ]);

        $mrh_login = ROBOCASSA_SHOP_ID;
        $mrh_pass1 = ROBOCASSA_PASS;
        $inv_id    = $orderId;
        $inv_desc  = 'description';

        $crc = md5("$mrh_login:$out_sum:$inv_id:$receipt:$mrh_pass1");

        $url = "https://auth.robokassa.ru/Merchant/Index.aspx"
            . "?MrchLogin={$mrh_login}"
            . "&OutSum={$out_sum}"
            . "&InvId={$inv_id}"
            . "&Desc={$inv_desc}"
            . "&SignatureValue=" . urlencode($crc)
            . "&Receipt=" . urlencode($receipt);

        self::logLine('RK_URL', ['orderId' => $orderId, 'url' => $url]);

        header("Location: $url");
        exit;
    }

    private static function saveForm($iblockId, $userIp)
    {
        $orderId = (int)($_POST['ORDER_ID'] ?? 0);

        if ($orderId <= 0) {
            throw new \Bitrix\Main\SystemException('Не удалось определить заказ. Обновите страницу.');
        }

        $arSelect = ["ID", "IBLOCK_ID", "NAME"];
        $res = CIBlockElement::GetList([], [
            "IBLOCK_ID" => $iblockId,
            "ID"        => $orderId,
            "ACTIVE"    => "Y"
        ], false, false, $arSelect);

        $ob = $res ? $res->GetNextElement() : false;

        if (!$ob) {
            throw new \Bitrix\Main\SystemException('Черновик заказа не найден.');
        }

        $order = $ob->GetFields();
        $order['PROPERTIES'] = $ob->GetProperties();

        $confirmed = 0;
        $db_enum_list = CIBlockProperty::GetPropertyEnum('CONFIRMED_ORDER', [], ["IBLOCK_ID" => $iblockId]);
        while ($ar_enum_list = $db_enum_list->GetNext()) {
            if ($ar_enum_list['VALUE'] === 'Да') {
                $confirmed = $ar_enum_list['ID'];
                break;
            }
        }

        $PROPS = [
            "EMAIL"      => trim((string)($_POST['EMAIL'] ?? '')),
            "NAME"       => trim((string)($_POST['NAME'] ?? '')),
            "SURNAME"    => trim((string)($_POST['SURNAME'] ?? '')),
            "LASTNAME"   => trim((string)($_POST['LASTNAME'] ?? '')),
            "PHONE"      => trim((string)($_POST['PHONE'] ?? '')),
            "COUNTRY"    => trim((string)($_POST['COUNTRY'] ?? '')),
            "CITY"       => trim((string)($_POST['CITY'] ?? '')),
            "INDEX"      => trim((string)($_POST['INDEX'] ?? '')),
            "STREET"     => trim((string)($_POST['STREET'] ?? '')),
            "HOUSE"      => trim((string)($_POST['HOUSE'] ?? '')),
            "BUILD"      => trim((string)($_POST['BUILD'] ?? '')),
            "APARTAMENT" => trim((string)($_POST['APARTAMENT'] ?? '')),
            "DELIVERY"   => isset($_POST['delivery']) ? $_POST['delivery'] : '',
            "CONFIRMED_ORDER" => $confirmed,
        ];

        global $USER;
        $userId = is_object($USER) ? (int)$USER->GetID() : 0;
        $userLogin = (is_object($USER) && method_exists($USER, 'GetLogin')) ? $USER->GetLogin() : '';

        if ($userId > 0) {
            $PROPS['USER_ID'] = $userId;
        }

        CIBlockElement::SetPropertyValuesEx($orderId, $iblockId, $PROPS);

        $order['ITEMS_DATA'] = checkoutComponent::getItems($orderId);

        $allowAutoPay = ($userId > 0) ? self::isUserAllowedInternalAutopay($userId) : false;

        if ($userId > 0 && $allowAutoPay) {

            self::autoPayOrderForAmoTest($orderId, $iblockId);

            LocalRedirect('/checkout/success_amotest/?ORDER_ID=' . $orderId);
            exit;
        }

        self::goToPay($order, 1);
    }

    private static function getItems(int $orderId): array
    {
        $select = ['ID', 'ORDER_GOODS_JSON'];
        $filter = ['=ID' => $orderId];

        $elementEntity = \Bitrix\Iblock\Elements\ElementOrdersTable::getEntity();

        $query = new Query($elementEntity);
        $query->setSelect($select)
            ->setFilter($filter)
            ->exec();

        $element = $query->fetchObject();
        $dataJson = $element->get('ORDER_GOODS_JSON') ? $element->get('ORDER_GOODS_JSON')->getValue() : '';

        if (empty($dataJson)) {
            return [];
        }

        $items = json_decode($dataJson, true);
        if (!is_array($items)) return [];

        $itemsData = [];

        foreach ($items as $item) {
            $price = (float)($item['PRICE'] ?? 0);
            $qty   = (int)($item['QUANTITY'] ?? 1);

            $itemsData[] = [
                'name'     => checkoutComponent::getItemDescription((int)$item['ID'], $price),
                'quantity' => $qty,
                'sum'      => round($price * $qty, 2),
            ];
        }

        return $itemsData;
    }

    private static function getItemDescription(int $id, $price): array
    {
        $select = ['ID', 'NAME', 'PRICE', 'IBLOCK_SECTION_ID', 'NALOG_DESCRIPTION'];
        $filter = ['=ID' => $id];

        $elementEntity = \Bitrix\Iblock\Elements\ElementMainCatalogTable::getEntity();
        $query = new Query($elementEntity);
        $query->setSelect($select)->setFilter($filter)->exec();

        $element = $query->fetchObject();

        $priceDescription = '';

        if ($element && $element->get('PRICE')) {
            foreach ($element->get('PRICE')->getAll() as $elementPrice) {
                if ((int)$elementPrice->getValue() === (int)$price) {
                    $priceDescription = $elementPrice->getDescription();
                    break;
                }
            }
        }

        if ($priceDescription !== '') {
            $priceDescription = ' ' . $priceDescription . 'мл';
        }

        $nalogDescription = $element->get('NALOG_DESCRIPTION')
            ? $element->get('NALOG_DESCRIPTION')->getValue()
            : false;

        if ($priceDescription !== '' && $nalogDescription) {
            $nalogDescription = $nalogDescription . $priceDescription;
        }

        if (!$nalogDescription) {
            $iblockSectionId = $element->get('IBLOCK_SECTION_ID');
            $sectionName = $iblockSectionId ? (checkoutComponent::getSectionNameById($iblockSectionId) . ' ') : '';
            $nalogDescription = $sectionName . $element->get('NAME') . $priceDescription;
        }

        return ['NAME' => $nalogDescription];
    }

    private static function getSectionNameById(int $sectionId): ?string
    {
        if (!Loader::includeModule('iblock')) {
            return null;
        }
        $sectionName = null;
        $result = SectionTable::getList([
            'select' => ['NAME'],
            'filter' => [
                '=IBLOCK_ID' => 17,
                '=ID'        => $sectionId,
            ],
        ]);

        if ($section = $result->fetch()) {
            $sectionName = $section['NAME'];
        }
        return $sectionName;
    }

    private static function getElementNamesByIds(int $id)
    {
        if (!CModule::IncludeModule('iblock')) {
            throw new Exception('Модуль iblock не подключен');
        }
        $filter = ['ID' => $id];
        $select = ['NAME'];
        $res = CIBlockElement::GetList([], $filter, false, false, $select);
        $element = $res->Fetch();
        return $element['NAME'] ?? '';
    }

    protected function validateFields($post)
    {
        $requiredFields = [
            "EMAIL","NAME","SURNAME","PHONE","COUNTRY",
            "CITY","INDEX","STREET","HOUSE",
        ];

        foreach ($requiredFields as $code) {
            if (!isset($post[$code])) return false;

            if ($code === 'COUNTRY') {
                if (!ctype_digit((string)$post['COUNTRY']) || (int)$post['COUNTRY'] <= 0) {
                    return false;
                }
            } else {
                $v = trim((string)$post[$code]);
                if ($v === '' || $v === 'Не выбрана' || $v === '(выберите город)') return false;
            }
        }
        return true;
    }

    protected function getResult(): array
    {
        if (empty($this->arParams['CATALOG_IBLOCK_ID'])
            || empty($this->arParams['CHECKOUT_COUNTRIES_IBLOCK_ID'])
            || empty($this->arParams['ORDERS_IBLOCK_ID'])) {
            throw new Exception('Идентификаторы инфоблоков не найдены');
        }

        if (!class_exists('BasketTable'))
            throw new Exception('Ошибка при загрузке корзины сlass do not exist');

        if (!class_exists('Helper'))
            throw new Exception('Ошибка при загрузке корзины сlass do not exist');

        $lang = Localization::notDefaultLang();
        $langCode = self::getLang();

        $userIp = Helper::get_IP_address();
        $this->arResult = [];

        // корзина
        $arrayGoods = [];
        $basketItems = [];
        $basketObj = BasketTable::getList([
            'select' => ['ID','USER_ID','ITEM_ID','PAID','SIZE','PRICE','PRICE_EN','PRICE_FR','PRICE_NL','QUANTITY'],
            'filter' => ['USER_ID' => $userIp, 'PAID' => 0]
        ]);
        while ($arBasket = $basketObj->fetch()) {
            $this->arResult['ITEMS'][$arBasket['ID']] = $arBasket;
            $arrayGoods[$arBasket['ID']] = $arBasket['ITEM_ID'];
            $basketItems[] = $arBasket;
        }

        if (empty($basketItems)) {
            LocalRedirect('/catalog/');
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->createUpdateOrder($basketItems, $userIp);
        }

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            if (!check_bitrix_sessid()) {
                $this->arResult['VALIDATE_ERROR'] = 1;
                $this->arResult['ERROR_TEXT'] = 'Сессия истекла. Обновите страницу.';
            } else {
                $isValid = $this->validateFields($_POST);
                if (!$isValid) {
                    $this->arResult['VALIDATE_ERROR'] = 1;
                    $this->arResult['ERROR_TEXT'] = 'Заполните все обязательные поля.';
                } else {
                    $countryId = (int)$_POST['COUNTRY'];
                    $country   = $this->getCountryById($countryId);

                    if (!$country || !$this->isCountryAllowed($country)) {
                        $this->arResult['VALIDATE_ERROR'] = 2;
                        $this->arResult['ERROR_TEXT'] = 'Доставка в выбранную страну недоступна.';
                    } else {
                        try {
                            self::saveForm($this->arParams['ORDERS_IBLOCK_ID'], $userIp);
                            $this->arResult['VALIDATE_ERROR'] = 0;
                            return $this->arResult;
                        } catch (\Throwable $e) {
                            $this->arResult['VALIDATE_ERROR'] = 1;
                            $this->arResult['ERROR_TEXT'] = $e->getMessage();
                        }
                    }
                }
            }
        }

        // обновляем список товаров
        $arrayGoods = [];
        $basketObj = BasketTable::getList([
            'select' => ['ID', 'USER_ID', 'ITEM_ID', 'PAID', 'SIZE', 'PRICE', 'PRICE_EN', 'PRICE_NL','PRICE_FR','QUANTITY'],
            'filter' => ['USER_ID' => Helper::get_IP_address(), 'PAID' => 0]
        ]);
        while ($arBasket = $basketObj->fetch()) {
            $this->arResult['ITEMS'][$arBasket['ID']] = $arBasket;
            $arrayGoods[$arBasket['ID']] = $arBasket['ITEM_ID'];
        }
        if (empty($this->arResult['ITEMS'])) {
            LocalRedirect('/catalog/');
        }

        // страны
        $countriesData = [];
        $arSelect = array(
            "ID", "IBLOCK_ID", 'NAME',
            'PROPERTY_DELIVERY_PRICE',
            'PROPERTY_DELIVERY_PRICE_EN','PROPERTY_DELIVERY_PRICE_NL','PROPERTY_DELIVERY_PRICE_FR',
            'PROPERTY_NAME__' . $lang
        );
        $rsCountriesObj = CIBlockElement::GetList(array('SORT' => 'ASC'), ['IBLOCK_ID' => $this->arParams['CHECKOUT_COUNTRIES_IBLOCK_ID']], false, false, $arSelect);
        while ($arElemsCountries = $rsCountriesObj->GetNext()) {
            if ($lang && !empty($arElemsCountries['PROPERTY_NAME__' . $lang . '_VALUE'])) {
                $arElemsCountries['NAME'] = $arElemsCountries['PROPERTY_NAME__' . $lang . '_VALUE'];
            }

            $k = self::deliveryKeyForLang($langCode);
            if ($k !== 'PROPERTY_DELIVERY_PRICE_VALUE' && isset($arElemsCountries[$k]) && trim((string)$arElemsCountries[$k]) !== '') {
                $arElemsCountries['PROPERTY_DELIVERY_PRICE_VALUE'] = $arElemsCountries[$k];
            }

            $countriesData[$arElemsCountries['ID']] = $arElemsCountries;
        }

        // заказ
        $order = [];
        $arSelect = array("ID", "IBLOCK_ID", "NAME");
        $arFilter = array(
            "IBLOCK_ID" => $this->arParams['ORDERS_IBLOCK_ID'],
            'PROPERTY_USER_IP' => $userIp,
            'PROPERTY_CONFIRMED_ORDER' => false,
            "ACTIVE" => "Y"
        );
        $res = CIBlockElement::GetList(array(), $arFilter, false, false, $arSelect);
        if ($ob = $res->GetNextElement()) {
            $order = $ob->GetFields();
            $order['PROPERTIES'] = $ob->GetProperties();
        }

        // товары
        $goodsData = [];
        $arSelect = array("ID", "IBLOCK_ID", 'NAME', 'DETAIL_PAGE_URL', 'PREVIEW_PICTURE', 'PROPERTY_NAME__' . $lang, 'PROPERTY_PREVIEW_PICTURE__MOBILE');
        $rsGoodsObj = CIBlockElement::GetList(array('SORT' => 'ASC'), ['IBLOCK_ID' => $this->arParams['CATALOG_IBLOCK_ID'], 'ID' => array_values(array_unique($arrayGoods))], false, false, $arSelect);
        while ($arElems = $rsGoodsObj->GetNext()) {
            if ($lang && !empty($arElems['PROPERTY_NAME__' . $lang . '_VALUE'])) {
                $arElems['NAME'] = $arElems['PROPERTY_NAME__' . $lang . '_VALUE'];
            }
            $goodsData[$arElems['ID']] = $arElems;
            if ($goodsData[$arElems['ID']]['PREVIEW_PICTURE']) {
                $goodsData[$arElems['ID']]['PREVIEW_PICTURE'] = CFile::GetPath($goodsData[$arElems['ID']]['PREVIEW_PICTURE']);
            }
        }

        foreach ($this->arResult['ITEMS'] as $goodId => $item) {
            $this->arResult['ITEMS'][$goodId]['GOOD_DATA'] = $goodsData[$item['ITEM_ID']];
        }

        $this->arResult['PRICE_SUMM']     = $order['PROPERTIES']['ORDER_PRICE']['VALUE'];
        $this->arResult['PRICE_SUMM__EN'] = $order['PROPERTIES']['ORDER_PRICE__EN']['VALUE'];
        $this->arResult['PRICE_SUMM__NL'] = $order['PROPERTIES']['ORDER_PRICE__NL']['VALUE'];
        $this->arResult['PRICE_SUMM__FR'] = $order['PROPERTIES']['ORDER_PRICE__FR']['VALUE'];

        $this->arResult['PROMOCODE']      = $order['PROPERTIES']['PROMOCODE']['VALUE'];
        $this->arResult['ORDER_ID']       = $order['ID'];
        $this->arResult['COUNTRIES']      = $countriesData;

        $this->picturesMobile();

        return $this->arResult;
    }

    private function getCountryById(int $id): ?array
    {
        if ($id <= 0) return null;

        $arSelect = [
            'ID','NAME',
            'PROPERTY_NAME__EN','PROPERTY_NAME__NL','PROPERTY_NAME__FR',
            'PROPERTY_DELIVERY_PRICE',
            'PROPERTY_DELIVERY_PRICE_EN','PROPERTY_DELIVERY_PRICE_NL','PROPERTY_DELIVERY_PRICE_FR'
        ];

        $res = CIBlockElement::GetList(
            [],
            ['IBLOCK_ID' => $this->arParams['CHECKOUT_COUNTRIES_IBLOCK_ID'], 'ID' => $id, 'ACTIVE' => 'Y'],
            false, false, $arSelect
        );

        if ($row = $res->GetNext()) {
            $lang = self::getLang();
            $k = self::deliveryKeyForLang($lang);

            if ($k !== 'PROPERTY_DELIVERY_PRICE_VALUE' && isset($row[$k]) && trim((string)$row[$k]) !== '') {
                $row['PROPERTY_DELIVERY_PRICE_VALUE'] = $row[$k];
            }
            return $row;
        }

        return null;
    }

    private function isCountryAllowed(array $countryRow): bool
    {
        $raw = (string)($countryRow['PROPERTY_DELIVERY_PRICE_VALUE'] ?? '');
        return (trim($raw) !== '');
    }

    private function picturesMobile()
    {
        if (Helper::isMobile()) {
            foreach ($this->arResult['ITEMS'] as $key => $item) {
                Helper::mobilePhotos(
                    $this->arResult['ITEMS'][$key]['GOOD_DATA']['PREVIEW_PICTURE'],
                    CFile::GetPath($this->arResult['ITEMS'][$key]['GOOD_DATA']['PROPERTY_PREVIEW_PICTURE__MOBILE_VALUE'])
                );
            }
        }
    }

    private static function isUserAllowedInternalAutopay(int $userId): bool
    {
        $rsUser = \CUser::GetByID($userId);
        $arUser = $rsUser->Fetch();

        $value = $arUser['UF_TEST_AMO_AUTO_PAY'] ?? null;

        return in_array($value, [1, '1', true, 'Y', 'y'], true);
    }

    private static function autoPayOrderForAmoTest(int $orderId, int $iblockId): void
    {
        self::logLine('AUTO_PAY_START', [
            'orderId' => $orderId,
            'iblockId' => $iblockId,
        ]);

        $marked = markOrderAsPaid($orderId, $iblockId);

        if (!$marked) {
            self::logLine('AUTO_PAY_ERROR', [
                'orderId' => $orderId,
                'reason' => 'markOrderAsPaid returned false',
            ]);
            throw new \Exception('Не удалось автоматически отметить заказ как оплаченный.');
        }

        $processed = processPaidOrder($orderId);

        self::logLine('AUTO_PAY_DONE', [
            'orderId' => $orderId,
            'processed' => $processed ? 'Y' : 'N',
        ]);

        if (!$processed) {
            throw new \Exception('Заказ помечен как оплаченный, но post-payment обработка не отработала.');
        }
    }

    public function executeComponent()
    {
        global $APPLICATION;
        try {
            $this->checkModules();
            $this->checkParams();
            $this->executeProlog();

            if (!$this->readDataFromCache()) {
                $this->getResult();
                $this->putDataToCache();
                $this->includeComponentTemplate();
            }
            $this->executeEpilog();

            return $this->returned;
        } catch (Exception $e) {
            $this->abortDataCache();
            ShowError($e->getMessage());
        }
    }

    public function getErrors()
    {
        return $this->errorCollection;
    }

    public function getErrorByCode($code)
    {
        return $this->errorCollection->getErrorByCode($code);
    }
}
