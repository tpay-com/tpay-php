<?php

namespace Tpay\OriginApi\Tests\Fixtures;

use Tpay\OriginApi\Utilities\ObjectsHelper;

/**
 * Exposes the cURL client the SDK creates for every API request (no request is sent).
 */
class TestCurlFactory extends ObjectsHelper
{
    public function createCurlForTest()
    {
        return $this->createCurl();
    }
}
