<?php

namespace Tpay\OriginApi\Tests\Notifications;

use Tpay\OriginApi\Tests\Fixtures\TestCardNotificationHandler;
use Tpay\OriginApi\Utilities\TException;

/**
 * Tests of CardNotificationHandler ("sign" verification, server IP).
 */
class CardNotificationHandlerTest extends NotificationTestCase
{
    public function testForgedNotificationWithSpoofedForwardedForIsRejectedWithoutConfirmation()
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $_SERVER['HTTP_X_FORWARDED_FOR'] = self::TPAY_IP;
        $_POST = $this->salePost('0000000000000000000000000000000000000000');
        $handler = new TestCardNotificationHandler();
        $handler->enableForwardedIPValidation();

        $captured = $this->capture(function () use ($handler) {
            return $handler->handleNotification();
        });

        $this->assertInstanceOf(TException::class, $captured['exception']);
        $this->assertSame('', $captured['output']);
    }

    public function testForgedSignFromTpayIpIsRejectedWithoutConfirmation()
    {
        $_SERVER['REMOTE_ADDR'] = self::TPAY_IP;
        $_POST = $this->salePost('0000000000000000000000000000000000000000');

        $captured = $this->capture(function () {
            return (new TestCardNotificationHandler())->handleNotification();
        });

        $this->assertInstanceOf(TException::class, $captured['exception']);
        $this->assertStringHas('invalid checksum', $captured['exception']->getMessage());
        $this->assertSame('', $captured['output']);
    }

    public function testForgedSignIsRejectedEvenWithIpValidationDisabled()
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $_POST = $this->salePost(sha1('anything'));
        $handler = new TestCardNotificationHandler();
        $handler->disableValidationServerIP();

        $captured = $this->capture(function () use ($handler) {
            return $handler->handleNotification();
        });

        $this->assertInstanceOf(TException::class, $captured['exception']);
        $this->assertSame('', $captured['output']);
    }

    public function testNotificationSignedWithAnotherShopCodeIsRejected()
    {
        $_SERVER['REMOTE_ADDR'] = self::TPAY_IP;
        $_POST = $this->salePost(null, 'kod_weryfikacyjny_sklepu_B');

        $captured = $this->capture(function () {
            return (new TestCardNotificationHandler())->handleNotification();
        });

        $this->assertInstanceOf(TException::class, $captured['exception']);
        $this->assertSame('', $captured['output']);
    }

    public function testValidNotificationIsConfirmed()
    {
        $_SERVER['REMOTE_ADDR'] = self::TPAY_IP;
        $_POST = $this->salePost();

        $captured = $this->capture(function () {
            return (new TestCardNotificationHandler())->handleNotification();
        });

        $this->assertNull($captured['exception']);
        $this->assertSame('{"result":"1"}', $captured['output']);
        $this->assertSame('correct', $captured['result']['status']);
    }

    public function testValidNotificationBehindTrustedProxyIsConfirmed()
    {
        $_SERVER['REMOTE_ADDR'] = self::PROXY_IP;
        $_SERVER['HTTP_X_FORWARDED_FOR'] = self::ATTACKER_IP.', '.self::TPAY_IP;
        $_POST = $this->salePost();
        $handler = new TestCardNotificationHandler();
        $handler->setTrustedProxies(['10.0.0.0/8'])->enableForwardedIPValidation();

        $captured = $this->capture(function () use ($handler) {
            return $handler->handleNotification();
        });

        $this->assertNull($captured['exception']);
        $this->assertSame('{"result":"1"}', $captured['output']);
    }

    public function testValidCardSignIsComparedInConstantTimeAndCaseInsensitive()
    {
        $handler = new TestCardNotificationHandler();
        $handler->setAmount('10.00')->setCurrency(985)->setOrderID('ORDER1');
        $saleAuth = 't59c28295aeb071b0cf6471b24f727f6456998de';
        $sign = sha1('sale'.$saleAuth.'ORDER1****111198510.002026-12-15 10:00:00correct'
            .TestCardNotificationHandler::VERIFICATION_CODE);

        $handler->validateCardSign(strtoupper($sign), $saleAuth, '****1111', '2026-12-15 10:00:00', 'correct');

        $this->expectException(TException::class);
        $handler->validateCardSign(['array'], $saleAuth, '****1111', '2026-12-15 10:00:00', 'correct');
    }

    /**
     * @param null|string $sign
     * @param string      $code
     *
     * @return array
     */
    private function salePost($sign = null, $code = TestCardNotificationHandler::VERIFICATION_CODE)
    {
        $post = [
            'type' => 'sale',
            'sale_auth' => 't59c28295aeb071b0cf6471b24f727f6456998de',
            'order_id' => 'ORDER1',
            'card' => '****1111',
            'currency' => '985',
            'amount' => '10.00',
            'date' => '2026-12-15 10:00:00',
            'status' => 'correct',
        ];
        $post['sign'] = null !== $sign ? $sign : sha1(
            'sale'.$post['sale_auth'].$post['order_id'].''.$post['card'].$post['currency'].$post['amount']
            .$post['date'].$post['status'].''.$code
        );

        return $post;
    }

    private function assertStringHas($needle, $haystack)
    {
        $this->assertNotFalse(strpos($haystack, $needle), $haystack);
    }
}
