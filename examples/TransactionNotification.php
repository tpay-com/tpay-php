<?php

namespace Tpay\Example;

use Tpay\OriginApi\Notifications\BasicNotificationHandler;

include_once 'config.php';
include_once 'loader.php';

final class TransactionNotification extends BasicNotificationHandler
{
    public function __construct()
    {
        $this->merchantSecret = 'demo';
        $this->merchantId = 1010;
        parent::__construct();
        // use setJwsProductionMode(false) for sandbox notifications
    }

    /** @return array */
    public function getTpayNotification()
    {
        return $this->checkPayment();
    }
}
/*
 * Example $paymentDetails response
    Array
    (
        [id] => 12345
        [tr_id] => TR-BRA-79FR0X
        [tr_date] => 2019-07-22 08:45:23
        [tr_crc] => order_200
        [tr_amount] => 40.96
        [tr_paid] => 40.96
        [tr_desc] => Tpay shop
        [tr_status] => TRUE
        [tr_error] => none
        [tr_email] => customer@example.com
        [test_mode] => 1
        [md5sum] => 0d1cf3083e2fe3b49d046c28e28d120c
    )
 */

$notification = (new TransactionNotification())->getTpayNotification();
