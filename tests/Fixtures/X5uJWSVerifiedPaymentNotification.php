<?php

namespace Tpay\OriginApi\Tests\Fixtures;

use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Webhook\JWSVerifiedPaymentNotification;

/**
 * Real JWS header / x5u validation, but every network access is recorded and blocked.
 */
class X5uJWSVerifiedPaymentNotification extends JWSVerifiedPaymentNotification
{
    /** @var array<string> */
    public $fetchedUrls = [];

    public $body;

    /**
     * @param mixed           $merchantSecret
     * @param bool            $productionMode
     * @param string          $cardHashAlg
     * @param null|int|string $merchantId
     */
    public function __construct($merchantSecret, $productionMode = true, $cardHashAlg = 'sha1', $merchantId = 1010)
    {
        parent::__construct($merchantSecret, $productionMode, $cardHashAlg, $merchantId);
    }

    public function exposeFetchContextOptions()
    {
        return $this->getFetchContextOptions();
    }

    protected function getRequestBody()
    {
        return null !== $this->body ? $this->body : http_build_query($_POST);
    }

    protected function fetchResource($url)
    {
        $this->fetchedUrls[] = $url;

        throw new TException('Network access blocked in test');
    }
}
