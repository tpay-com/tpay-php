<?php

namespace Tpay\OriginApi\Tests\Fixtures;

use Tpay\OriginApi\PaymentForms\PaymentBasicForms;

class TestPaymentBasicForms extends PaymentBasicForms
{
    public function __construct()
    {
        $this->merchantId = 1010;
        $this->merchantSecret = 'demo';
        parent::__construct();
    }
}
