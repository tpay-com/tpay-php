<form id="tpay-payment" class="tpay-form" action="<?php
echo Tpay\OriginApi\Utilities\Util::escapeHtml(Tpay\OriginApi\Utilities\Util::sanitizeUrl($data['action_url'])); ?>" method="POST">
    <input type="hidden" name="sale_auth" value="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($data['sale_auth']); ?>"/>
    <input id="tpay-payment-submit" type="submit" value="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml($lang->get('pay')); ?>">
</form>
