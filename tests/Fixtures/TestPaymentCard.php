<?php

namespace Tpay\OriginApi\Tests\Fixtures;

use Tpay\OriginApi\PaymentCard;

/**
 * PaymentCard with the HTTP layer replaced by a canned Card API response.
 */
class TestPaymentCard extends PaymentCard
{
    const VERIFICATION_CODE = 'kod_weryfikacyjny_sklepu_A';

    /** @var mixed */
    public $fakeResponse;

    /** @var array */
    public $sentParams = [];

    public function __construct()
    {
        $this->cardApiKey = 'test_card_api_key';
        $this->cardApiPass = 'test_card_api_pass';
        $this->cardVerificationCode = self::VERIFICATION_CODE;
        $this->cardKeyRSA = 'dGVzdF9yc2Ffa2V5';
        $this->cardHashAlg = 'sha1';
        parent::__construct();
    }

    public function requests($url, $params)
    {
        $this->sentParams = $params;

        return $this->fakeResponse;
    }
}
