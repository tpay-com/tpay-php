<?php

namespace Tpay\OriginApi\Tests\Fixtures;

/**
 * BLIK alias handler with the JWS verifier working on the test PKI and the given raw body.
 */
class TestJwsBlikAliasNotificationHandler extends TestBlikAliasNotificationHandler
{
    /** @var null|TestJwsSignatureVerifier */
    public $verifier;

    /** @var string date the signing certificate validity is checked against */
    public $validationDate = 'now';

    /** @var string */
    private $body;

    /** @var null|string */
    private $signerCertificate;

    /**
     * @param string      $body              raw request body seen by the JWS verifier
     * @param null|string $signerCertificate PEM served under x5u (default: certificate issued by the test Tpay CA)
     */
    public function __construct($body, $signerCertificate = null)
    {
        parent::__construct();
        $this->body = $body;
        $this->signerCertificate = $signerCertificate;
    }

    protected function createJwsVerifier()
    {
        $this->verifier = new TestJwsSignatureVerifier(
            $this->body,
            $this->jwsProductionMode,
            $this->signerCertificate,
            (string) $this->merchantSecret,
            'sha1',
            $this->merchantId
        );
        $this->verifier->validationDate = $this->validationDate;

        return $this->verifier;
    }
}
