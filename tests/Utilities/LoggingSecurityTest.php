<?php

namespace Tpay\OriginApi\Tests\Utilities;

use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Tpay\OriginApi\Tests\Fixtures\TestPaymentCard;
use Tpay\OriginApi\Utilities\Logger;
use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Utilities\Util;

/**
 * Tests of log masking, log file permissions and TException logging.
 */
class LoggingSecurityTest extends TestCase
{
    const CLI_AUTH = 't59c_TOKEN_00000000000000000000000000000';

    /** @var string */
    private $logDir;

    /** @before */
    public function prepare()
    {
        LoggerTest::setLoggerState(null);
        Util::$loggingEnabled = true;
        Util::$customLogPatch = null;
        $this->logDir = sys_get_temp_dir().'/tpay_logsec_test_'.uniqid().'/';
        mkdir($this->logDir);
    }

    /** @after */
    public function cleanUp()
    {
        Util::$loggingEnabled = true;
        Util::$customLogPatch = null;
        LoggerTest::setLoggerState(null);
        if (is_dir($this->logDir)) {
            chmod($this->logDir, 0700);
            array_map('unlink', glob($this->logDir.'*') ?: []);
            rmdir($this->logDir);
        }
    }

    public function testCardOperationWritesNoLogFileByDefault()
    {
        $defaultLog = sprintf('%s/../../src/Logs/log_%s.log', __DIR__, date('Y-m-d'));
        $card = new TestPaymentCard();
        $card->fakeResponse = ['result' => 1, 'sale_auth' => str_repeat('a', 40),
            'sign' => sha1(str_repeat('a', 40).TestPaymentCard::VERIFICATION_CODE)];

        $card->setAmount('10.00')->presale('Order 1', self::CLI_AUTH);
        Util::log('Card request params', print_r(['api_password' => 'TEST_SECRET_PASS', 'cli_auth' => self::CLI_AUTH], true));

        clearstatcache();
        $this->assertFalse(file_exists($defaultLog));
    }

    public function testSecretsTokensBlikCodesAndPiiAreMaskedInLogs()
    {
        Util::$customLogPatch = $this->logDir;
        $card = new TestPaymentCard();
        $card->fakeResponse = ['result' => 1, 'sale_auth' => str_repeat('a', 40),
            'sign' => sha1(str_repeat('a', 40).TestPaymentCard::VERIFICATION_CODE)];

        $card->setAmount('10.00')->presale('Order 1', self::CLI_AUTH);
        $card->registerSale('Jan Kowalski', 'jan.kowalski@example.com', 'Order 1', 'ENCRYPTED_CARD_DATA');
        Util::log('Blik request params', print_r(Util::maskSensitiveData([
            'title' => 'TR-1',
            'code' => '777123',
            'alias' => [['value' => 'BLIK_ALIAS_VALUE', 'type' => 'UID']],
        ]), true));
        // safety net for text built by integrators
        Util::log('Custom', "[api_password] => RAW_PASS_1\n{\"cli_auth\":\"RAW_TOKEN_2\"}\napi_password=RAW_PASS_3&x=1");

        $log = file_get_contents($this->logFilename());

        foreach (['test_card_api_pass', 'test_card_api_key', self::CLI_AUTH, 'ENCRYPTED_CARD_DATA', '777123',
            'BLIK_ALIAS_VALUE', 'jan.kowalski@example.com', 'Jan Kowalski', 'RAW_PASS_1', 'RAW_TOKEN_2', 'RAW_PASS_3'] as $secret) {
            $this->assertFalse(strpos($log, $secret), 'Log contains '.$secret);
        }
        $this->assertNotFalse(strpos($log, Util::REDACTED));
    }

    public function testLogFileHasOwnerOnlyPermissions()
    {
        if ('\\' === DIRECTORY_SEPARATOR) {
            $this->markTestSkipped('POSIX permissions only');
        }
        Util::$customLogPatch = $this->logDir;

        Util::log('test', 'test');

        clearstatcache();
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->logFilename())), -4));
    }

    public function testExistingLogFilePermissionsAreRestrictedBeforeWriting()
    {
        if ('\\' === DIRECTORY_SEPARATOR) {
            $this->markTestSkipped('POSIX permissions only');
        }
        Util::$customLogPatch = $this->logDir;
        file_put_contents($this->logFilename(), 'old log');
        chmod($this->logFilename(), 0644);
        Util::log('test', 'new log');
        clearstatcache(true, $this->logFilename());
        $this->assertSame(0600, fileperms($this->logFilename()) & 0777);
        $this->assertNotFalse(strpos(file_get_contents($this->logFilename()), 'new log'));
    }

    public function testDefaultLogDirectoryDeniesHttpAccess()
    {
        $htaccess = file_get_contents(__DIR__.'/../../src/Logs/.htaccess');

        $this->assertNotFalse(strpos($htaccess, 'Require all denied'));
        $this->assertNotFalse(strpos($htaccess, 'Deny from all'));
        $this->assertFileExists(__DIR__.'/../../src/Logs/web.config');
    }

    public function testUnwritableLogDirectoryDoesNotRecurseNorBreakTheFlow()
    {
        if ('\\' === DIRECTORY_SEPARATOR || (function_exists('posix_geteuid') && 0 === posix_geteuid())) {
            $this->markTestSkipped('requires a non-root POSIX user');
        }
        chmod($this->logDir, 0500);
        Util::$customLogPatch = $this->logDir;
        $previousErrorLog = ini_set('error_log', $this->devNull());

        try {
            Util::log('test', 'test');
            $exception = new TException('Some error');
        } finally {
            ini_set('error_log', $previousErrorLog);
        }

        $this->assertSame(0, strpos($exception->getMessage(), '0 : Some error'));
    }

    public function testRecursionIsPreventedWhenLoggerThrows()
    {
        $calls = 0;
        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('log')->willReturnCallback(function () use (&$calls) {
            $calls++;

            // fails like FileLogger on a read-only file system: TException logs itself
            throw new TException('Unable to create or write the log file');
        });
        Logger::setLogger($logger);
        $previousErrorLog = ini_set('error_log', $this->devNull());

        try {
            $exception = new TException('Outer');
        } finally {
            ini_set('error_log', $previousErrorLog);
        }

        $this->assertSame(0, strpos($exception->getMessage(), '0 : Outer'));
        $this->assertSame(1, $calls);
    }

    private function logFilename()
    {
        return sprintf('%slog_%s.log', $this->logDir, date('Y-m-d'));
    }

    private function devNull()
    {
        return '\\' === DIRECTORY_SEPARATOR ? 'NUL' : '/dev/null';
    }
}
