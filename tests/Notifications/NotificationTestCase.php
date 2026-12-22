<?php

namespace Tpay\OriginApi\Tests\Notifications;

use Exception;
use PHPUnit\Framework\TestCase;
use Tpay\OriginApi\Utilities\Util;

abstract class NotificationTestCase extends TestCase
{
    const TPAY_IP = '195.149.229.109';
    const ATTACKER_IP = '203.0.113.55';
    const PROXY_IP = '10.0.0.5';

    /** @var array */
    private $postBackup;

    /** @var array */
    private $serverBackup;

    /** @var bool */
    private $loggingBackup;

    /** @before */
    public function backupGlobals()
    {
        $this->postBackup = $_POST;
        $this->serverBackup = $_SERVER;
        $this->loggingBackup = Util::$loggingEnabled;
        Util::$loggingEnabled = false;
        unset($_SERVER['HTTP_X_FORWARDED_FOR']);
    }

    /** @after */
    public function restoreGlobals()
    {
        $_POST = $this->postBackup;
        $_SERVER = $this->serverBackup;
        Util::$loggingEnabled = $this->loggingBackup;
    }

    /**
     * Runs $callback, returns ['output' => string, 'exception' => null|Exception, 'result' => mixed]
     *
     * @return array
     */
    protected function capture(callable $callback)
    {
        $exception = null;
        $result = null;
        ob_start();
        try {
            $result = $callback();
        } catch (Exception $e) {
            $exception = $e;
        }
        $output = ob_get_clean();

        return ['output' => $output, 'exception' => $exception, 'result' => $result];
    }
}
