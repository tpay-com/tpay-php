<?php

namespace Tpay\OriginApi\Notifications;

use Tpay\OriginApi\PaymentOptions\BasicPaymentOptions;
use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Utilities\Util;
use Tpay\OriginApi\Webhook\JWSVerifiedPaymentNotification;

class BasicNotificationHandler extends BasicPaymentOptions
{
    /** Statuses confirming the payment, checked by the strict payment rules */
    const PAID_STATUSES = ['TRUE', 'PAID'];

    /**
     * Which Tpay environment signs the notifications: true - production, false - sandbox.
     * In production mode notifications with test_mode = 1 are rejected (see setAllowTestMode()).
     *
     * @var bool
     */
    protected $jwsProductionMode = true;

    /**
     * For TRUE / PAID notifications require tr_paid = tr_amount and tr_error = none
     *
     * @var bool
     */
    protected $strictPaymentCheck = true;

    protected $allowTestMode;

    /**
     * @param bool $productionMode true - production notifications (default), false - sandbox notifications
     *
     * @return $this
     */
    public function setJwsProductionMode($productionMode)
    {
        $this->jwsProductionMode = (bool) $productionMode;

        return $this;
    }

    /**
     * Turn off the check that a TRUE / PAID notification has tr_paid equal to tr_amount and tr_error = none
     * (only when overpayments / surcharges are accepted and handled by the shop).
     *
     * @param bool $strict
     *
     * @return $this
     */
    public function setStrictPaymentCheck($strict)
    {
        $this->strictPaymentCheck = (bool) $strict;

        return $this;
    }

    /**
     * Accept notifications with test_mode = 1 (by default accepted only in sandbox mode).
     *
     * @param bool $allow
     *
     * @return $this
     */
    public function setAllowTestMode($allow)
    {
        $this->allowTestMode = (bool) $allow;

        return $this;
    }

    /**
     * Check cURL request from tpay server after payment.
     * This method check server ip, X-JWS-Signature over the raw request body, required fields and md5 checksum sent by
     * payment server, then the paid amount, error and test mode fields that md5sum does not cover.
     * Display information to prevent sending repeated notifications.
     *
     * @param string $response Print response to Tpay server (enum: 'TRUE', 'FALSE').
     *                         If empty, then you have to print it somewhere else to avoid rescheduling notifications
     *
     * @throws TException
     *
     * @return array
     */
    public function checkPayment($response = 'TRUE')
    {
        if (true === $this->validateServerIP && false === $this->isTpayServer()) {
            throw new TException('Request is not from secure server');
        }

        if (!$this->hasJwsSignatureHeader()) {
            throw new TException('Missing X-JWS-Signature header - basic payment notification rejected');
        }
        // fields come from the JWS-signed body; md5sum and merchant id are checked by the verifier
        $res = $this->createJwsVerifier()->getNotification();
        $this->setTransactionID($res['tr_id']);
        $this->checkPaymentFields($res);
        Util::log('Basic payment notification', "Verified params: \n".print_r(Util::maskSensitiveData($res), true));

        if (!empty($response) && is_string($response)) {
            echo $response;
        }

        return $res;
    }

    /**
     * Verifier of the Tpay JWS signature bound to this merchant
     *
     * @return JWSVerifiedPaymentNotification
     */
    protected function createJwsVerifier()
    {
        return new JWSVerifiedPaymentNotification(
            (string) $this->merchantSecret,
            $this->jwsProductionMode,
            'sha1',
            $this->merchantId
        );
    }

    /** @return bool */
    protected function hasJwsSignatureHeader()
    {
        return isset($_SERVER['HTTP_X_JWS_SIGNATURE'])
            && is_string($_SERVER['HTTP_X_JWS_SIGNATURE'])
            && '' !== $_SERVER['HTTP_X_JWS_SIGNATURE'];
    }

    /**
     * Rules for fields not covered by md5sum
     *
     * @throws TException
     */
    protected function checkPaymentFields(array $res)
    {
        $testModeAllowed = null === $this->allowTestMode ? !$this->jwsProductionMode : $this->allowTestMode;
        if (!$testModeAllowed && isset($res['test_mode']) && 1 === (int) $res['test_mode']) {
            throw new TException('Test mode notification rejected');
        }
        if (!$this->strictPaymentCheck || !in_array(strtoupper((string) $res['tr_status']), self::PAID_STATUSES, true)) {
            return;
        }
        if ('none' !== $res['tr_error']) {
            throw new TException('Payment notification with error status rejected');
        }
        if (number_format($res['tr_paid'], 2, '.', '') !== number_format($res['tr_amount'], 2, '.', '')) {
            throw new TException('Paid amount differs from transaction amount');
        }
    }
}
