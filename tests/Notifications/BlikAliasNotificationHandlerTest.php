<?php

namespace Tpay\OriginApi\Tests\Notifications;

use Tpay\OriginApi\Tests\Fixtures\TestBlikAliasNotificationHandler;
use Tpay\OriginApi\Utilities\TException;

/**
 * Tests of BlikAliasNotificationHandler: the X-JWS-Signature header is required.
 */
class BlikAliasNotificationHandlerTest extends NotificationTestCase
{
    const MISSING_JWS = 'Missing X-JWS-Signature header';

    public function testSpoofedForwardedForIsRejected()
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $_SERVER['HTTP_X_FORWARDED_FOR'] = self::TPAY_IP;
        $_POST = $this->aliasPost();
        $handler = new TestBlikAliasNotificationHandler();
        $handler->enableForwardedIPValidation();

        $this->assertRejectedWithoutJws($handler);
    }

    public function testDisabledIpValidationIsRefused()
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $_POST = $this->aliasPost();
        $handler = new TestBlikAliasNotificationHandler();
        $handler->disableValidationServerIP();

        $this->assertRejectedWithoutJws($handler);
    }

    public function testMalformedMd5sumIsRejected()
    {
        $_SERVER['REMOTE_ADDR'] = self::TPAY_IP;
        $_POST = $this->aliasPost('not-a-md5');

        $this->assertRejectedWithoutJws(new TestBlikAliasNotificationHandler());
    }

    public function testNotificationWithoutJwsFromTpayServerIsRejected()
    {
        $_SERVER['REMOTE_ADDR'] = self::TPAY_IP;
        $_POST = $this->aliasPost();

        $this->assertRejectedWithoutJws(new TestBlikAliasNotificationHandler());
    }

    public function testNotificationWithEmptyJwsFromTpayServerIsRejected()
    {
        $_SERVER['REMOTE_ADDR'] = self::TPAY_IP;
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = '';
        $_POST = $this->aliasPost();

        $this->assertRejectedWithoutJws(new TestBlikAliasNotificationHandler());
    }

    public function testNotificationWithoutJwsFromTrustedProxyForwardingTpayServerIsRejected()
    {
        $_SERVER['REMOTE_ADDR'] = self::PROXY_IP;
        $_SERVER['HTTP_X_FORWARDED_FOR'] = self::TPAY_IP;
        $_POST = $this->aliasPost();
        $handler = new TestBlikAliasNotificationHandler();
        $handler->setTrustedProxies(['10.0.0.0/8']);
        $handler->enableForwardedIPValidation();

        $this->assertRejectedWithoutJws($handler);
    }

    /** @param TestBlikAliasNotificationHandler $handler */
    private function assertRejectedWithoutJws($handler)
    {
        $captured = $this->capture(function () use ($handler) {
            return $handler->checkAliasNotification();
        });

        $this->assertInstanceOf(TException::class, $captured['exception']);
        $this->assertNotFalse(strpos($captured['exception']->getMessage(), self::MISSING_JWS));
        $this->assertSame('', $captured['output']);
        $this->assertNull($captured['result']);
    }

    /**
     * @param string $md5sum
     *
     * @return array
     */
    private function aliasPost($md5sum = '0123456789abcdef0123456789abcdef')
    {
        return [
            'id' => '1010',
            'event' => 'ALIAS_REGISTER',
            'msg_value' => ['value' => 'user_alias_1', 'type' => 'UID', 'expirationDate' => '2030-12-10 09:27:59'],
            'md5sum' => $md5sum,
        ];
    }
}
