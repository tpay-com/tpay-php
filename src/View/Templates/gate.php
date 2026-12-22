<?php
if (!defined('STATIC_FILES_URL')) {
    define('STATIC_FILES_URL', 'static_files_url');
}
if (!defined('CARD_SAVE_ALLOWED')) {
    define('CARD_SAVE_ALLOWED', 'card_save_allowed');
}
?>

<form method="post" id="card_payment_form" name="card_payment_form"
      class="tpay-groups-wrapper">
    <input type="hidden" name="carddata" id="carddata" value=""/>
    <input type="hidden" name="card_vendor" id="card_vendor" value=""/>
    <div class="tpay-channel-form-wrapper tpay-content-wrapper-class">
        <div id="card_payment" class="tpay-input-wrapper">
            <div class="tpay-col">
                <div class="tpay-row">
                    <div class="tpay-input-wrapper">
                        <div class="tpay-input-credit-card-number">
                            <div class="tpay-input-label"><?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('card_number')); ?></div>
                            <input id="card_number"
                                   pattern="\d*"
                                   autocompletetype="cc-number"
                                   size="30"
                                   type="tel"
                                   autocomplete="off"
                                   maxlength="23"
                                   placeholder="XXXX XXXX XXXX XXXX"
                                   tabindex="1"
                                   value=""
                                   class="tpay-input-value"
                            />
                            <div class="tpay-card-icon "></div>
                        </div>
                    </div>

                    <?php if ($data['showPayerFields']) { ?>
                        <div class="tpay-input-wrapper">
                            <div class="tpay-input-label"><?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('name_on_card')); ?></div>
                            <input type="text"
                                   id="c_name"
                                   placeholder="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('name_surname')); ?>"
                                   autocomplete="off"
                                   name="client_name"
                                   maxlength="64"
                                   tabindex="4"
                                   value=""
                                   class="tpay-input-value"
                            />
                        </div>
                    <?php } ?>
                </div>
            </div>
            <div class="tpay-col">
                <div class="tpay-row">
                    <div class="tpay-expiration-date-input tpay-input-wrapper">
                        <div class="tpay-input-label"><?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('expiration_date')); ?></div>
                        <input id="expiry_date"
                               maxlength="9"
                               type="tel"
                               placeholder="01 / 2020"
                               autocomplete="off"
                               autocompletetype="cc-exp"
                               tabindex="2"
                               value=""
                               class="tpay-input-value"
                        />
                    </div>
                    <div class="tpay-cvv-input tpay-input-wrapper">
                        <div class="tpay-input-label tpay-input-cvc" title="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('signature')); ?>">CVC</div>
                        <input id="cvc"
                               maxlength="4"
                               type="tel"
                               autocomplete="off"
                               autocompletetype="cc-cvc"
                               placeholder="XXX"
                               tabindex="3"
                               value=""
                               class="tpay-input-value"
                        />
                    </div>
                    <?php if ($data['showPayerFields']) { ?>
                        <div class="tpay-input-wrapper">
                            <div class="tpay-input-label">E-mail</div>
                            <input type="text"
                                   id="c_email"
                                   data-formance_algorithm="complex"
                                   autocomplete="off"
                                   placeholder="E-mail"
                                   name="client_email"
                                   value=""
                                   maxlength="64"
                                   tabindex="5"
                                   class="tpay-input-value"
                            />
                        </div>
                    <?php } ?>
                </div>
            </div>
        </div>
    </div>
    <?php if ($data[CARD_SAVE_ALLOWED]) { ?>
        <div class="tpay-amPmCheckbox">
            <input type="checkbox" id="card_save" name="card_save"/>
            <label for="card_save"
                   class="tpay-info-label"
                   title="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('save_card_info')); ?>"><?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('save_card')); ?>
            </label>
        </div>
    <?php } ?>
    <p id="info_msg_not_supported" style="display: none"><?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('not_supported_card')); ?></p>
    <p id="info_msg_not_valid" style="display: none"><?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('not_valid_card')); ?></p>
</form>

<script type="text/javascript">
    (function () {
        var staticBaseUrl = <?php echo Tpay\OriginApi\Utilities\Util::escapeJs(Tpay\OriginApi\Utilities\Util::sanitizeUrl($data[STATIC_FILES_URL])); ?>,
            redirectUrl = <?php echo Tpay\OriginApi\Utilities\Util::escapeJs(Tpay\OriginApi\Utilities\Util::sanitizeUrl($data['payment_redirect_path'])); ?>,
            rsaKey = <?php echo Tpay\OriginApi\Utilities\Util::escapeJs($data['rsa_key']); ?>,
            queue = [];

        if (typeof window.jQuery === 'undefined') {
            queue.push(staticBaseUrl + 'View/JS/jquery.min.js');
        }
        if (typeof window.jQuery === 'undefined' || typeof window.jQuery.formance === 'undefined') {
            queue.push(staticBaseUrl + 'View/JS/jquery.formance.min.js');
        }
        if (typeof window.JSEncrypt === 'undefined') {
            queue.push(staticBaseUrl + 'View/JS/jsencrypt.min.js');
        }
        if (typeof window.Base64 === 'undefined') {
            queue.push(staticBaseUrl + 'View/JS/string_routines.js');
        }
        if (typeof window.jQuery === 'undefined' || typeof window.jQuery.payment === 'undefined') {
            queue.push(staticBaseUrl + 'View/JS/jquery.payment.js');
        }
        if (typeof window.CardPayment === 'undefined') {
            queue.push(staticBaseUrl + 'View/JS/cardPayment.js');
        }

        function initCardGate() {
            if (typeof window.jQuery !== 'undefined' && typeof window.CardPayment === 'function') {
                window.jQuery(function () {
                    new window.CardPayment(redirectUrl, rsaKey);
                });
            }
        }

        function loadNext(index) {
            if (index >= queue.length) {
                initCardGate();
                return;
            }
            var script = document.createElement('script');
            script.type = 'text/javascript';
            script.src = queue[index];
            script.onload = function () {
                loadNext(index + 1);
            };
            script.onerror = function () {
                loadNext(index + 1);
            };
            (document.head || document.getElementsByTagName('head')[0] || document.body).appendChild(script);
        }

        loadNext(0);
    })();
</script>
