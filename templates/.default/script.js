BX.ready(function () {
    submitForm();

    console.log('validateError=' + (typeof validateError !== 'undefined' ? validateError : 0));
    if (typeof validateError !== 'undefined' && validateError > 0) {
        alert(validateMessage);
    }

    // === Промокод (через ajax.php) ===
    (function bindPromocode() {
        const $input = $('[data-promocode-input]');
        if (!$input.length) return;

        const componentName = 'all4it:checkout';
        const checkoutMethodForRequest = 'checkPromocodes';
        const ajaxFileCheckout = 'ajax';

        const debounce = (fn, ms) => {
            let t = null;
            return function () {
                clearTimeout(t);
                const args = arguments;
                t = setTimeout(() => fn.apply(this, args), ms);
            };
        };

        const handler = debounce(function () {
            const promocode = $('.promocode-form__input').val();
            const orderId = $('input[name="ORDER_ID"]').val();
            ajaxCheckPromos(ajaxFileCheckout, checkoutMethodForRequest, componentName, promocode, orderId);
        }, 350);

        $input.on('input', handler);
    })();

    // === Selectize страны + AJAX пересчёт доставки ===
    let control = null;
    control = $('#checkout-select').selectize({
        create: false,
        openOnFocus: true,

        onFocus: function () {
            if (this.getValue() === '0') {
                this.clear(true);
            }
            this.setTextboxValue('');
            this.$control_input.val('');
        },

        onDropdownOpen: function () {
            if (this.getValue() === '0') {
                this.clear(true);
            }
            this.setTextboxValue('');
            this.$control_input.val('');
        },

        onDropdownClose: function () {
            if ($.trim(this.getValue()) === '') {
                this.setValue('0', true);
            }
        },

        render: {
            option: function (data, escape) {
                return "<div class=\"custom-select-option\">" + escape(data.text) + "</div>";
            }
        },

        onChange: function (value) {
            if (value === '0' || value === 0 || value === '' || value === null) {
                $('.checkout-forms__country-unavailable').hide();
                $('.checkout__delivery').addClass('_inactive').find('span:eq(1)').text(
                    $('.checkout__delivery span:eq(1)').data('text')
                );

                const back = $('[data-checkout-total]').data('back');
                if (back) $('[data-checkout-total]').text(back);

                if (typeof window.validateFormAndToggleButton === 'function') {
                    window.validateFormAndToggleButton();
                }
                return;
            }

            const countryId = value;
            const orderId = $('input[name="ORDER_ID"]').val();

            $('.checkout__delivery').addClass('_inactive').find('span:eq(1)').text('...');

            if (!$('[data-checkout-total]').data('back')) {
                $('[data-checkout-total]').data('back', $('[data-checkout-total]').text());
            }
            $('[data-checkout-total]').text('...');

            const componentName = 'all4it:checkout';
            const checkoutMethodForRequest = 'changePriceByDeliveryPrice';
            const ajaxFileCheckout = 'ajax';

            ajaxChangePriceByDeliveryPrice(ajaxFileCheckout, checkoutMethodForRequest, componentName, countryId, orderId);
        }
    })[0].selectize;

    if ($.trim(control.getValue()) === '') {
        control.setValue('0', true);
    }

    $('.checkout-forms__country-unavailable').css('grid-column', '1 / -1').hide();
});

function submitForm() {
    $('[data-checkout-form-submit]').click(function () {
        $('[data-checkout-form]').submit();
    });
}

function ajaxCheckPromos(ajaxFileCheckout, checkoutMethodForRequest, componentName, promocode, orderId) {
    var request = BX.ajax.runComponentAction(
        componentName,
        checkoutMethodForRequest,
        {
            mode: ajaxFileCheckout,
            data: { promocode: promocode, orderId: orderId }
        }
    );

    request.then(function (response) {
        if (!response || !response.data) return;
        const d = response.data;

        if (d.success === 'allow') {
            if (window.SIU && window.SIU.modules && window.SIU.modules.Promocode) {
                window.SIU.modules.Promocode.showOkState();
            }
        } else {
            if (window.SIU && window.SIU.modules && window.SIU.modules.Promocode) {
                window.SIU.modules.Promocode.showErrorState();
            }
        }

        $('[data-checkout-total]').html(d.price + ' ' + d.currency);
        $('[data-checkout-discount]').html(d.discount + ' ' + d.currency);

        if (typeof window.validateFormAndToggleButton === 'function') {
            window.validateFormAndToggleButton();
        }
    });

    request.catch(function (response) {
        console.log('checkPromocodes error:', response);
    });
}

function ajaxChangePriceByDeliveryPrice(ajaxFileCheckout, checkoutMethodForRequest, componentName, countryId, orderId) {
    var request = BX.ajax.runComponentAction(
        componentName,
        checkoutMethodForRequest,
        {
            mode: ajaxFileCheckout,
            data: { countryId: countryId, orderId: orderId }
        }
    );

    request.then(function (response) {
        if (!response || !response.data) return;
        const d = response.data;

        if (d.error) {
            $('.checkout-forms__country-unavailable').show();
        } else {
            $('.checkout-forms__country-unavailable').hide();
        }

        $('.checkout__delivery')[d.active ? 'removeClass' : 'addClass']('_inactive')
            .find('span:eq(1)').text(d.delivery);

        $('[data-checkout-total]').text(d.total);

        if (typeof window.validateFormAndToggleButton === 'function') {
            window.validateFormAndToggleButton();
        }
    });

    request.catch(function (response) {
        console.log('changePriceByDeliveryPrice error:', response);
    });
}

// Валидация кнопки
document.addEventListener('DOMContentLoaded', function () {
    const form = document.querySelector('[data-checkout-form]');
    if (!form) return;

    const submitBtn = document.querySelector('[data-checkout-form-submit]');
    const checkbox = form.querySelector('.checkout-checkbox-agree__input');
    const unavailableBlock = document.querySelector('.checkout-forms__country-unavailable');
    const countrySelect = form.querySelector('select[name="COUNTRY"]');

    function validateFormAndToggleButton() {
        let isValid = true;

        form.querySelectorAll('[data-required]').forEach(input => {
            if (!input.value || input.value.trim() === '') {
                isValid = false;
            }
        });

        if (!countrySelect || !countrySelect.value || countrySelect.value === '0') {
            isValid = false;
        }

        if (!checkbox || !checkbox.checked) isValid = false;

        if (unavailableBlock && unavailableBlock.offsetParent !== null) {
            isValid = false;
        }

        if (submitBtn) submitBtn.disabled = !isValid;
    }

    window.validateFormAndToggleButton = validateFormAndToggleButton;
    form.addEventListener('input', validateFormAndToggleButton);
    form.addEventListener('change', validateFormAndToggleButton);
    validateFormAndToggleButton();
});
