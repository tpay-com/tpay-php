<?php

namespace Tpay\OriginApi\Tests\Notifications;

use Tpay\OriginApi\Tests\Fixtures\JwsTestKit;
use Tpay\OriginApi\Tests\Fixtures\TestJwsBlikAliasNotificationHandler;
use Tpay\OriginApi\Utilities\TException;

/**
 * Tests of JWS-signed BLIK alias notifications (test CA + signing certificate from JwsTestKit).
 */
class BlikAliasJwsNotificationTest extends NotificationTestCase
{
    public function testValidJwsNotificationFromUnknownIpIsAccepted()
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $body = $this->aliasBody();
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign($body);
        $handler = new TestJwsBlikAliasNotificationHandler($body);

        $captured = $this->capture(function () use ($handler) {
            return $handler->checkAliasNotification();
        });

        $this->assertNull($captured['exception']);
        $this->assertSame('TRUE', $captured['output']);
        $this->assertSame(1010, $captured['result']['id']);
        $this->assertSame('ALIAS_REGISTER', $captured['result']['event']);
        $this->assertSame('user_alias_1', $captured['result']['msg_value']['value']);
        $this->assertSame([
            'https://secure.tpay.com/x509/notifications-jws.pem',
            'https://secure.tpay.com/x509/tpay-jws-root.pem',
        ], $handler->verifier->fetchedUrls);
    }

    public function testValidJwsNotificationIsAcceptedWithoutIpValidationAndWithoutRemoteAddr()
    {
        unset($_SERVER['REMOTE_ADDR']);
        $body = $this->aliasBody(['event' => 'ALIAS_UNREGISTER', 'md5sum' => '']);
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign($body);
        $handler = new TestJwsBlikAliasNotificationHandler($body);
        $handler->disableValidationServerIP();

        $captured = $this->capture(function () use ($handler) {
            return $handler->checkAliasNotification();
        });

        $this->assertNull($captured['exception']);
        $this->assertSame('TRUE', $captured['output']);
        $this->assertSame('ALIAS_UNREGISTER', $captured['result']['event']);
    }

    public function testValidSandboxJwsNotificationIsAcceptedInSandboxMode()
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $body = $this->aliasBody();
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign($body, 'https://secure.sandbox.tpay.com/x509/notifications-jws.pem');
        $handler = new TestJwsBlikAliasNotificationHandler($body);
        $handler->setJwsProductionMode(false);

        $captured = $this->capture(function () use ($handler) {
            return $handler->checkAliasNotification();
        });

        $this->assertNull($captured['exception']);
        $this->assertSame('TRUE', $captured['output']);
        $this->assertSame('https://secure.sandbox.tpay.com/x509/tpay-jws-root.pem', $handler->verifier->fetchedUrls[1]);
    }

    public function testNotificationWithoutJwsFromUnknownIpIsRejected()
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $body = $this->aliasBody();
        $handler = new TestJwsBlikAliasNotificationHandler($body);

        $this->assertRejected($handler, 'Missing X-JWS-Signature header');
        $this->assertNull($handler->verifier);
    }

    public function testNotificationWithoutJwsFromTpayServerIpIsRejected()
    {
        $_SERVER['REMOTE_ADDR'] = self::TPAY_IP;
        $handler = new TestJwsBlikAliasNotificationHandler($this->aliasBody());

        $this->assertRejected($handler, 'Missing X-JWS-Signature header');
        $this->assertNull($handler->verifier);
    }

    public function testEmptyJwsHeaderFromTpayServerIpIsRejected()
    {
        $_SERVER['REMOTE_ADDR'] = self::TPAY_IP;
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = '';
        $handler = new TestJwsBlikAliasNotificationHandler($this->aliasBody());

        $this->assertRejected($handler, 'Missing X-JWS-Signature header');
        $this->assertNull($handler->verifier);
    }

    public function testNotificationWithoutJwsAndWithDisabledIpValidationIsRejected()
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = '';
        $handler = new TestJwsBlikAliasNotificationHandler($this->aliasBody());
        $handler->disableValidationServerIP();

        $this->assertRejected($handler, 'Missing X-JWS-Signature header');
        $this->assertNull($handler->verifier);
    }

    public function testJwsOverDifferentBodyIsRejected()
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign($this->aliasBody(['msg_value' => ['value' => 'other_alias']]));
        $handler = new TestJwsBlikAliasNotificationHandler($this->aliasBody());

        $this->assertRejected($handler, 'FALSE - Invalid JWS signature');
    }

    public function testJwsSignedWithCertificateNotIssuedByTpayCaIsRejected()
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $body = $this->aliasBody();
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign(
            $body,
            'https://secure.tpay.com/x509/notifications-jws.pem',
            JwsTestKit::ATTACKER_SIGNER
        );
        $handler = new TestJwsBlikAliasNotificationHandler($body, JwsTestKit::certificate(JwsTestKit::ATTACKER_SIGNER));

        $this->assertRejected($handler, 'Signing certificate is not signed by Tpay CA certificate');
    }

    public function testJwsSignedByAnotherKeyThanX5uCertificateIsRejected()
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $body = $this->aliasBody();
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign(
            $body,
            'https://secure.tpay.com/x509/notifications-jws.pem',
            JwsTestKit::ATTACKER_SIGNER
        );
        $handler = new TestJwsBlikAliasNotificationHandler($body);

        $this->assertRejected($handler, 'FALSE - Invalid JWS signature');
    }

    public function testJwsWithForeignX5uIsRejectedWithoutDownload()
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $body = $this->aliasBody();
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign($body, 'https://secure.tpay.com.attacker.example/x509/notifications-jws.pem');
        $handler = new TestJwsBlikAliasNotificationHandler($body);

        $this->assertRejected($handler, 'Wrong x5u url');
        $this->assertSame([], $handler->verifier->fetchedUrls);
    }

    public function testSandboxJwsIsRejectedInProductionMode()
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $body = $this->aliasBody();
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign($body, 'https://secure.sandbox.tpay.com/x509/notifications-jws.pem');
        $handler = new TestJwsBlikAliasNotificationHandler($body);

        $this->assertRejected($handler, 'Wrong x5u url');
    }

    public function testMalformedJwsHeaderIsRejected()
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = 'garbage';
        $handler = new TestJwsBlikAliasNotificationHandler($this->aliasBody());

        $this->assertRejected($handler, 'Invalid JWS header');
    }

    public function testInvalidJwsFromTpayServerIpIsRejectedWithoutIpFallback()
    {
        $_SERVER['REMOTE_ADDR'] = self::TPAY_IP;
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign('tampered');
        $handler = new TestJwsBlikAliasNotificationHandler($this->aliasBody());

        $this->assertRejected($handler, 'FALSE - Invalid JWS signature');
    }

    public function testValidJwsNotificationFromTpayServerIpIsAccepted()
    {
        $_SERVER['REMOTE_ADDR'] = self::TPAY_IP;
        $body = $this->aliasBody(['event' => 'ALIAS_EXPIRED']);
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign($body);
        $handler = new TestJwsBlikAliasNotificationHandler($body);

        $captured = $this->capture(function () use ($handler) {
            return $handler->checkAliasNotification();
        });

        $this->assertNull($captured['exception']);
        $this->assertSame('TRUE', $captured['output']);
        $this->assertSame('ALIAS_EXPIRED', $captured['result']['event']);
    }

    public function testValidJwsNotificationOfAnotherMerchantIsRejected()
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $body = $this->aliasBody(['id' => '2020']);
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign($body);
        $handler = new TestJwsBlikAliasNotificationHandler($body);

        $this->assertRejected($handler, 'Notification is not addressed to this merchant');
    }

    /**
     * @param TestJwsBlikAliasNotificationHandler $handler
     * @param string                              $message
     */
    private function assertRejected($handler, $message)
    {
        $captured = $this->capture(function () use ($handler) {
            return $handler->checkAliasNotification();
        });

        $this->assertInstanceOf(TException::class, $captured['exception']);
        $this->assertStringStartsWith($message, $this->messageWithoutCode($captured['exception']->getMessage()));
        $this->assertSame('', $captured['output']);
    }

    /**
     * TException::getMessage() = "<code> : <message>"
     *
     * @param string $message
     *
     * @return string
     */
    private function messageWithoutCode($message)
    {
        $parts = explode(' : ', $message, 2);

        return isset($parts[1]) ? $parts[1] : $message;
    }

    /**
     * Sets $_POST and returns the raw application/x-www-form-urlencoded body Tpay would send
     *
     * @return string
     */
    private function aliasBody(array $override = [])
    {
        $_POST = array_merge([
            'id' => '1010',
            'event' => 'ALIAS_REGISTER',
            'msg_value' => ['value' => 'user_alias_1', 'type' => 'UID', 'expirationDate' => '2030-12-10 09:27:59'],
            'md5sum' => '0123456789abcdef0123456789abcdef',
        ], $override);

        return http_build_query($_POST);
    }
}
