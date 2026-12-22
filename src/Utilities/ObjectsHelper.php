<?php

namespace Tpay\OriginApi\Utilities;

use Tpay\OriginApi\Curl\Curl;
use Tpay\OriginApi\Dictionaries\NotificationsIP;
use Tpay\OriginApi\Validators\FieldsConfigValidator;

class ObjectsHelper
{
    use FieldsConfigValidator;

    /**
     * Api key
     *
     * @var string
     */
    protected $trApiKey;

    /**
     * Api pass
     *
     * @var string
     */
    protected $trApiPass;

    /**
     * Merchant id
     *
     * @var int
     */
    protected $merchantId;

    /**
     * Merchant secret
     *
     * @var string
     */
    protected $merchantSecret;

    /**
     * Card API key
     *
     * @var string
     */
    protected $cardApiKey;

    /**
     * Card API password
     *
     * @var string
     */
    protected $cardApiPass;

    /**
     * Card API code
     *
     * @var string
     */
    protected $cardVerificationCode;

    /**
     * Card RSA key
     *
     * @var string
     */
    protected $cardKeyRSA;

    /**
     * Card hash algorithm
     *
     * @var string
     */
    protected $cardHashAlg = 'sha1';

    protected $secureIP = NotificationsIP::SECURE_IPS;
    protected $validateServerIP = true;
    protected $validateForwardedIP = false;

    /**
     * Addresses (IP or CIDR) of YOUR reverse proxies / CDN (e.g. Cloudflare ranges).
     * X-Forwarded-For is taken into account only when the request comes directly (REMOTE_ADDR) from one of them.
     *
     * @var array<string>
     */
    protected $trustedProxies = [];

    /**
     * Disables TLS verification of outgoing API requests (local test environments only; logs a warning).
     * Prefer $curlCaInfo when the CA bundle is missing.
     *
     * @var bool
     */
    protected $disableTlsVerification = false;

    /**
     * Optional path to CA bundle used to verify TLS certificates of Tpay API
     *
     * @var null|string
     */
    protected $curlCaInfo;

    protected $transactionApi;
    protected $cardsApi;
    protected $basicClient;
    protected $validator;
    protected $curl;

    /**
     * @param string $url
     * @param array  $params
     *
     * @return array
     */
    public function requests($url, $params)
    {
        $this->curl = $this->createCurl();

        return $this->curl->setRequestUrl($url)
            ->setPostData($params)
            ->enableJSONResponse()
            ->doRequest()
            ->getResult();
    }

    /**
     * Disable TLS verification of outgoing API requests (not for production; logs a warning).
     *
     * @return $this
     */
    public function disableTlsVerification()
    {
        $this->disableTlsVerification = true;

        return $this;
    }

    /** @return $this */
    public function enableTlsVerification()
    {
        $this->disableTlsVerification = false;

        return $this;
    }

    /**
     * Set CA bundle used to verify TLS certificates of Tpay API (use it instead of disabling verification)
     *
     * @param null|string $caInfo
     *
     * @return $this
     */
    public function setCurlCaInfo($caInfo)
    {
        $this->curlCaInfo = $caInfo;

        return $this;
    }

    /**
     * Set trusted reverse proxies / CDN addresses (IP or CIDR) for X-Forwarded-For handling
     *
     * @param array<string> $trustedProxies
     *
     * @return $this
     */
    public function setTrustedProxies(array $trustedProxies)
    {
        $this->trustedProxies = array_values($trustedProxies);

        return $this;
    }

    /**
     * Disabling validation of payment notification server IP
     * Validation of tpay server ip is very important.
     * Use this method only in test mode and be sure to enable validation in production.
     */
    public function disableValidationServerIP()
    {
        $this->validateServerIP = false;

        return $this;
    }

    /** Enabling validation of payment notification server IP */
    public function enableValidationServerIP()
    {
        $this->validateServerIP = true;

        return $this;
    }

    /**
     * CloudFlare protected servers will be validated like all others
     * It is default behavior
     */
    public function disableForwardedIPValidation()
    {
        $this->validateForwardedIP = false;

        return $this;
    }

    /**
     * Enabling validation for CloudFlare / reverse proxy protected servers.
     * Since 3.0.0 X-Forwarded-For is used ONLY when REMOTE_ADDR is one of trusted proxies
     * configured with setTrustedProxies() (or $trustedProxies); otherwise it is ignored.
     */
    public function enableForwardedIPValidation()
    {
        $this->validateForwardedIP = true;

        return $this;
    }

    /**
     * Check if request is called from secure tpay server
     *
     * @return bool
     */
    public function isTpayServer()
    {
        return (new ServerValidator(
            $this->validateServerIP,
            $this->validateForwardedIP,
            $this->secureIP,
            $this->trustedProxies
        )
        )->isValid();
    }

    /**
     * Create cURL client for one API request (TLS verification enabled unless explicitly disabled)
     *
     * @return Curl
     */
    protected function createCurl()
    {
        $curl = new Curl();
        if (!empty($this->curlCaInfo)) {
            $curl->setCaInfo($this->curlCaInfo);
        }
        if (true === $this->disableTlsVerification) {
            $curl->disableTlsVerification();
        }

        return $curl;
    }
}
