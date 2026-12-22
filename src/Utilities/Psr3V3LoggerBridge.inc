<?php

namespace Tpay\OriginApi\Utilities;

trait Psr3V3LoggerBridge
{
    public function log($level, $message, array $context = []): void
    {
        $this->writeLogEntry($level, $message, $context);
    }
}
