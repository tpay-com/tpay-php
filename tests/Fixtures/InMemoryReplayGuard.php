<?php

namespace Tpay\OriginApi\Tests\Fixtures;

use Tpay\OriginApi\Webhook\NotificationReplayGuardInterface;

/**
 * In-memory store of processed notification fingerprints.
 */
class InMemoryReplayGuard implements NotificationReplayGuardInterface
{
    /** @var array<string, bool> */
    public $processed = [];

    public function isProcessed($fingerprint)
    {
        return isset($this->processed[$fingerprint]);
    }

    public function markProcessed($fingerprint)
    {
        $this->processed[$fingerprint] = true;
    }
}
