<?php

namespace Tpay\OriginApi\Utilities;

use Psr\Log\LoggerInterface;
use ReflectionMethod;

$tpayPsrLogHasReturnType = false;
if (PHP_VERSION_ID >= 80000 && interface_exists(LoggerInterface::class)) {
    $tpayPsrLogMethod = new ReflectionMethod(LoggerInterface::class, 'log');
    $tpayPsrLogHasReturnType = method_exists($tpayPsrLogMethod, 'hasReturnType') && $tpayPsrLogMethod->hasReturnType();
}

if ($tpayPsrLogHasReturnType) {
    require_once __DIR__.'/Psr3V3LoggerBridge.inc';

    /**
     * Logs into daily files (PSR-3 v3). Used only when file logging is enabled explicitly
     * (Logger::enableLogging(), Logger::setLogPath() or Util::$customLogPatch).
     * Files are created with 0600 permissions and rotated by size. Keep the log directory outside the web root.
     */
    class FileLogger extends AbstractFileLogger implements LoggerInterface
    {
        use Psr3V3LoggerBridge;
    }
} else {
    /**
     * Logs into daily files (PSR-3 v1/v2). Used only when file logging is enabled explicitly
     * (Logger::enableLogging(), Logger::setLogPath() or Util::$customLogPatch).
     * Files are created with 0600 permissions and rotated by size. Keep the log directory outside the web root.
     */
    class FileLogger extends AbstractFileLogger implements LoggerInterface
    {
        public function log($level, $message, array $context = [])
        {
            $this->writeLogEntry($level, $message, $context);
        }
    }
}
