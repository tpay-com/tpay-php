<?php

namespace Tpay\OriginApi\Tests\Notifications;

use Tpay\OriginApi\Tests\Fixtures\InMemoryReplayGuard;
use Tpay\OriginApi\Tests\Fixtures\JwsTestKit;
use Tpay\OriginApi\Tests\Fixtures\TestJwsBlikAliasNotificationHandler;
use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Webhook\NotificationReplayGuardInterface;

/**
 * Tests of BLIK alias notification fields read from the JWS-signed body (JwsTestKit).
 */
class BlikAliasSignedBodyTest extends NotificationTestCase
{
    /** multipart/form-data with JWS of the empty body (php://input is empty for multipart) */
    public function testMultipartWithSignatureOfEmptyBodyIsRejected()
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $_SERVER['CONTENT_TYPE'] = 'multipart/form-data; boundary=----x';
        $_POST = $this->forgedPost();
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign('');

        $this->assertRejected(new TestJwsBlikAliasNotificationHandler(''), 'Unsupported notification content type');
    }

    public function testSignatureOfEmptyBodyIsRejectedWhateverTheContentType()
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $_SERVER['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';
        $_POST = $this->forgedPost();
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign('');

        $this->assertRejected(new TestJwsBlikAliasNotificationHandler(''), 'Empty notification body');
    }

    /** signed JSON document of merchant 2020 containing "&id=1010&event=..." sent as form data to 1010 */
    public function testSignedJsonOfAnotherMerchantReplayedAsFormIsRejected()
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $_SERVER['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';
        $body = json_encode([
            'id' => 2020,
            'event' => 'ALIAS_REGISTER',
            'msg_value' => ['value' => 'x&id=1010&event=ALIAS_REGISTER&msg_value[value]=FORGED_VIA_JSON&md5sum=x'],
            'md5sum' => 'x',
        ]);
        $_POST = [];
        parse_str($body, $_POST); // what PHP builds from this body for the form content type
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign($body);

        $this->assertRejected(
            new TestJwsBlikAliasNotificationHandler($body),
            'not addressed to this merchant'
        );
    }

    public function testFieldsComeFromTheSignedBodyNotFromPost()
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $body = $this->formBody(['event' => 'ALIAS_REGISTER', 'msg_value' => ['value' => 'user_alias_1']]);
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign($body);
        $_POST = $this->forgedPost();
        $handler = new TestJwsBlikAliasNotificationHandler($body);

        $captured = $this->capture(function () use ($handler) {
            return $handler->checkAliasNotification();
        });

        $this->assertNull($captured['exception']);
        $this->assertSame('TRUE', $captured['output']);
        $this->assertSame('ALIAS_REGISTER', $captured['result']['event']);
        $this->assertSame('user_alias_1', $captured['result']['msg_value']['value']);
    }

    public function testValidJsonBodyIsAccepted()
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $_SERVER['CONTENT_TYPE'] = 'application/json';
        $_POST = [];
        $body = json_encode([
            'id' => 1010,
            'event' => 'ALIAS_UNREGISTER',
            'msg_value' => ['value' => 'user_alias_2', 'type' => 'UID'],
            'md5sum' => '',
        ]);
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign($body);
        $handler = new TestJwsBlikAliasNotificationHandler($body);

        $captured = $this->capture(function () use ($handler) {
            return $handler->checkAliasNotification();
        });

        $this->assertNull($captured['exception']);
        $this->assertSame('TRUE', $captured['output']);
        $this->assertSame(1010, $captured['result']['id']);
        $this->assertSame('ALIAS_UNREGISTER', $captured['result']['event']);
        $this->assertSame('user_alias_2', $captured['result']['msg_value']['value']);
    }

    /**
     * @dataProvider notExactMerchantIds
     *
     * @param string $id
     */
    public function testMerchantIdMustMatchExactly($id)
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $body = $this->formBody(['id' => $id]);
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign($body);

        $this->assertRejected(
            new TestJwsBlikAliasNotificationHandler($body),
            'not addressed to this merchant'
        );
    }

    public function notExactMerchantIds()
    {
        return [['1010abc'], ['01010'], [' 1010'], ['1010.0'], ['+1010']];
    }

    /**
     * Certificate validity dates (test certificates are valid for 30 days from now)
     *
     * @dataProvider datesOutsideCertificateValidity
     *
     * @param string $date
     */
    public function testCertificateOutsideItsValidityIsRejected($date)
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $body = $this->formBody([]);
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign($body);
        $handler = new TestJwsBlikAliasNotificationHandler($body);
        $handler->validationDate = $date;

        $this->assertRejected($handler, 'Signing certificate is expired or not yet valid');
    }

    public function datesOutsideCertificateValidity()
    {
        return [['+60 days'], ['-2 days']];
    }

    public function testReplayGuardRejectsAnAlreadyConfirmedNotification()
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $body = $this->formBody([]);
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign($body);
        $guard = new InMemoryReplayGuard();

        $first = new TestJwsBlikAliasNotificationHandler($body);
        $first->setReplayGuard($guard);
        $captured = $this->capture(function () use ($first) {
            return $first->checkAliasNotification();
        });
        $this->assertNull($captured['exception']);
        $this->assertSame('TRUE', $captured['output']);
        $this->assertSame([hash('sha256', $body) => true], $guard->processed);

        $replay = new TestJwsBlikAliasNotificationHandler($body);
        $replay->setReplayGuard($guard);
        $this->assertRejected($replay, 'Notification already processed');
        $captured = $this->capture(function () use ($replay) {
            return $replay->checkAliasNotification();
        });
        $this->assertSame(NotificationReplayGuardInterface::REPLAY_ERROR_CODE, $captured['exception']->getCode());
    }

    public function testWithoutReplayGuardTheSameNotificationIsAcceptedAgain()
    {
        $_SERVER['REMOTE_ADDR'] = self::ATTACKER_IP;
        $body = $this->formBody([]);
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign($body);

        foreach ([1, 2] as $attempt) {
            $handler = new TestJwsBlikAliasNotificationHandler($body);
            $captured = $this->capture(function () use ($handler) {
                return $handler->checkAliasNotification();
            });
            $this->assertNull($captured['exception'], 'attempt '.$attempt);
            $this->assertSame('TRUE', $captured['output']);
        }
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
        $this->assertNotFalse(strpos($captured['exception']->getMessage(), $message), $captured['exception']->getMessage());
        $this->assertSame('', $captured['output']);
    }

    /** @return array */
    private function forgedPost()
    {
        return [
            'id' => '1010',
            'event' => 'ALIAS_UNREGISTER',
            'msg_value' => ['value' => 'FORGED_BY_ATTACKER'],
            'md5sum' => 'x',
        ];
    }

    /**
     * Raw application/x-www-form-urlencoded body Tpay would send
     *
     * @return string
     */
    private function formBody(array $override)
    {
        return http_build_query(array_merge([
            'id' => '1010',
            'event' => 'ALIAS_REGISTER',
            'msg_value' => ['value' => 'user_alias_1', 'type' => 'UID', 'expirationDate' => '2030-12-10 09:27:59'],
            'md5sum' => '0123456789abcdef0123456789abcdef',
        ], $override));
    }
}
