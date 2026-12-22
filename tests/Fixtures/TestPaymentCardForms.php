<?php

namespace Tpay\OriginApi\Tests\Fixtures;

use Tpay\OriginApi\PaymentForms\PaymentCardForms;

class TestPaymentCardForms extends PaymentCardForms
{
    public function __construct($rsaKey = 'dGVzdF9yc2Ffa2V5')
    {
        $this->cardApiKey = 'test_card_api_key';
        $this->cardApiPass = 'test_card_api_pass';
        $this->cardVerificationCode = 'kod_weryfikacyjny';
        $this->cardKeyRSA = $rsaKey;
        $this->cardHashAlg = 'sha1';
        parent::__construct();
    }
}
