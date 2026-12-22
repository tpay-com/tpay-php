<?php

namespace Tpay\OriginApi\Webhook;

/**
 * Optional store of processed notifications, provided by the integrator (shared by all application servers).
 *
 *  - isProcessed() is called after the notification has been verified; true rejects it with TException
 *    (code REPLAY_ERROR_CODE),
 *  - markProcessed() is called by BlikAliasNotificationHandler after "TRUE", for JWSVerifiedPaymentNotification
 *    by the integrator via markNotificationProcessed().
 *
 * The fingerprint is the SHA-256 (hex) of the signed request body.
 */
interface NotificationReplayGuardInterface
{
    /** TException code of an already processed notification - answer it like a duplicate (without processing) */
    const REPLAY_ERROR_CODE = 409;

    /**
     * @param string $fingerprint SHA-256 hex of the signed notification body
     *
     * @return bool true if a notification with this fingerprint was already processed
     */
    public function isProcessed($fingerprint);

    /** @param string $fingerprint SHA-256 hex of the signed notification body */
    public function markProcessed($fingerprint);
}
