<?php

namespace Tpay\OriginApi\Tests\Notifications;

use Psr\Log\LoggerInterface;
use Tpay\OriginApi\Notifications\BasicNotificationHandler;
use Tpay\OriginApi\Tests\Utilities\LoggerTest;
use Tpay\OriginApi\Tests\Webhook\TestableJWSVerifiedPaymentNotification;
use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Utilities\Util;

/**
 * BasicNotificationHandler: JWS verification, rules for the fields not covered by md5sum, logging after verification.
 */
class BasicNotificationHandlerTest extends NotificationTestCase
{
    const SECRET = 'sekret_sklepu_A_123456';

    /**
     * Sets the JWS header after the globals are backed up, whatever order PHPUnit runs the hooks in
     * (PHPUnit 5.7 runs the hooks of a subclass first).
     *
     * @before
     */
    public function backupGlobals()
    {
        parent::backupGlobals();
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = 'header..signature';
    }

    public function testValidNotificationIsConfirmed()
    {
        $_SERVER['REMOTE_ADDR'] = self::TPAY_IP;
        $_POST = $this->basicPost();

        $captured = $this->capture(function () {
            return (new TestBasicNotificationHandler())->checkPayment();
        });

        $this->assertNull($captured['exception']);
        $this->assertSame('TRUE', $captured['output']);
        $this->assertSame('TR-ABCD-1234', $captured['result']['tr_id']);
    }

    /**
     * @dataProvider tamperedFields
     *
     * @param string $message
     */
    public function testFieldsNotCoveredByMd5sumAreChecked(array $fields, $message)
    {
        $_SERVER['REMOTE_ADDR'] = self::TPAY_IP;
        $_POST = $this->basicPost($fields);

        $captured = $this->capture(function () {
            return (new TestBasicNotificationHandler())->checkPayment();
        });

        $this->assertInstanceOf(TException::class, $captured['exception']);
        $this->assertNotFalse(strpos($captured['exception']->getMessage(), $message), $captured['exception']->getMessage());
        $this->assertSame('', $captured['output']);
    }

    public function tamperedFields()
    {
        return [
            [['tr_paid' => '0.01'], 'Paid amount differs from transaction amount'],
            [['tr_error' => 'surcharge'], 'Payment notification with error status rejected'],
            [['tr_error' => 'overpay', 'tr_paid' => '300.00'], 'Payment notification with error status rejected'],
            [['test_mode' => '1'], 'Test mode notification rejected'],
        ];
    }

    public function testStrictCheckCanBeDisabledAndTestModeAllowed()
    {
        $_SERVER['REMOTE_ADDR'] = self::TPAY_IP;
        $_POST = $this->basicPost(['tr_paid' => '300.00', 'tr_error' => 'overpay', 'test_mode' => '1']);
        $handler = (new TestBasicNotificationHandler())->setStrictPaymentCheck(false)->setAllowTestMode(true);

        $captured = $this->capture(function () use ($handler) {
            return $handler->checkPayment('');
        });

        $this->assertNull($captured['exception']);
        $this->assertSame(300.0, $captured['result']['tr_paid']);
    }

    public function testTestModeIsAcceptedInSandboxMode()
    {
        $_SERVER['REMOTE_ADDR'] = self::TPAY_IP;
        $_POST = $this->basicPost(['test_mode' => '1']);
        $handler = (new TestBasicNotificationHandler())->setJwsProductionMode(false);

        $captured = $this->capture(function () use ($handler) {
            return $handler->checkPayment('');
        });

        $this->assertNull($captured['exception']);
    }

    public function testChargebackIsNotCheckedAgainstPaidAmount()
    {
        $_SERVER['REMOTE_ADDR'] = self::TPAY_IP;
        $_POST = $this->basicPost(['tr_status' => 'CHARGEBACK', 'tr_paid' => '0.00']);

        $captured = $this->capture(function () {
            return (new TestBasicNotificationHandler())->checkPayment('');
        });

        $this->assertNull($captured['exception']);
    }

    public function testNotificationWithJwsHeaderIsVerifiedAndBoundToMerchant()
    {
        $_SERVER['REMOTE_ADDR'] = self::TPAY_IP;
        $_POST = $this->basicPost();
        $handler = new TestBasicNotificationHandler();

        $captured = $this->capture(function () use ($handler) {
            return $handler->checkPayment();
        });

        $this->assertNull($captured['exception']);
        $this->assertSame(1, $handler->verifier->jwsChecks);

        $handler = new TestBasicNotificationHandler();
        $handler->jwsValid = false;
        $captured = $this->capture(function () use ($handler) {
            return $handler->checkPayment();
        });

        $this->assertInstanceOf(TException::class, $captured['exception']);
        $this->assertSame('', $captured['output']);
    }

    /**
     * @dataProvider missingJwsHeaders
     *
     * @param mixed $header
     */
    public function testNotificationWithoutJwsHeaderIsRejected($header)
    {
        $_SERVER['REMOTE_ADDR'] = self::TPAY_IP;
        unset($_SERVER['HTTP_X_JWS_SIGNATURE']);
        if (null !== $header) {
            $_SERVER['HTTP_X_JWS_SIGNATURE'] = $header;
        }
        $_POST = $this->basicPost();
        $handler = new TestBasicNotificationHandler();

        $captured = $this->capture(function () use ($handler) {
            return $handler->checkPayment();
        });

        $this->assertInstanceOf(TException::class, $captured['exception']);
        $this->assertNotFalse(strpos($captured['exception']->getMessage(), 'Missing X-JWS-Signature header'));
        $this->assertSame('', $captured['output']);
        $this->assertNull($handler->verifier);
    }

    public function missingJwsHeaders()
    {
        return [[null], [''], [['header..signature']]];
    }

    public function testInvalidTransactionIdIsNotReflectedAndMd5IsCheckedFirst()
    {
        $_SERVER['REMOTE_ADDR'] = self::TPAY_IP;
        $_POST = $this->basicPost(['tr_id' => '<script>alert(1)</script>TR-1'], 'wrong_secret');

        $captured = $this->capture(function () {
            return (new TestBasicNotificationHandler())->checkPayment();
        });

        $this->assertInstanceOf(TException::class, $captured['exception']);
        $this->assertNotFalse(strpos($captured['exception']->getMessage(), 'MD5 checksum is invalid'));
        $this->assertFalse(strpos($captured['exception']->getMessage(), '<script>'));
    }

    public function testRejectedNotificationIsNotLogged()
    {
        $messages = [];
        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('log')->willReturnCallback(function ($level, $message) use (&$messages) {
            $messages[] = (string) $message;
        });
        LoggerTest::setLoggerState($logger);
        Util::$loggingEnabled = true;

        try {
            $_SERVER['REMOTE_ADDR'] = self::TPAY_IP;
            $_POST = $this->basicPost(['tr_desc' => "FORGED\n===========================\nfake entry"], 'wrong_secret');

            $this->capture(function () {
                return (new TestBasicNotificationHandler())->checkPayment();
            });
        } finally {
            LoggerTest::setLoggerState(null);
        }

        foreach ($messages as $message) {
            $this->assertFalse(strpos($message, 'FORGED'), $message);
        }
    }

    /**
     * @param string $secret
     *
     * @return array
     */
    private function basicPost(array $override = [], $secret = self::SECRET)
    {
        $post = array_merge([
            'id' => '1010',
            'tr_id' => 'TR-ABCD-1234',
            'tr_date' => '2026-12-07 12:00:00',
            'tr_crc' => 'order-42',
            'tr_amount' => '250.00',
            'tr_paid' => '250.00',
            'tr_desc' => 'Order 42',
            'tr_status' => 'TRUE',
            'tr_error' => 'none',
            'tr_email' => 'customer@example.com',
        ], $override);
        $post['md5sum'] = md5($post['id'].$post['tr_id'].$post['tr_amount'].$post['tr_crc'].$secret);

        return $post;
    }
}

class TestBasicNotificationHandler extends BasicNotificationHandler
{
    /** @var null|TestableJWSVerifiedPaymentNotification */
    public $verifier;

    /** @var bool */
    public $jwsValid = true;

    public function __construct()
    {
        $this->merchantId = 1010;
        $this->merchantSecret = BasicNotificationHandlerTest::SECRET;
        parent::__construct();
    }

    protected function createJwsVerifier()
    {
        $this->verifier = new TestableJWSVerifiedPaymentNotification(
            (string) $this->merchantSecret,
            $this->jwsProductionMode,
            'sha1',
            $this->merchantId
        );
        $this->verifier->jwsValid = $this->jwsValid;

        return $this->verifier;
    }
}
