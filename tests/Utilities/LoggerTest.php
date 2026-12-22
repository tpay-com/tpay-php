<?php

namespace Tpay\OriginApi\Tests\Utilities;

use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionProperty;
use Tpay\OriginApi\Utilities\FileLogger;
use Tpay\OriginApi\Utilities\Logger;
use Tpay\OriginApi\Utilities\TException;

class LoggerTest extends TestCase
{
    /** @var string */
    private $logDir;

    /** @before */
    public function resetLogger()
    {
        self::setLoggerState(null);
        $this->logDir = sys_get_temp_dir().'/tpay_logger_test_'.uniqid().'/';
        mkdir($this->logDir);
    }

    /** @after */
    public function cleanUp()
    {
        self::setLoggerState(null);
        array_map('unlink', glob($this->logDir.'*') ?: []);
        @rmdir($this->logDir);
    }

    public function testNothingIsLoggedToFilesByDefault()
    {
        Logger::log('test', 'test');

        $this->assertInstanceOf(NullLogger::class, Logger::getLogger());
        $this->assertFileNotExistsCompat($this->defaultLogFilename());
    }

    public function testLogged()
    {
        Logger::setLogPath($this->logDir);

        Logger::log('test', 'test');

        $this->assertFileExists($this->logFilename($this->logDir));
    }

    public function testLineLogged()
    {
        Logger::setLogPath($this->logDir);

        Logger::logLine('test');

        $this->assertFileExists($this->logFilename($this->logDir));
    }

    public function testLineLoggedWithPsrLogger()
    {
        Logger::setLogger(new NullLogger());

        Logger::logLine('test');

        $this->assertInstanceOf(NullLogger::class, Logger::getLogger());
    }

    public function testDisableLogging()
    {
        Logger::disableLogging();

        Logger::log('test', 'test');

        $this->assertInstanceOf(NullLogger::class, Logger::getLogger());
    }

    public function testEnableLoggingFromDefaultState()
    {
        Logger::enableLogging();

        $this->assertInstanceOf(FileLogger::class, Logger::getLogger());
    }

    public function testCannotEnableLoggingTwice()
    {
        $this->expectException(TException::class);
        $this->expectExceptionMessage('Logging is already enabled');

        Logger::setLogPath($this->logDir);

        Logger::enableLogging();
    }

    public function testLogFileIsNotReadableByOthers()
    {
        if ('\\' === DIRECTORY_SEPARATOR) {
            $this->markTestSkipped('POSIX permissions only');
        }
        Logger::setLogPath($this->logDir);

        Logger::log('test', 'test');

        clearstatcache();
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->logFilename($this->logDir))), -4));
    }

    public function testFileLoggerIsPsr3LoggerWithMaskedContext()
    {
        $logger = new FileLogger($this->logDir);
        $this->assertInstanceOf(LoggerInterface::class, $logger);

        $logger->warning('payment {id} token {cli_auth}', ['id' => 'TR-1', 'cli_auth' => 'secret-token']);

        $content = file_get_contents($this->logFilename($this->logDir));
        $this->assertNotFalse(strpos($content, 'Raw log entry [WARNING]'));
        $this->assertNotFalse(strpos($content, 'payment TR-1 token'));
        $this->assertFalse(strpos($content, 'secret-token'));
    }

    public function testLogFileIsRotatedBySize()
    {
        $logger = new FileLogger($this->logDir, 10);

        $logger->info('first entry');
        $logger->info('second entry');

        clearstatcache();
        $this->assertFileExists($this->logFilename($this->logDir).'.1');
        $this->assertFalse(strpos(file_get_contents($this->logFilename($this->logDir)), 'first entry'));
    }

    /** @param null|object $logger */
    public static function setLoggerState($logger)
    {
        $property = new ReflectionProperty(Logger::class, 'logger');
        $property->setAccessible(true);
        $property->setValue(null, $logger);
    }

    protected function logFilename($logPath)
    {
        return sprintf('%slog_%s.log', $logPath, date('Y-m-d'));
    }

    protected function defaultLogFilename()
    {
        return sprintf('%s/../../src/Logs/log_%s.log', __DIR__, date('Y-m-d'));
    }

    /** @param string $file */
    private function assertFileNotExistsCompat($file)
    {
        clearstatcache();
        $this->assertFalse(file_exists($file), $file.' should not exist');
    }
}
