<?php

namespace Tpay\OriginApi\Tests;

use PHPUnit\Framework\TestCase;
use Tpay\OriginApi\PaymentSMS;
use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Utilities\Util;

/**
 * SMS codes are verified against the merchant's own widget hash; only status "1" means a valid code.
 */
class PaymentSMSTest extends TestCase
{
    const OWN_HASH = 'hash_widgetu_sklepu_A';

    /** @var array */
    private $postBackup;

    /** @var bool */
    private $loggingBackup;

    /** @before */
    public function backupGlobals()
    {
        $this->postBackup = $_POST;
        $this->loggingBackup = Util::$loggingEnabled;
        Util::$loggingEnabled = false;
    }

    /** @after */
    public function restoreGlobals()
    {
        $_POST = $this->postBackup;
        Util::$loggingEnabled = $this->loggingBackup;
    }

    public function testWidgetHashMustBeConfigured()
    {
        $_POST = ['tfCodeToCheck' => 'ABC123', 'tfHash' => self::OWN_HASH];
        $sms = new TestPaymentSMS();

        $this->expectException(TException::class);
        $this->expectExceptionMessage('SMS widget hash is not configured');

        $sms->doSmsRequest();
    }

    public function testCodeOfAnotherWidgetIsRejectedWithoutRequest()
    {
        $_POST = ['tfCodeToCheck' => 'CHEAP1', 'tfHash' => 'hash_taniego_widgetu_B'];
        $sms = (new TestPaymentSMS())->setExpectedTfHash(self::OWN_HASH);

        try {
            $sms->doSmsRequest();
            $this->fail('TException expected');
        } catch (TException $e) {
            $this->assertFalse(strpos($e->getMessage(), 'hash_taniego_widgetu_B'));
        }
        $this->assertNull($sms->sentParams);
    }

    public function testConfiguredHashIsSentToTpay()
    {
        $_POST = ['tfCodeToCheck' => 'ABC123'];
        $sms = (new TestPaymentSMS())->setExpectedTfHash(self::OWN_HASH);
        $sms->fakeResponse = "1\n";

        $this->assertTrue($sms->doSmsRequest());
        $this->assertSame(['tfCodeToCheck' => 'ABC123', 'tfHash' => self::OWN_HASH], $sms->sentParams);
    }

    /**
     * @dataProvider responses
     *
     * @param mixed $response
     * @param bool  $valid
     */
    public function testOnlyStatusOneIsValid($response, $valid)
    {
        $_POST = ['tfCodeToCheck' => 'ABC123', 'tfHash' => self::OWN_HASH];
        $sms = (new TestPaymentSMS())->setExpectedTfHash(self::OWN_HASH);
        $sms->fakeResponse = $response;

        $this->assertSame($valid, $sms->doSmsRequest());
    }

    public function responses()
    {
        return [
            ["1\nOK", true],
            ["1\r\n", true],
            ["0\nInvalid code", false],
            ["-1\nError", false],
            ["2\n", false],
            ['', false],
            [false, false],
            [null, false],
        ];
    }

    public function testMissingCodeIsRejected()
    {
        $_POST = [];
        $sms = (new TestPaymentSMS())->setExpectedTfHash(self::OWN_HASH);

        $this->expectException(TException::class);
        $this->expectExceptionMessage('Invalid input data');

        $sms->doSmsRequest();
    }
}

class TestPaymentSMS extends PaymentSMS
{
    /** @var mixed */
    public $fakeResponse;

    /** @var null|array */
    public $sentParams;

    public function requests($url, $params)
    {
        $this->sentParams = $params;

        return $this->fakeResponse;
    }
}
