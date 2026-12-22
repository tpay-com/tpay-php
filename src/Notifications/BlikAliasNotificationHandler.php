<?php

namespace Tpay\OriginApi\Notifications;

use Tpay\OriginApi\PaymentOptions\BasicPaymentOptions;
use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Utilities\Util;
use Tpay\OriginApi\Validators\PaymentTypes\PaymentTypeBlikAlias;
use Tpay\OriginApi\Webhook\JWSVerifiedPaymentNotification;
use Tpay\OriginApi\Webhook\NotificationReplayGuardInterface;

class BlikAliasNotificationHandler extends BasicPaymentOptions
{
    /**
     * Which Tpay environment signs the notifications: true - production (https://secure.tpay.com/x509/...),
     * false - sandbox (https://secure.sandbox.tpay.com/x509/...)
     *
     * @var bool
     */
    protected $jwsProductionMode = true;

    /** @var null|NotificationReplayGuardInterface */
    private $replayGuard;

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
     * Optional store of already confirmed notifications (see NotificationReplayGuardInterface).
     *
     * @return $this
     */
    public function setReplayGuard(NotificationReplayGuardInterface $replayGuard)
    {
        $this->replayGuard = $replayGuard;

        return $this;
    }

    /**
     * Check BLIK alias notification (ALIAS_REGISTER / ALIAS_UNREGISTER / ALIAS_UPDATE / ALIAS_EXPIRED) from Tpay server.
     * Display information to prevent sending repeated notifications.
     *
     * Requires the X-JWS-Signature header; fields are read from the JWS-signed request body (see
     * JWSVerifiedPaymentNotification). The deprecated "md5sum" field is not verified.
     *
     * @throws TException
     *
     * @return array
     *
     * @internal param string $paymentType optional payment type default is 'basic'
     */
    public function checkAliasNotification()
    {
        if (!$this->hasJwsSignatureHeader()) {
            throw new TException('Missing X-JWS-Signature header - BLIK alias notification rejected');
        }
        $verifier = $this->createJwsVerifier();
        $res = $this->checkJwsSignedAliasNotification($verifier);
        Util::log('Blik notification', "Verified params: \n".print_r(Util::maskSensitiveData($res), true));

        echo 'TRUE';

        if (null !== $this->replayGuard) {
            $this->replayGuard->markProcessed((string) $verifier->getNotificationFingerprint());
        }

        return $res;
    }

    /**
     * Verifier of the Tpay JWS signature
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
    private function hasJwsSignatureHeader()
    {
        return isset($_SERVER['HTTP_X_JWS_SIGNATURE'])
            && is_string($_SERVER['HTTP_X_JWS_SIGNATURE'])
            && '' !== $_SERVER['HTTP_X_JWS_SIGNATURE'];
    }

    /**
     * @throws TException
     *
     * @return array
     */
    private function checkJwsSignedAliasNotification(JWSVerifiedPaymentNotification $verifier)
    {
        // fields come from the signed body
        $fields = $verifier->verifyJwsSignature();

        $res = $this->getResponseFromData(new PaymentTypeBlikAlias(), $fields);
        $id = is_string($fields['id']) || is_int($fields['id']) ? (string) $fields['id'] : '';
        if (1 !== preg_match('/^[0-9]+$/D', $id) || $id !== (string) $this->merchantId) {
            throw new TException('BLIK alias notification is not addressed to this merchant');
        }

        $fingerprint = $verifier->getNotificationFingerprint();
        if (null !== $this->replayGuard && $this->replayGuard->isProcessed((string) $fingerprint)) {
            throw new TException(
                'Notification already processed',
                NotificationReplayGuardInterface::REPLAY_ERROR_CODE
            );
        }

        return $res;
    }
}
