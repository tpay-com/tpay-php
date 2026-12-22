function CardPayment(url, pubkey) {
    var $ = window.jQuery || window.$;
    this.url = url;
    this.pubkey = pubkey;
    $("#card_payment_form").attr("action", url);
    var numberInput = $('#card_number'),
        expiryInput = $('#expiry_date'),
        cvcInput = $('#cvc'),
        nameInput = $('#c_name'),
        emailInput = $('#c_email'),
        termsOfServiceInput = $('#tpay-cards-accept-regulations-checkbox');
    var TRIGGER_EVENTS = 'input change blur';

    function SubmitPayment() {
        var cardNumber = numberInput.val().replace(/\s/g, ''),
            cd = cardNumber + '|' + expiryInput.val().replace(/\s/g, '') + '|' + cvcInput.val().replace(/\s/g, '') + '|' + document.location.origin,
            encrypt = new JSEncrypt(),
            decoded,
            encrypted;
        if (!pubkey) {
            setWrong(numberInput);
            showElem($('#info_msg_not_valid'));
            return false;
        }
        try {
            decoded = Base64.decode(pubkey);
        } catch (e) {
            setWrong(numberInput);
            showElem($('#info_msg_not_valid'));
            return false;
        }
        $("#card_continue_btn").fadeOut();
        $("#loading_scr").fadeIn();
        encrypt.setPublicKey(decoded);
        encrypted = encrypt.encrypt(cd);
        if (!encrypted || encrypted === 'false') {
            $("#loading_scr").fadeOut();
            $("#card_continue_btn").fadeIn();
            setWrong(numberInput);
            showElem($('#info_msg_not_valid'));
            return false;
        }
        $("#carddata").val(encrypted);
        $("#card_vendor").val($.payment.cardType(cardNumber));
        numberInput.val('');
        expiryInput.val('');
        cvcInput.val('');
        $('#card_payment_form').submit();
    }

    function setWrong($elem) {
        $elem.addClass('wrong').removeClass('valid');
    }

    function setValid($elem) {
        $elem.addClass('valid').removeClass('wrong');
    }

    function validateCcNumber($elem) {
        var isValid = false,
            ccNumber = $.payment.formatCardNumber($elem.val()),
            supported = ['mastercard', 'maestro', 'visa'],
            type = $.payment.cardType(ccNumber),
            notValidNote = $('#info_msg_not_valid'),
            cardTypeHolder = $('.tpay-card-icon'),
            notSupportedNote = $('#info_msg_not_supported');
        $elem.val($.payment.formatCardNumber($elem.val()));
        cardTypeHolder.attr('class', 'tpay-card-icon');
        if (supported.indexOf(type) < 0 && type !== null && ccNumber.length > 1) {
            showElem(notSupportedNote);
            hideElem(notValidNote);
            setWrong($elem);
        } else if (supported.indexOf(type) > -1 && $.payment.validateCardNumber(ccNumber)) {
            setValid($elem);
            hideElem(notSupportedNote);
            hideElem(notValidNote);
            isValid = true;
        } else if (ccNumber.length < 4) {
            hideElem(notSupportedNote);
            hideElem(notValidNote);
            setWrong($elem);
        } else {
            setWrong($elem);
            showElem(notValidNote);
            hideElem(notSupportedNote);
        }
        if (type !== '') {
            cardTypeHolder.addClass('tpay-' + type + '-icon');
        }

        return isValid;
    }

    function hideElem($elem) {
        $elem.css('display', 'none');
    }

    function showElem($elem) {
        $elem.css('display', 'block');
    }

    function validateExpiryDate($elem) {
        var isValid = false, expiration;
        $elem.val($.payment.formatExpiry($elem.val()));
        expiration = $elem.payment('cardExpiryVal');
        if (!$.payment.validateCardExpiry(expiration.month, expiration.year)) {
            setWrong($elem);
        } else {
            setValid($elem);
            isValid = true;
        }

        return isValid;
    }

    function validateCvc($elem) {
        var isValid = false;
        if (!$.payment.validateCardCVC($elem.val(), $.payment.cardType(numberInput.val().replace(/\s/g, '')))) {
            setWrong($elem);
        } else {
            setValid($elem);
            isValid = true;
        }

        return isValid;
    }

    function validateName($elem) {
        var isValid = false;
        if ($elem.val().length < 3) {
            setWrong($elem);
        } else {
            isValid = true;
            setValid($elem);
        }

        return isValid;
    }

    function validateEmail($elem) {
        var isValid = false;
        if (!$elem.formance('validate_email')) {
            setWrong($elem);
        } else {
            isValid = true;
            setValid($elem);
        }

        return isValid;
    }

    function checkName() {
        if (nameInput.length > 0) {
            return validateName(nameInput);
        }

        return true;
    }

    function checkEmail() {
        if (emailInput.length > 0) {
            return validateEmail(emailInput);
        }

        return true;
    }

    function validateTos($elem) {
        if ($elem.is(':checked')) {
            setValid($elem);

            return true;
        } else {
            setWrong($elem);

            return false;
        }
    }

    function checkForm() {
        var isValidForm = false;
        if (
            validateCcNumber(numberInput)
            && validateExpiryDate(expiryInput)
            && validateCvc(cvcInput)
            && checkName()
            && checkEmail()
            && validateTos(termsOfServiceInput)
        ) {
            isValidForm = true;
        }

        return isValidForm;
    }

    $('#card_continue_btn').off('click.tpayCard').on('click.tpayCard', function (event) {
        var savedInputs = $('input[name=savedId]'),
            savedId = savedInputs.filter(':checked').val();
        if ((savedId === 'new' || !savedInputs.length) && checkForm()) {
            SubmitPayment();
            return;
        }
        if (savedInputs.length && savedId && savedId !== 'new' && validateTos(termsOfServiceInput)) {
            $('#saved_card_payment_form').submit();
            return;
        }
        if (event && event.preventDefault) {
            event.preventDefault();
        }
    });
    numberInput.on(TRIGGER_EVENTS, function () {
        validateCcNumber($(this));
    });
    expiryInput.on(TRIGGER_EVENTS, function () {
        validateExpiryDate($(this));
    });
    cvcInput.on(TRIGGER_EVENTS, function () {
        validateCvc($(this));
    });
    nameInput.on(TRIGGER_EVENTS, function () {
        validateName($(this));
    });
    emailInput.on(TRIGGER_EVENTS, function () {
        validateEmail($(this));
    });
    termsOfServiceInput.on(TRIGGER_EVENTS, function () {
        validateTos($(this));
    });

}

(function () {
    var $ = window.jQuery || window.$;
    if ($) {
        $(function () {
            $('input[name=savedId]').first().prop('checked', true);
            handleForm();
        });
    }
})();

function handleForm() {
    var $ = window.jQuery || window.$;
    if (!$) {
        return;
    }
    $('input[name=savedId]').each(function () {
        $(this).click(function () {
            if ($(this).is(":checked")) {
                if ($(this).val() !== 'new') {
                    $('#card_form').css({opacity: 1.0}).animate({opacity: 0.0}, 500);
                    setTimeout(
                        function () {
                            $('#card_form').css({display: "none"})
                        }, 500
                    );
                }
            }

        });
    });
    $('#newCard').click(function () {
        if ($(this).is(":checked")) {
            $('#card_form').css({opacity: 0.0, display: "block"}).animate({opacity: 1.0}, 500);
        }
    });
}
