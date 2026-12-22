<?php

namespace Tpay\OriginApi\Tests\Fixtures;

use Tpay\OriginApi\Notifications\CardNotificationHandler;

class TestCardNotificationHandler extends CardNotificationHandler
{
    const VERIFICATION_CODE = 'kod_weryfikacyjny_sklepu_A';
    const HASH_ALG = 'sha1';

    public function __construct()
    {
        $this->cardApiKey = 'test_card_api_key';
        $this->cardApiPass = 'test_card_api_pass';
        $this->cardVerificationCode = self::VERIFICATION_CODE;
        $this->cardKeyRSA = 'dGVzdF9yc2Ffa2V5';
        $this->cardHashAlg = self::HASH_ALG;
        parent::__construct();
    }
}
