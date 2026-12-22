<?php

namespace Tpay\OriginApi\Curl;

use Tpay\OriginApi\Utilities\Util;

/**
 * TLS peer and host name verification is enabled by default since 3.0.0; disabling it logs a warning
 * and raises E_USER_WARNING.
 */
class CurlOptions
{
    const TLS_WARNING = 'Tpay library: TLS certificate verification is DISABLED for outgoing API requests. This is insecure and must never be used in production.';

    private $verifyHost = 2;
    private $timeout = 30;
    private $connectTimeout = 15;
    private $verifyPeer = true;

    /** @var null|string path to CA bundle (CURLOPT_CAINFO) */
    private $caInfo;

    /**
     * CURLOPT_VERBOSE (disabled by default).
     *
     * @var bool
     */
    private $verbose = false;

    private $post = true;
    private $returnTransfer = true;
    private $failOnError = true;
    private $followLocation = false;

    /**
     * Set timeout time
     *
     * @param int $timeout
     *
     * @return object
     */
    public function setTimeout($timeout)
    {
        $this->timeout = $timeout;

        return $this;
    }

    /**
     * Set connect timeout time
     *
     * @param int $timeout
     *
     * @return object
     */
    public function setConnectTimeout($timeout)
    {
        $this->connectTimeout = $timeout;

        return $this;
    }

    /**
     * Set host verification (0 disables it - INSECURE, logs a warning and raises E_USER_WARNING)
     *
     * @param int $verifyHost
     *
     * @return object
     */
    public function setVerifyHost($verifyHost)
    {
        if (0 === (int) $verifyHost) {
            static::warnAboutDisabledTlsVerification('CURLOPT_SSL_VERIFYHOST=0');
            $this->verifyHost = 0;
        } else {
            // only 0 (off) and 2 (full host name check) are meaningful; libcurl treats 1 like 2 or rejects it
            $this->verifyHost = 2;
        }

        return $this;
    }

    /**
     * Disable peer verification (INSECURE - logs a warning and raises E_USER_WARNING)
     *
     * @return object
     */
    public function disableVerifyPeer()
    {
        static::warnAboutDisabledTlsVerification('CURLOPT_SSL_VERIFYPEER=false');
        $this->verifyPeer = false;

        return $this;
    }

    /**
     * Disable both TLS peer and host name verification (INSECURE - logs a warning and raises E_USER_WARNING once)
     *
     * @return object
     */
    public function disableTlsVerification()
    {
        static::warnAboutDisabledTlsVerification('CURLOPT_SSL_VERIFYPEER=false, CURLOPT_SSL_VERIFYHOST=0');
        $this->verifyPeer = false;
        $this->verifyHost = 0;

        return $this;
    }

    /**
     * Use custom CA bundle file to verify TLS certificates (instead of disabling verification)
     *
     * @param null|string $caInfo
     *
     * @return object
     */
    public function setCaInfo($caInfo)
    {
        $this->caInfo = (null === $caInfo || '' === $caInfo) ? null : (string) $caInfo;

        return $this;
    }

    /** @param string $option */
    public static function warnAboutDisabledTlsVerification($option)
    {
        $message = static::TLS_WARNING.' ('.$option.')';
        Util::log('SECURITY WARNING', $message);
        trigger_error($message, E_USER_WARNING);
    }

    /**
     * Disable Verbose
     *
     * @return object
     */
    public function disableVerbose()
    {
        $this->verbose = false;

        return $this;
    }

    /**
     * Disable POST
     *
     * @return object
     */
    public function disablePost()
    {
        $this->post = false;

        return $this;
    }

    /**
     * Disable Return Transfer
     *
     * @return object
     */
    public function disableReturnTransfer()
    {
        $this->returnTransfer = false;

        return $this;
    }

    /**
     * Disable Failing on Error
     *
     * @return object
     */
    public function disableFailOnError()
    {
        $this->failOnError = false;

        return $this;
    }

    /**
     * Disable Following Location
     *
     * @return object
     */
    public function disableFollowLocation()
    {
        $this->followLocation = false;

        return $this;
    }

    /**
     * enable peer verification
     *
     * @return object
     */
    public function enableVerifyPeer()
    {
        $this->verifyPeer = true;

        return $this;
    }

    /**
     * Enable Verbose - for local debugging only (the request URL, including the API key, goes to STDERR).
     *
     * @return object
     */
    public function enableVerbose()
    {
        $this->verbose = true;

        return $this;
    }

    /**
     * enable POST
     *
     * @return object
     */
    public function enablePost()
    {
        $this->post = true;

        return $this;
    }

    /**
     * enable Return Transfer
     *
     * @return object
     */
    public function enableReturnTransfer()
    {
        $this->returnTransfer = true;

        return $this;
    }

    /**
     * enable Failing on Error
     *
     * @return object
     */
    public function enableFailOnError()
    {
        $this->failOnError = true;

        return $this;
    }

    /**
     * enable Following Location
     *
     * @return object
     */
    public function enableFollowLocation()
    {
        $this->followLocation = true;

        return $this;
    }

    public function getOptionsArray()
    {
        $options = [
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
            CURLOPT_FOLLOWLOCATION => $this->followLocation,
            CURLOPT_SSL_VERIFYHOST => $this->verifyHost,
            CURLOPT_SSL_VERIFYPEER => $this->verifyPeer,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_VERBOSE => $this->verbose,
            CURLOPT_POST => $this->post,
            CURLOPT_RETURNTRANSFER => $this->returnTransfer,
            CURLOPT_FAILONERROR => $this->failOnError,
        ];
        if (null !== $this->caInfo) {
            $options[CURLOPT_CAINFO] = $this->caInfo;
        }

        return $options;
    }
}
