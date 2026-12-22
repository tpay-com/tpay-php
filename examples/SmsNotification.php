<?php

namespace Tpay\Example;

use Tpay\OriginApi\PaymentSMS;

include_once 'config.php';
include_once 'loader.php';

final class SmsNotification extends PaymentSMS
{
    public function __construct()
    {
        // While configuring your SMS service, add the query ?check_sms in redirect URL or remove this check.
        if (filter_input(INPUT_GET, 'check_sms')) {
            $this->handleSmsNotification();
        }
    }

    public function handleSmsNotification()
    {
        // hash (tfHash) of YOUR SMS widget from the merchant panel - codes of other widgets are rejected
        $result = $this->setExpectedTfHash('your_widget_hash')->doSmsRequest();

        echo '<h1>sprawdzenie SMS</h1>';
        echo 'result: '.(int) $result;
    }
}
new SmsNotification();
