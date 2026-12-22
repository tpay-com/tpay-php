<?php

namespace Tpay\OriginApi\Tests\Utilities;

use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Tpay\OriginApi\PaymentOptions\BasicPaymentOptions;
use Tpay\OriginApi\Tests\Fixtures\TestPaymentCard;
use Tpay\OriginApi\Utilities\Lang;
use Tpay\OriginApi\Utilities\Logger;
use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Utilities\Util;
use Tpay\OriginApi\Validators\PaymentTypes\PaymentTypeBasic;

/**
 * Exception messages do not contain the rejected input; log entries cannot be lost or forged by input values.
 */
class ExceptionMessagesAndLogForgingTest extends TestCase
{
    const PAYLOAD = '<img src=x onerror=alert(1)>';

    /** @var string */
    private $logDir;

    /** @before */
    public function prepare()
    {
        LoggerTest::setLoggerState(null);
        Util::$loggingEnabled = true;
        Util::$customLogPatch = null;
        $this->logDir = sys_get_temp_dir().'/tpay_forging_test_'.uniqid();
        mkdir($this->logDir);
    }

    /** @after */
    public function cleanUp()
    {
        Util::$loggingEnabled = true;
        Util::$customLogPatch = null;
        LoggerTest::setLoggerState(null);
        array_map('unlink', glob($this->logDir.'/*') ?: []);
        rmdir($this->logDir);
    }

    public function testRejectedValuesAreNotReflectedInExceptionMessages()
    {
        $card = new TestPaymentCard();
        $calls = [
            function () { (new MessagesBasicOptions())->setTransactionID('x'.self::PAYLOAD.'TR-1'); },
            function () { (new MessagesBasicOptions())->validateConfig(new PaymentTypeBasic(), [self::PAYLOAD => '1']); },
            function () use ($card) { $card->setCurrency('X'.self::PAYLOAD); },
            function () use ($card) { $card->setCurrency('99'); },
            function () use ($card) { $card->setCurrency(999); },
            function () use ($card) { $card->setAmount(self::PAYLOAD); },
            function () { (new Lang())->setLang(self::PAYLOAD); },
        ];

        foreach ($calls as $i => $call) {
            try {
                $call();
                $this->fail('TException expected in call '.$i);
            } catch (TException $e) {
                foreach ([self::PAYLOAD, '<img', '999', 'X'] as $value) {
                    $this->assertFalse(strpos($e->getMessage(), $value), 'Call '.$i.': '.$e->getMessage());
                }
            }
        }
    }

    public function testEntryWithInvalidUtf8IsStillLogged()
    {
        $messages = [];
        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('log')->willReturnCallback(function ($level, $message) use (&$messages) {
            $messages[] = $message;
        });
        Logger::setLogger($logger);

        Util::log('Notification', "tr_desc => \xB1\x31 invalid");

        $this->assertCount(1, $messages);
        $this->assertTrue(is_string($messages[0]) && '' !== $messages[0]);
        $this->assertNotNull(json_decode($messages[0], true));
    }

    public function testInputCannotForgeFileLogEntries()
    {
        Logger::setLogPath($this->logDir);

        Util::log("Title\n===========================\nFake title", "line 1\n===========================\nFAKE\r\nip: 1.2.3.4");
        Util::logLine("Check MD5: 1\n===========================\nFAKE LINE");

        $lines = file(glob($this->logDir.'/log_*.log')[0], FILE_IGNORE_NEW_LINES);
        $separators = array_values(array_filter($lines, function ($line) {
            return 0 === strpos($line, '===');
        }));
        $this->assertCount(2, $separators, implode("\n", $lines));
        foreach ($lines as $line) {
            $this->assertNotSame(0, strpos($line, 'FAKE'), $line);
            $this->assertNotSame(0, strpos($line, 'ip: 1.2.3.4'), $line);
            $this->assertFalse(strpos($line, "\r"), $line);
        }
    }
}

class MessagesBasicOptions extends BasicPaymentOptions
{
    public function __construct()
    {
        $this->merchantId = 1010;
        $this->merchantSecret = 'demo';
        parent::__construct();
    }
}
