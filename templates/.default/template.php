<?php
/** @var array $arParams */
/** @var array $arResult */
/** @global CMain $APPLICATION */
/** @global CUser $USER */
/** @global CDatabase $DB */
/** @var CBitrixComponentTemplate $this */
/** @var string $templateName */
/** @var string $templateFile */
/** @var string $templateFolder */
/** @var string $componentPath */
/** @var CBitrixComponent $component */
$langObj = Localization::getInstance();
?>
<section class="checkout page__checkout" data-checkout>
    <div class="checkout__content">
        <a class="checkout__logo logo _desktop" href="/" aria-label="<?=$langObj->getTranslateStaticText('На главную')?>">
            <svg class="checkout__logo-icon" width="29" height="12">
                <use xlink:href="<?=SITE_TEMPLATE_PATH?>/assets/svg/sprite.svg#icon-logo" />
            </svg>
        </a>

        <section class="checkout-forms" data-checkout-forms>
            <h2 class="checkout-forms__title"><?=$langObj->getTranslateStaticText('Контактные данные')?></h2>
            <form class="checkout-forms__form" method="post" action="/checkout/" data-checkout-form data-checkout-form-error>
                <?=bitrix_sessid_post()?>
                <fieldset class="checkout-forms__form-wrapper">
                    <label class="checkout-forms__label _width-100">
                        <input class="checkout-forms__input" type="email" placeholder="<?=$langObj->getTranslateStaticText('E-mail')?>" name="EMAIL" required data-required="required" data-checkout-form-input="<?=$langObj->getTranslateStaticText('E-mail')?>">
                        <span class="checkout-forms__caption" data-checkout-form-caption data-error="<?=$langObj->getTranslateStaticText('Неправильный формат e-mail')?>" data-error-required="<?=$langObj->getTranslateStaticText('Это поле обязательно для заполнения')?>"><?=$langObj->getTranslateStaticText('E-mail')?></span>
                    </label>
                    <label class="checkout-forms__label">
                        <input class="checkout-forms__input" type="text" placeholder="<?=$langObj->getTranslateStaticText('Имя')?>" name="NAME" required data-required="required" data-checkout-form-input="<?=$langObj->getTranslateStaticText('Имя')?>" data-checkout-letters>
                        <span class="checkout-forms__caption" data-checkout-form-caption data-error-required="<?=$langObj->getTranslateStaticText('Это поле обязательно для заполнения')?>"><?=$langObj->getTranslateStaticText('Имя')?></span>
                    </label>
                    <label class="checkout-forms__label">
                        <input class="checkout-forms__input" type="text" placeholder="<?=$langObj->getTranslateStaticText('Фамилия')?>" name="SURNAME" required data-required="required" data-checkout-form-input="<?=$langObj->getTranslateStaticText('Фамилия')?>" data-checkout-letters>
                        <span class="checkout-forms__caption" data-checkout-form-caption data-error-required="<?=$langObj->getTranslateStaticText('Это поле обязательно для заполнения')?>"><?=$langObj->getTranslateStaticText('Фамилия')?></span>
                    </label>
                    <label class="checkout-forms__label _width-100">
                        <input class="checkout-forms__input" type="text" placeholder="<?=$langObj->getTranslateStaticText('Отчество (если есть)')?>" name="LASTNAME" data-checkout-form-input="<?=$langObj->getTranslateStaticText('Отчество (если есть)')?>" data-checkout-letters>
                        <span class="checkout-forms__caption" data-checkout-form-caption><?=$langObj->getTranslateStaticText('Отчество')?></span>
                    </label>
                    <label class="checkout-forms__label _width-100">
                        <input class="checkout-forms__input" type="text" placeholder="<?=$langObj->getTranslateStaticText('Номер телефона')?>" name="PHONE" type="tel" maxlength="50" required data-required="required" data-checkout-tel data-checkout-form-input="<?=$langObj->getTranslateStaticText('Номер телефона')?>">
                        <span class="checkout-forms__caption" data-checkout-form-caption data-error-required="<?=$langObj->getTranslateStaticText('Это поле обязательно для заполнения')?>"><?=$langObj->getTranslateStaticText('Номер телефона')?></span>
                    </label>
                </fieldset>
                <h2 class="checkout-forms__title"><?=$langObj->getTranslateStaticText('Адрес доставки')?></h2>
                <fieldset class="checkout-forms__form-wrapper _delivery">
                    <div class="select-country checkout-forms__select _width-100 _initial" data-select data-select-country data-country-caption="<?=$langObj->getTranslateStaticText('Страна')?>">
                        <select class="select__select" name="COUNTRY" id="checkout-select" data-native-select required>
                            <option value="0"><?=$langObj->getTranslateStaticText('Страна')?></option>
                            <?php
                            foreach ($arResult['COUNTRIES'] as $COUNTRY) { ?>
                                <?php
                                $cName = $langObj->getTranslateStaticText($COUNTRY['NAME']);?>
                                <?php
                                $hasDelivery = (trim((string)$COUNTRY['PROPERTY_DELIVERY_PRICE_VALUE']) !== '');?>
                                <option
                                        value="<?=$COUNTRY['ID']?>"
                                    <?=$hasDelivery ? 'data-country-delivery="true" data-country-price="'.(float)$COUNTRY['PROPERTY_DELIVERY_PRICE_VALUE'].'"' : ''?>
                                        data-country-name="<?=$cName?>"
                                        data-country-id="<?=$COUNTRY['ID']?>"
                                ><?=$cName?></option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="checkout-forms__country-unavailable" data-country-unavailable="data-country-unavailable">
                        <p><?=$langObj->getTranslateStaticText('Для вашей страны доставка пока не доступна')?>.</p>
                        <p><?=$langObj->getTranslateStaticText('Для уточнения деталей напишите на')?>
                            <a href="mailto:info@oysterbeautycompany.com">info@oysterbeautycompany.com</a>
                        </p>
                    </div>
                    <label class="checkout-forms__label">
                        <input class="checkout-forms__input" type="text" placeholder="<?=$langObj->getTranslateStaticText('Город')?>" name="CITY" required data-required="required" data-checkout-form-input="<?=$langObj->getTranslateStaticText('Город')?>" data-checkout-letters>
                        <span class="checkout-forms__caption" data-checkout-form-caption data-error-required="<?=$langObj->getTranslateStaticText('Это поле обязательно для заполнения')?>"><?=$langObj->getTranslateStaticText('Город')?></span>
                    </label>
                    <label class="checkout-forms__label">
                        <input class="checkout-forms__input" type="text" placeholder="<?=$langObj->getTranslateStaticText('Индекс')?>" name="INDEX" required data-required="required" data-checkout-form-input="<?=$langObj->getTranslateStaticText('Индекс')?>" data-checkout-letters-numbers>
                        <span class="checkout-forms__caption" data-checkout-form-caption data-error-required="<?=$langObj->getTranslateStaticText('Это поле обязательно для заполнения')?>"><?=$langObj->getTranslateStaticText('Индекс')?></span>
                    </label>
                    <label class="checkout-forms__label _width-100">
                        <input class="checkout-forms__input" type="text" placeholder="<?=$langObj->getTranslateStaticText('Улица')?>" name="STREET" required data-required="required" data-checkout-form-input="<?=$langObj->getTranslateStaticText('Улица')?>" data-checkout-letters>
                        <span class="checkout-forms__caption" data-checkout-form-caption data-error-required="<?=$langObj->getTranslateStaticText('Это поле обязательно для заполнения')?>"><?=$langObj->getTranslateStaticText('Улица')?></span>
                    </label>
                    <label class="checkout-forms__label">
                        <input class="checkout-forms__input" type="text" placeholder="<?=$langObj->getTranslateStaticText('Дом')?>" name="HOUSE" required data-required="required" data-checkout-form-input="<?=$langObj->getTranslateStaticText('Дом')?>" data-checkout-letters-numbers>
                        <span class="checkout-forms__caption" data-checkout-form-caption data-error-required="<?=$langObj->getTranslateStaticText('Это поле обязательно для заполнения')?>"><?=$langObj->getTranslateStaticText('Дом')?></span>
                    </label>
                    <label class="checkout-forms__label">
                        <input class="checkout-forms__input" type="text" placeholder="<?=$langObj->getTranslateStaticText('Строение')?>" name="BUILD" data-checkout-form-input="<?=$langObj->getTranslateStaticText('Строение')?>" data-checkout-letters-numbers>
                        <span class="checkout-forms__caption" data-checkout-form-caption><?=$langObj->getTranslateStaticText('Строение')?></span>
                    </label>
                    <label class="checkout-forms__label _width-100">
                        <input class="checkout-forms__input" type="text" placeholder="<?=$langObj->getTranslateStaticText('Квартира/офис')?>" name="APARTAMENT" data-checkout-form-input="<?=$langObj->getTranslateStaticText('Квартира/офис')?>" data-checkout-letters-numbers>
                        <span class="checkout-forms__caption" data-checkout-form-caption><?=$langObj->getTranslateStaticText('Квартира/офис')?></span>
                    </label>
                </fieldset>
                <input type="hidden" name="ORDER_ID" value="<?=$arResult['ORDER_ID']?>">
                <label class="checkout-checkbox-agree">
                    <input class="checkout-checkbox-agree__input" type="checkbox" name="FIELDS[SOGL][]" value="Да" required>
                    <span class="checkout-checkbox-agree__custom"></span>
                    <span class="checkout-checkbox-agree__text">
                    <?=$langObj->getTranslateStaticText('Я ознакомлен(а) с')?>
                    <a href="/help/#politika-konfidentsialnosti" target="_blank"><?=$langObj->getTranslateStaticText('политикой конфиденциальности')?></a> <?=$langObj->getTranslateStaticText('и даю согласие на обработку своих персональных данных')?>
                </span>
                </label>
                <button class="button checkout-forms__button _background" type="submit" data-checkout-form-submit disabled>
                    <span class="button__text"><?=$langObj->getTranslateStaticText('Перейти к оплате')?></span>
                </button>
            </form>
            <p class="checkout-forms__note"><?=$langObj->getTranslateStaticText('Нажимая кнопку "Перейти к оплате", вы будете направлены на страницу оплаты сервиса Robokassa')?> </p>
        </section>
        <a class="button checkout__button _back" href="/catalog/">
            <span class="button__text">← <?=$langObj->getTranslateStaticText('Вернуться В магазин')?></span>
        </a>
    </div>
    <div class="checkout__cart">
        <a class="checkout__logo logo _mobile" href="/" aria-label="<?=$langObj->getTranslateStaticText('На главную')?>">
            <svg class="checkout__logo-icon" width="29" height="12">
                <use xlink:href="<?=SITE_TEMPLATE_PATH?>/assets/svg/sprite.svg#icon-logo" />
            </svg>
        </a>
        <div class="checkout__small-info _open">
            <p class="checkout__small-info-price"><span data-checkout-total></span><span class="checkout__quantity-goods" data-checkout-quantity-goods></span></p>
            <button class="button checkout__button _expand" style="max-width: none; justify-content: space-between" type="button" data-checkout-btn-expand aria-label="<?=$langObj->getTranslateStaticText('Развернуть')?>">
            <span class="js-total-price">
                <span>
                    <span><?=number_format($arResult['PRICE_SUMM'.($langObj->getLanguage() != 'RU' ? '__'.$langObj->getLanguage() : '')], 0, ',', ' ')?></span> <?=$langObj->getTranslateStaticText('₽')?></span><br>
                    <?php
                    $itemsCount = (isset($arResult['ITEMS']) && is_countable($arResult['ITEMS'])) ? count($arResult['ITEMS']) : 0;
                    ?>
                    <span class="js-total-count" style="opacity: .4">
                        <?=$itemsCount?>
                        <?=$langObj->getTranslateStaticText((new \Bitrix\Main\Grid\Declension('товар', 'товара', 'товаров'))->get($itemsCount))?>
                    </span>
                </span>
                <svg class="button__icon" fill="none" aria-hidden="true" role="presentation">
                    <use xlink:href="<?=SITE_TEMPLATE_PATH?>/assets/svg/sprite.svg#icon-checkout-arrow" />
                </svg>
            </button>
        </div>
        <div class="checkout__dropdown" data-checkout-dropdown>
            <ul class="checkout__goods" data-checkout-goods>
                <?php
                foreach ($arResult['ITEMS'] as $item) { ?>
                    <li class="checkout__good">
                        <picture class="checkout__picture">
                            <a href="<?=$item['GOOD_DATA']['DETAIL_PAGE_URL']?>">
                                <img class="checkout__image" src="<?=$item['GOOD_DATA']['PREVIEW_PICTURE']?>" width="60" height="60" alt="" loading="lazy" data-checkout-image>
                            </a>
                        </picture>
                        <div class="checkout__description">
                            <p class="checkout__name" data-checkout-name><?=$item['GOOD_DATA']['NAME']?></p>
                            <?php
                            if($item['SIZE'] != 0) { ?>
                                <p class="checkout__volume" data-checkout-volume><?=$item['SIZE']?> <?=$langObj->getTranslateStaticText('мл')?></p>
                            <?php } ?>
                            <p class="checkout__quantity"><span data-checkout-quantity></span><?=$item['QUANTITY']?> <span><?=$langObj->getTranslateStaticText('шт')?></span></p>
                        </div>
                        <p class="checkout__price" data-checkout-price><?=$item['PRICE'.($langObj->getLanguage() != 'RU' ? '_'.$langObj->getLanguage() : '')]?> <?=$langObj->getTranslateStaticText('₽')?></p>
                    </li>
                <?php } ?>
            </ul>
            <div class="checkout__cart-footer _mobile">
                <p class="checkout__amount"><span style="flex: 1"><?=$langObj->getTranslateStaticText('Сумма')?></span><span data-checkout-amount><?=number_format($arResult['PRICE_SUMM'.($langObj->getLanguage() != 'RU' ? '__'.$langObj->getLanguage() : '')], 0, ',', ' ')?></span> <?=$langObj->getTranslateStaticText('₽')?></p>
                <p class="checkout__delivery _inactive"><span><?=$langObj->getTranslateStaticText('Доставка')?></span><span data-checkout-delivery="inactive" data-text="<?=$langObj->getTranslateStaticText('Выберите Страну')?>" data-stext="<?=$langObj->getTranslateStaticText('Недоступно')?>"><?=$langObj->getTranslateStaticText('Выберите Страну')?></span></p>
                <p class="checkout__total"><span><?=$langObj->getTranslateStaticText('Итого')?></span><span data-checkout-total></span></p>
            </div>
            <button class="button checkout__button _collapse" type="button" data-checkout-btn-collapse>
                <span class="button__text"><?=$langObj->getTranslateStaticText('Свернуть')?></span>
                <svg class="button__icon" fill="none" aria-hidden="true" role="presentation">
                    <use xlink:href="<?=SITE_TEMPLATE_PATH?>/assets/svg/sprite.svg#icon-checkout-arrow" />
                </svg>
            </button>
        </div>
        <form class="promocode-form" data-promocode>
            <label class="promocode-form__label">
                <span class="visually-hidden"><?=$langObj->getTranslateStaticText('Промокод')?></span>
                <input  class="promocode-form__input" placeholder="<?=$langObj->getTranslateStaticText('Введите Промокод')?>" data-promocode-input name="promocode" >
                <span class="promocode-form__caption" data-promocode-caption="<?=$langObj->getTranslateStaticText('Применен промокод')?>" data-promocode-error="<?=$langObj->getTranslateStaticText('Промокод неактуален')?>">П<?=$langObj->getTranslateStaticText('Промокод неактуален')?></span>
            </label>
        </form>
        <div class="checkout__cart-footer _desktop">
            <p class="checkout__amount"><span><?=$langObj->getTranslateStaticText('Сумма')?></span><span data-checkout-amount><?=number_format($arResult['PRICE_SUMM'.($langObj->getLanguage() != 'RU' ? '__'.$langObj->getLanguage() : '')], 0, ',', ' ')?> <?=$langObj->getTranslateStaticText('₽')?></span></p>
            <p class="checkout__delivery _inactive"><span><?=$langObj->getTranslateStaticText('Доставка')?></span><span data-checkout-delivery="inactive" data-checkout-delivery-unavailable="<?=$langObj->getTranslateStaticText('Недоступно')?>"><?=$langObj->getTranslateStaticText('Выберите Регион')?></span></p>
            <p class="checkout__discount _inactive"><span><?=$langObj->getTranslateStaticText('Скидка')?></span><span data-checkout-discount="inactive">0 <?=$langObj->getTranslateStaticText('₽')?></span></p>
            <p class="checkout__total"><span><?=$langObj->getTranslateStaticText('Итого')?></span><span data-checkout-total><?=number_format($arResult['PRICE_SUMM'.($langObj->getLanguage() != 'RU' ? '__'.$langObj->getLanguage() : '')], 0, ',', ' ')?> <?=$langObj->getTranslateStaticText('₽')?></span></p>
        </div>
    </div>
</section>
