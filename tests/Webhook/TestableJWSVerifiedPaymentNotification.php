<?php

namespace Tpay\OriginApi\Tests\Webhook;

use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Webhook\JWSVerifiedPaymentNotification;

/**
 * Test double simulating a genuine Tpay JWS signature (or its failure) without network access.
 * The fields are parsed from the request body (by default the form-encoded \$_POST, like a real Tpay notification).
 */
class TestableJWSVerifiedPaymentNotification extends JWSVerifiedPaymentNotification
{
    /** @var int */
    public $jwsChecks = 0;

    /** @var bool */
    public $jwsValid = true;

    public $body;

    /**
     * @param mixed           $merchantSecret
     * @param bool            $productionMode
     * @param string          $cardHashAlg
     * @param null|int|string $merchantId     merchant id of the test notifications by default
     */
    public function __construct($merchantSecret, $productionMode = true, $cardHashAlg = 'sha1', $merchantId = 1010)
    {
        parent::__construct($merchantSecret, $productionMode, $cardHashAlg, $merchantId);
    }

    protected function parseJwsHeader()
    {
        return [
            'headers' => 'header',
            'signature' => 'signature',
            'x5u' => 'https://secure.tpay.com/x509/notifications-jws.pem',
        ];
    }

    protected function getRequestBody()
    {
        return null !== $this->body ? $this->body : http_build_query($_POST);
    }

    protected function checkJwsSignature()
    {
        if (!$this->jwsValid) {
            throw new TException('FALSE - Invalid JWS signature');
        }
        $this->jwsChecks++;
    }
}
