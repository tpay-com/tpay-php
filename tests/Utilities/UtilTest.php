<?php

namespace Tpay\OriginApi\Tests\Utilities;

use PHPUnit\Framework\TestCase;
use Tpay\OriginApi\Utilities\Util;

class UtilTest extends TestCase
{
    /** @var string */
    private $logDir;

    /** @before */
    public function prepare()
    {
        LoggerTest::setLoggerState(null);
        $this->logDir = sys_get_temp_dir().'/tpay_util_test_'.uniqid().'/';
        mkdir($this->logDir);
    }

    /** @after */
    public function cleanUp()
    {
        Util::$loggingEnabled = true;
        Util::$customLogPatch = null;
        LoggerTest::setLoggerState(null);
        array_map('unlink', glob($this->logDir.'*') ?: []);
        @rmdir($this->logDir);
    }

    public function testNoLogFileByDefault()
    {
        Util::log('test', 'test');
        Util::logLine('test');

        clearstatcache();
        $this->assertFalse(file_exists(sprintf('%s/../../src/Logs/log_%s.log', __DIR__, date('Y-m-d'))));
    }

    public function testLogged()
    {
        Util::$customLogPatch = $this->logDir;

        Util::log('test', 'test');

        $this->assertFileExists($this->logFilename());
    }

    public function testLineLogged()
    {
        Util::$customLogPatch = $this->logDir;

        Util::logLine('test');

        $this->assertFileExists($this->logFilename());
    }

    public function testDisableLogging()
    {
        Util::$loggingEnabled = false;
        Util::$customLogPatch = $this->logDir;

        Util::log('test', 'test');

        $this->assertFalse(is_readable($this->logFilename()));
    }

    protected function logFilename()
    {
        return sprintf('%slog_%s.log', $this->logDir, date('Y-m-d'));
    }
}
