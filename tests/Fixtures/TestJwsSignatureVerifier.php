<?php

namespace Tpay\OriginApi\Tests\Fixtures;

use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Webhook\JWSVerifiedPaymentNotification;

/**
 * Real JWS verification (header, x5u, certificate chain, RSA signature) with the network and php://input replaced:
 * certificates come from JwsTestKit (the test CA plays the role of tpay-jws-root.pem), the body is given explicitly.
 */
class TestJwsSignatureVerifier extends JWSVerifiedPaymentNotification
{
    /** @var array<string> */
    public $fetchedUrls = [];

    /** @var string date the signing certificate validity is checked against */
    public $validationDate = 'now';

    /** @var string */
    private $body;

    /** @var string */
    private $signerCertificate;

    /**
     * @param string          $body
     * @param bool            $productionMode
     * @param string          $signerCertificate PEM served under x5u
     * @param string          $merchantSecret
     * @param string          $cardHashAlg
     * @param null|int|string $merchantId
     */
    public function __construct($body, $productionMode = true, $signerCertificate = null, $merchantSecret = 'demo', $cardHashAlg = 'sha1', $merchantId = 1010)
    {
        parent::__construct($merchantSecret, $productionMode, $cardHashAlg, $merchantId);
        $this->body = $body;
        $this->signerCertificate = null === $signerCertificate
            ? JwsTestKit::certificate(JwsTestKit::SIGNER) : $signerCertificate;
    }

    protected function getRequestBody()
    {
        return $this->body;
    }

    protected function getCertificateValidationDate()
    {
        return $this->validationDate;
    }

    protected function fetchResource($url)
    {
        $this->fetchedUrls[] = $url;
        $file = substr($url, strrpos($url, '/') + 1);

        if ('tpay-jws-root.pem' === $file) {
            return JwsTestKit::certificate(JwsTestKit::ROOT);
        }
        if ('notifications-jws.pem' === $file) {
            return $this->signerCertificate;
        }

        throw new TException('Unable to download JWS certificate');
    }
}
