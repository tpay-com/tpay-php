<script type="text/javascript">
    function redirect() {
        var form = document.getElementById('tpay-payment');
        if (form) {
            form.submit();
        }
    }
</script>
<link rel="stylesheet" type="text/css" href="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml(Tpay\OriginApi\Utilities\Util::sanitizeUrl($data['static_files_url'])); ?>View/Styles/style.css"/>
<div class="tpay-payment-form-wrapper">
<form id="tpay-payment" class="tpay-form" action="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml(Tpay\OriginApi\Utilities\Util::sanitizeUrl($data['action_url'])); ?>" method="POST"
      accept-charset="UTF-8">
    <?php foreach ($data['fields'] as $name => $value) { ?>
        <input <?php if ('group' === $name) {
            echo ' id="tpay-channel-input" ';
        }
        if ('accept_tos' === $name) {
            echo ' id="tpay-regulations-input" ';
        } ?> type="hidden"
             name="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($name); ?>"
             value="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($value); ?>">
        <?php
    }
?>
    <?php if (true === $data['show_regulations_checkbox']) { ?>
        <div class="tpay-amPmCheckbox">
            <input id="tpay-accept-regulations-checkbox" type="checkbox" name="regulations" value="0">
            <label for="tpay-accept-regulations-checkbox" class="tpay-info-label">
                <?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('accept')); ?> <a href="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml(Tpay\OriginApi\Utilities\Util::sanitizeUrl($data['regulation_url'])); ?>"
                                               target="_blank" rel="noopener noreferrer"><?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('regulations_url')); ?></a>
                <?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('regulations')); ?>
            </label>
        </div>
    <?php } ?>
    <div class="tpay-buttons-holder">
        <input class="tpay-pay-button" id="tpay-payment-submit" type="submit" value="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('pay')); ?>">
    </div>
</form>
</div>

<script type="text/javascript">
    (function () {
        var regulation_checkbox = document.getElementById('tpay-accept-regulations-checkbox'),
            submit_form_input = document.getElementById('tpay-payment-submit'),
            regulations_form_input = document.getElementById('tpay-regulations-input');
        <?php if (true === $data['show_regulations_checkbox']) { ?>
        if (submit_form_input) {
            var handleSubmitClick = function (event) {
                if (regulations_form_input && regulations_form_input.value == 0) {
                    alert(<?php echo Tpay\OriginApi\Utilities\Util::escapeJs($lang->get('acceptance_is_required')); ?>);
                    if (event && event.preventDefault) {
                        event.preventDefault();
                    }
                    return false;
                }
                return true;
            };
            if (submit_form_input.addEventListener) {
                submit_form_input.addEventListener('click', handleSubmitClick, false);
            } else {
                submit_form_input.onclick = handleSubmitClick;
            }
        }
        if (regulation_checkbox) {
            var handleCheckboxChange = function () {
                if (regulations_form_input) {
                    regulations_form_input.value = (this.checked) ? 1 : 0;
                }
            };
            if (regulation_checkbox.addEventListener) {
                regulation_checkbox.addEventListener('change', handleCheckboxChange, false);
            } else {
                regulation_checkbox.onchange = handleCheckboxChange;
            }
        }
        <?php } ?>
        <?php if (!empty($data['redirect'])) { ?>
        if (document.readyState === 'loading' && document.addEventListener) {
            document.addEventListener('DOMContentLoaded', redirect, false);
        } else {
            redirect();
        }
        <?php } ?>
    })();
</script>
