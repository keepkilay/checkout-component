<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Engine\ActionFilter;

class checkoutController extends \Bitrix\Main\Engine\Controller
{
    public function configureActions()
    {
        return [
            'changePriceByDeliveryPrice' => [
                '-prefilters' => [
                    ActionFilter\Authentication::class,
                ],
            ],
            'checkPromocodes' => [
                '-prefilters' => [
                    ActionFilter\Authentication::class,
                ],
            ],
        ];
    }

    private function getLang(): string
    {
        $langObj = Localization::getInstance();
        $l = (string)$langObj->getLanguage();
        return $l ?: 'RU';
    }

    private function isRu(string $lang): bool
    {
        return strtoupper($lang) === 'RU';
    }

    private function langSuffix(string $lang): string
    {
        return $this->isRu($lang) ? '' : '__' . strtoupper($lang);
    }

    private function currencySign(string $lang): string
    {
        return $this->isRu($lang) ? '₽' : '€';
    }

    private function decimals(string $lang): int
    {
        return $this->isRu($lang) ? 0 : 2;
    }

    private function normNumber($v): float
    {
        $s = trim((string)$v);
        $s = str_replace(["\xC2\xA0", ' '], '', $s);
        $s = str_replace(',', '.', $s);
        return (float)$s;
    }

    private function getCountryDeliveryRawByLang(array $country, string $lang): string
    {
        $lang = strtoupper($lang);


        if ($lang === 'RU') {
            $k = 'PROPERTY_DELIVERY_PRICE_VALUE';
            return (isset($country[$k]) && trim((string)$country[$k]) !== '') ? (string)$country[$k] : '';
        }

        $k = 'PROPERTY_DELIVERY_PRICE_' . $lang . '_VALUE';
        if (isset($country[$k]) && trim((string)$country[$k]) !== '') {
            return (string)$country[$k];
        }

        $k2 = 'PROPERTY_DELIVERY_PRICE_EN_VALUE';
        if (isset($country[$k2]) && trim((string)$country[$k2]) !== '') {
            return (string)$country[$k2];
        }

        $k3 = 'PROPERTY_DELIVERY_PRICE_VALUE';
        if (isset($country[$k3]) && trim((string)$country[$k3]) !== '') {
            return (string)$country[$k3];
        }

        return '';
    }

    private function getOrderOriginDisplay(array $order, string $lang): float
    {
        $lang = strtoupper($lang);
        if ($lang === 'RU') return (float)$order['PROPERTY_ORDER_PRICE_ORIGIN_VALUE'];
        if ($lang === 'EN') return (float)$order['PROPERTY_ORDER_PRICE_ORIGIN__EN_VALUE'];
        if ($lang === 'NL') return (float)$order['PROPERTY_ORDER_PRICE_ORIGIN__NL_VALUE'];
        if ($lang === 'FR') return (float)$order['PROPERTY_ORDER_PRICE_ORIGIN__FR_VALUE'];
        return (float)$order['PROPERTY_ORDER_PRICE_ORIGIN__EN_VALUE'];
    }

    // RUB-origin всегда ORDER_PRICE_ORIGIN (PRICE)
    private function getOrderOriginRub(array $order): float
    {
        return (float)$order['PROPERTY_ORDER_PRICE_ORIGIN_VALUE'];
    }

    private function applyPromoToBase(float $base, string $promocode): array
    {
        $discount = 0.0;
        $newPrice = $base;

        if (empty($promocode)) {
            return [$discount, $newPrice, 'noPromo'];
        }

        if (!\Bitrix\Main\Loader::includeModule('sale')) {
            return [$discount, $newPrice, 'saleModuleMissing'];
        }

        $couponData = \Bitrix\Sale\DiscountCouponsManager::getData($promocode, true);
        if (!$couponData || empty($couponData['DISCOUNT_ID'])) {
            return [$discount, $newPrice, 'couponNotFound'];
        }

        $discountData = CSaleDiscount::GetByID($couponData['DISCOUNT_ID']);
        if (!$discountData || empty($discountData['NAME'])) {
            return [$discount, $newPrice, 'discountNotFound'];
        }

        $parts = explode('_', (string)$discountData['NAME']);
        $tail = (string)end($parts);
        $info = explode('-', $tail);
        $discountSale = (int)($info[0] ?? 0);
        $discountType = (string)($info[1] ?? '');

        if ($discountSale <= 0 || ($discountType !== 'Y' && $discountType !== 'N')) {
            return [$discount, $newPrice, 'badDiscountFormat'];
        }

        if (isset($couponData['STATUS']) && (int)$couponData['STATUS'] === 4) {
            return [$discount, $newPrice, 'used'];
        }

        if ($discountType === 'Y') {
            if ($discountSale >= 100) {
                return [$discount, $newPrice, 'percentTooBig'];
            }
            $discount = $base * ($discountSale / 100);
            $newPrice = round($base * (1 - $discountSale / 100), 2);
        } else {
            $discount = (float)$discountSale;
            $newPrice = round($base - $discount, 2);
        }

        if ($newPrice < 0) $newPrice = 1;
        if ($discount < 0) $discount = 0;

        return [$discount, $newPrice, 'allow'];
    }

    public function changePriceByDeliveryPriceAction($countryId, $orderId)
    {
        $langObj = Localization::getInstance();
        $lang = $this->getLang();
        $suf = $this->langSuffix($lang);
        $sign = $this->currencySign($lang);
        $dec = $this->decimals($lang);

        if (empty(ORDERS_IBLOCK_ID)) {
            return ['success' => false, 'message' => 'ORDERS_IBLOCK_ID is empty'];
        }
        if (empty(CHECKOUT_COUNTRIES_IBLOCK_ID)) {
            return ['success' => false, 'message' => 'CHECKOUT_COUNTRIES_IBLOCK_ID is empty'];
        }

        try {
            // Заказ
            $arSelect = [
                "ID","IBLOCK_ID","NAME",
                'PROPERTY_PROMOCODE','PROPERTY_SALE_PRICE','PROPERTY_DELIVERY_PRICE',
                'PROPERTY_ORDER_PRICE','PROPERTY_ORDER_PRICE__EN','PROPERTY_ORDER_PRICE__NL','PROPERTY_ORDER_PRICE__FR',
                'PROPERTY_ORDER_PRICE_ORIGIN','PROPERTY_ORDER_PRICE_ORIGIN__EN','PROPERTY_ORDER_PRICE_ORIGIN__NL','PROPERTY_ORDER_PRICE_ORIGIN__FR'
            ];
            $arFilter = ["IBLOCK_ID" => ORDERS_IBLOCK_ID, 'ID' => (int)$orderId, "ACTIVE" => "Y"];
            $res = CIBlockElement::GetList([], $arFilter, false, false, $arSelect);
            $order = $res->GetNext();
            if (!$order) {
                return [
                    'error' => 'order_not_found',
                    'active' => false,
                    'delivery' => $langObj->getTranslateStaticText('Недоступно'),
                    'total' => 0
                ];
            }

            // Страна
            $arSelect = [
                "ID","IBLOCK_ID",'NAME',
                'PROPERTY_NAME__EN','PROPERTY_NAME__NL','PROPERTY_NAME__FR',
                'PROPERTY_DELIVERY_PRICE',
                'PROPERTY_DELIVERY_PRICE_EN','PROPERTY_DELIVERY_PRICE_NL','PROPERTY_DELIVERY_PRICE_FR'
            ];
            $rs = CIBlockElement::GetList(
                ['SORT' => 'ASC'],
                ['IBLOCK_ID' => CHECKOUT_COUNTRIES_IBLOCK_ID, 'ID' => (int)$countryId, 'ACTIVE' => 'Y'],
                false, false, $arSelect
            );
            $country = $rs->GetNext();
            if (!$country) {
                return [
                    'error' => 'country_not_found',
                    'active' => false,
                    'delivery' => $langObj->getTranslateStaticText('Недоступно'),
                    'total' => 0
                ];
            }

            // Доставка (raw, чтобы отличать '' от '0')
            $deliveryRaw = $this->getCountryDeliveryRawByLang($country, $lang);
            $hasDelivery = (trim($deliveryRaw) !== ''); // '' => недоступно, '0' => доступно

            $originDisplay = $this->getOrderOriginDisplay($order, $lang);
            $promocode = (string)($order['PROPERTY_PROMOCODE_VALUE'] ?? '');
            [$discountDisplay, $priceAfterDiscountDisplay] = $this->applyPromoToBase($originDisplay, $promocode);

            $originRub = $this->getOrderOriginRub($order);
            [$discountRub, $priceAfterDiscountRub] = $this->applyPromoToBase($originRub, $promocode);

            // Если доставка не задана => недоступно, очищаем DELIVERY_PRICE и считаем без неё
            if (!$hasDelivery) {
                $totalDisplay = round($priceAfterDiscountDisplay, 2);
                $totalRub = round($priceAfterDiscountRub, 2);

                CIBlockElement::SetPropertyValuesEx((int)$orderId, ORDERS_IBLOCK_ID, [
                    'DELIVERY_PRICE' => '',
                    'ORDER_PRICE' . $suf => $totalDisplay,
                    'ORDER_PRICE' => $totalRub,
                ]);

                return [
                    'error'   => 'country_not_allowed',
                    'active'  => false,
                    'delivery'=> $langObj->getTranslateStaticText('Недоступно'),
                    'total'   => number_format($totalDisplay, $dec, ',', ' ') . ' ' . $sign
                ];
            }

            $delivery = $this->normNumber($deliveryRaw);
            if ($delivery < 0) $delivery = 0.0;

            $totalDisplay = round($priceAfterDiscountDisplay + $delivery, 2);
            $totalRub = round($priceAfterDiscountRub + $delivery, 2);

            // Сохраняем выбранную доставку и итог
            CIBlockElement::SetPropertyValuesEx((int)$orderId, ORDERS_IBLOCK_ID, [
                'DELIVERY_PRICE' => (string)$deliveryRaw, // важно сохранить '0'
                'ORDER_PRICE' . $suf => $totalDisplay,
                'ORDER_PRICE' => $totalRub,
            ]);

            if ((float)$delivery === 0.0) {
                return [
                    'active' => true,
                    'delivery' => $langObj->getTranslateStaticText('Бесплатно'),
                    'total' => number_format($totalDisplay, $dec, ',', ' ') . ' ' . $sign
                ];
            }

            return [
                'active' => true,
                'delivery' => number_format($delivery, $dec, ',', ' ') . ' ' . $sign,
                'total' => number_format($totalDisplay, $dec, ',', ' ') . ' ' . $sign
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function checkPromocodesAction($promocode, $orderId)
    {
        if (empty(ORDERS_IBLOCK_ID)) {
            return ['success' => false, 'message' => 'ORDERS_IBLOCK_ID is empty'];
        }

        try {
            $langObj = Localization::getInstance();
            $lang = $this->getLang();
            $suf = $this->langSuffix($lang);
            $sign = $this->currencySign($lang);
            $dec = $this->decimals($lang);

            $arSelect = [
                "ID", "IBLOCK_ID", "NAME",
                'PROPERTY_PROMOCODE','PROPERTY_SALE_PRICE','PROPERTY_DELIVERY_PRICE',
                'PROPERTY_ORDER_PRICE',
                'PROPERTY_ORDER_PRICE_ORIGIN','PROPERTY_ORDER_PRICE_ORIGIN__EN','PROPERTY_ORDER_PRICE_ORIGIN__NL','PROPERTY_ORDER_PRICE_ORIGIN__FR'
            ];
            $arFilter = ["IBLOCK_ID" => ORDERS_IBLOCK_ID, 'ID' => (int)$orderId];
            $res = CIBlockElement::GetList([], $arFilter, false, false, $arSelect);
            $order = $res->GetNext();
            if (!$order) {
                return ['success' => false, 'message' => 'order not found'];
            }

            $deliveryRaw = (string)($order['PROPERTY_DELIVERY_PRICE_VALUE'] ?? '');
            $delivery = (trim($deliveryRaw) === '') ? 0.0 : (float)$deliveryRaw;

            CIBlockElement::SetPropertyValuesEx((int)$orderId, ORDERS_IBLOCK_ID, ['PROMOCODE' => '', 'SALE_PRICE' => '']);

            $originDisplay = $this->getOrderOriginDisplay($order, $lang);
            $originRub = $this->getOrderOriginRub($order);

            if (empty($promocode)) {
                $totalDisplay = round($originDisplay + $delivery, 2);
                $totalRub = round($originRub + $delivery, 2);

                CIBlockElement::SetPropertyValuesEx((int)$orderId, ORDERS_IBLOCK_ID, [
                    'PROMOCODE' => '',
                    'SALE_PRICE' => '',
                    'ORDER_PRICE' . $suf => $totalDisplay,
                    'ORDER_PRICE' => $totalRub,
                ]);

                return [
                    'success' => 'noPromo',
                    'message' => 'promocode is empty',
                    'price' => number_format($totalDisplay, $dec, ',', ' '),
                    'discount' => number_format(0, $dec, ',', ' '),
                    'currency' => $sign
                ];
            }

            [$discountDisplay, $priceAfterDiscountDisplay, $status1] = $this->applyPromoToBase($originDisplay, (string)$promocode);
            [$discountRub, $priceAfterDiscountRub, $status2] = $this->applyPromoToBase($originRub, (string)$promocode);

            if ($status1 !== 'allow') {
                $totalDisplay = round($originDisplay + $delivery, 2);
                $totalRub = round($originRub + $delivery, 2);

                CIBlockElement::SetPropertyValuesEx((int)$orderId, ORDERS_IBLOCK_ID, [
                    'PROMOCODE' => '',
                    'SALE_PRICE' => '',
                    'ORDER_PRICE' . $suf => $totalDisplay,
                    'ORDER_PRICE' => $totalRub,
                ]);

                return [
                    'success' => $status1,
                    'message' => 'Промокод не применен',
                    'price' => number_format($totalDisplay, $dec, ',', ' '),
                    'discount' => number_format(0, $dec, ',', ' '),
                    'currency' => $sign
                ];
            }

            $totalDisplay = round($priceAfterDiscountDisplay + $delivery, 2);
            $totalRub = round($priceAfterDiscountRub + $delivery, 2);

            CIBlockElement::SetPropertyValuesEx((int)$orderId, ORDERS_IBLOCK_ID, [
                'PROMOCODE' => $promocode,
                'SALE_PRICE' => $discountDisplay,
                'ORDER_PRICE' . $suf => $totalDisplay,
                'ORDER_PRICE' => $totalRub,
            ]);

            return [
                'success' => 'allow',
                'message' => 'Промокод применен',
                'price' => number_format($totalDisplay, $dec, ',', ' '),
                'discount' => number_format($discountDisplay, $dec, ',', ' '),
                'currency' => $sign
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}
