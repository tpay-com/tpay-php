<?php

namespace Tpay\OriginApi\Tests\Fixtures;

use Tpay\OriginApi\Notifications\BlikAliasNotificationHandler;

class TestBlikAliasNotificationHandler extends BlikAliasNotificationHandler
{
    public function __construct()
    {
        $this->merchantId = 1010;
        $this->merchantSecret = 'demo';
        parent::__construct();
    }
}
