<?php

namespace Tpay\OriginApi\Tests\Webhook;

use PHPUnit\Framework\TestCase;
use Tpay\OriginApi\Tests\Fixtures\InMemoryReplayGuard;
use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Utilities\Util;
use Tpay\OriginApi\Webhook\NotificationReplayGuardInterface;

/**
 * Transfer and generic JWS notifications are bound to the configured merchant id and a non-empty secret;
 * verifyJwsSignature() rejects replayed notifications (JWS check stubbed by TestableJWSVerifiedPaymentNotification).
 */
class MerchantBindingTest extends TestCase
{
    const SHARED_SECRET = 'wspolny_sekret_grupy_kont';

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

    public function testNotificationOfAnotherMerchantWithSharedSecretIsRejected()
    {
        // a genuine Tpay notification of merchant 2020 with a valid md5sum (same secret)
        $_POST = $this->basicPost('2020', self::SHARED_SECRET);
        $webhook = new TestableJWSVerifiedPaymentNotification(self::SHARED_SECRET, true, 'sha1', 1010);

        $this->expectTException('Notification is not addressed to this merchant');

        $webhook->getNotification();
    }

    public function testNotificationOfConfiguredMerchantIsAccepted()
    {
        $_POST = $this->basicPost('1010', self::SHARED_SECRET);
        $webhook = new TestableJWSVerifiedPaymentNotification(self::SHARED_SECRET, true, 'sha1', '1010');

        $this->assertSame('TR-ABCD-1234', $webhook->getNotification()['tr_id']);
    }

    public function testMerchantIdIsRequiredForTransferNotifications()
    {
        $_POST = $this->basicPost('1010', self::SHARED_SECRET);
        $webhook = new TestableJWSVerifiedPaymentNotification(self::SHARED_SECRET, true, 'sha1', null);

        try {
            $webhook->getNotification();
            $this->fail('TException expected');
        } catch (TException $e) {
            $this->assertNotFalse(strpos($e->getMessage(), 'Merchant id is not configured'));
        }
        $this->assertSame(0, $webhook->jwsChecks);

        $webhook->setMerchantId(1010);
        $this->assertSame('TR-ABCD-1234', $webhook->getNotification()['tr_id']);
    }

    /**
     * @dataProvider emptySecrets
     *
     * @param mixed $secret
     */
    public function testEmptySecretIsRejectedForTransferNotifications($secret)
    {
        $_POST = $this->basicPost('1010', '');
        $webhook = new TestableJWSVerifiedPaymentNotification($secret, true, 'sha1', 1010);

        $this->expectTException('Merchant secret (security code) is not configured');

        $webhook->getNotification();
    }

    public function emptySecrets()
    {
        return [[''], [null]];
    }

    /**
     * @dataProvider invalidMerchantIds
     *
     * @param mixed $merchantId
     */
    public function testInvalidMerchantIdIsRejected($merchantId)
    {
        $this->expectTException('Invalid merchant id');

        new TestableJWSVerifiedPaymentNotification(self::SHARED_SECRET, true, 'sha1', $merchantId);
    }

    public function invalidMerchantIds()
    {
        return [[0], ['0'], ['01010'], ['1010 '], ['abc'], [1010.0], [[1010]]];
    }

    public function testVerifyJwsSignatureChecksMerchantAndReplay()
    {
        $_POST = ['id' => '1010', 'event' => 'ALIAS_REGISTER'];
        $guard = new InMemoryReplayGuard();
        $webhook = new TestableJWSVerifiedPaymentNotification(self::SHARED_SECRET, true, 'sha1', 1010);
        $webhook->setReplayGuard($guard);

        $this->assertSame('ALIAS_REGISTER', $webhook->verifyJwsSignature()['event']);
        $webhook->markNotificationProcessed();

        try {
            (new TestableJWSVerifiedPaymentNotification(self::SHARED_SECRET, true, 'sha1', 1010))
                ->setReplayGuard($guard)
                ->verifyJwsSignature();
            $this->fail('Replay expected to be rejected');
        } catch (TException $e) {
            $this->assertSame(NotificationReplayGuardInterface::REPLAY_ERROR_CODE, $e->getCode());
        }

        $_POST['id'] = '2020';
        $this->expectTException('Notification is not addressed to this merchant');
        (new TestableJWSVerifiedPaymentNotification(self::SHARED_SECRET, true, 'sha1', 1010))->verifyJwsSignature();
    }

    public function testVerifyJwsSignatureRequiresMerchantId()
    {
        $_POST = ['id' => '1010'];
        $webhook = new TestableJWSVerifiedPaymentNotification(self::SHARED_SECRET, true, 'sha1', null);

        $this->expectTException('Merchant id is not configured');

        $webhook->verifyJwsSignature();
    }

    /**
     * @param string $id
     * @param string $secret
     *
     * @return array
     */
    private function basicPost($id, $secret)
    {
        $post = [
            'id' => $id,
            'tr_id' => 'TR-ABCD-1234',
            'tr_date' => '2026-12-07 12:00:00',
            'tr_crc' => 'order-42',
            'tr_amount' => '250.00',
            'tr_paid' => '250.00',
            'tr_desc' => 'Order 42',
            'tr_status' => 'TRUE',
            'tr_error' => 'none',
            'tr_email' => 'customer@example.com',
        ];
        $post['md5sum'] = md5($post['id'].$post['tr_id'].$post['tr_amount'].$post['tr_crc'].$secret);

        return $post;
    }

    /** @param string $message */
    private function expectTException($message)
    {
        $this->expectException(TException::class);
        $this->expectExceptionMessage($message);
    }
}
