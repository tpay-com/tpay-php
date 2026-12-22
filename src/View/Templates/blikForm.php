<link rel="stylesheet" type="text/css" href="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml(Tpay\OriginApi\Utilities\Util::sanitizeUrl($data['static_files_url'])); ?>View/Styles/style.css"/>
<div class="tpay-insidebg" id="main-payment">
    <div class="tpay-header-wrapper">
        <div class="tpay-header-logo">
            <img class="tpay-logo" src="https://tpay.com/img/banners/tpay_logo_white.svg"/>
        </div>
        <div class="tpay-header-belt"></div>
    </div>
    <div class="tpay-panel-inside-content">
        <div class="tpay-channel-form-wrapper tpay-content-wrapper-class">
            <img src="https://secure.tpay.com/_/banks/b64.png"/>
            <form action="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml(Tpay\OriginApi\Utilities\Util::sanitizeUrl($data['action_url'])); ?>" method="post" id="tpay-blik-form">
                <div class="tpay-row">
                    <div class="tpay-input-blik-code">
                        <div class="tpay-input-wrapper">
                            <div class="tpay-input-label"
                                 title="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('blik_info')); ?>"><?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('codeInputText')); ?></div>
                            <input id="blik_code"
                                   name="blik_code"
                                   pattern="\d*"
                                   type="tel"
                                   autocomplete="off"
                                   maxlength="6"
                                   minlength="6"
                                   placeholder="000000"
                                   tabindex="1"
                                   value=""
                                   class="tpay-input-value tpay-blik-input"
                            />
                        </div>
                    </div>
                </div>
                <div class="tpay-amPmCheckbox">
                    <input id="tpay-accept-regulations-checkbox" type="checkbox" name="regulations" value="0">
                    <label for="tpay-accept-regulations-checkbox" class="tpay-info-label">
                        <?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('accept')); ?> <a href="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml(Tpay\OriginApi\Utilities\Util::sanitizeUrl($data['regulation_url'])); ?>"
                                                       target="_blank" rel="noopener noreferrer"><?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('regulations_url')); ?></a>
                        <?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('regulations')); ?>
                    </label>
                </div>
            </form>
        </div>
        <div class="tpay-buttons-holder">
            <input class="tpay-pay-button" id="tpay-payment-submit" type="submit" value="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('pay')); ?>">
        </div>
    </div>
</div>
<script type="text/javascript">
    var regulation_checkbox = document.getElementById('tpay-accept-regulations-checkbox'),
        submit_form_input = document.getElementById('tpay-payment-submit'),
        blik_code_input = document.getElementById('blik_code');
    submit_form_input.onclick = function () {
        if (regulation_checkbox.value == 0) {
            alert(<?php echo Tpay\OriginApi\Utilities\Util::escapeJs($lang->get('acceptance_is_required')); ?>);
            return false;
        }
        if (blik_code_input.value.length !== 6 || /^\d+$/.test(blik_code_input.value) === false) {
            alert(<?php echo Tpay\OriginApi\Utilities\Util::escapeJs($lang->get('blik_code_error')); ?>);
            return false;
        }
        document.getElementById('tpay-blik-form').submit();
        return true;
    };
    regulation_checkbox.onchange = function () {
        regulation_checkbox.value = (this.checked) ? 1 : 0;
    };
</script>
