<?php

namespace Tpay\OriginApi\Tests\Webhook;

use PHPUnit\Framework\TestCase;
use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Utilities\Util;
use Tpay\OriginApi\Webhook\JWSVerifiedPaymentNotification;

/**
 * Tests of the per-merchant checks (card "sign" / basic "md5sum") of JWS-signed notifications
 * (JWS check stubbed by TestableJWSVerifiedPaymentNotification).
 */
class JWSVerifiedPaymentNotificationTest extends TestCase
{
    const SHOP_A_SECRET = 'sekret_sklepu_A_123456';
    const SHOP_B_SECRET = 'sekret_merchanta_B_999999';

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

    public function testValidCardNotificationIsAccepted()
    {
        $_POST = $this->cardPost(self::SHOP_A_SECRET);
        $webhook = new TestableJWSVerifiedPaymentNotification(self::SHOP_A_SECRET);

        $notification = $webhook->getCardNotification();

        $this->assertSame('correct', $notification['status']);
        $this->assertSame('MDAwMDAwMDQy', $notification['order_id']);
        $this->assertSame(1, $webhook->jwsChecks);
    }

    public function testValidCardNotificationWithAllOptionalFieldsAndSha256IsAccepted()
    {
        $_POST = $this->cardPost(self::SHOP_A_SECRET, 'sha256', [
            'test_mode' => '1',
            'cli_auth' => 't5ca63654a3c44a8fac1dea7f1227b9f5d8dc4af',
            'reason' => 'some reason',
        ]);
        $webhook = new TestableJWSVerifiedPaymentNotification(self::SHOP_A_SECRET, true, 'sha256');

        $notification = $webhook->getCardNotification();

        $this->assertSame('correct', $notification['status']);
        $this->assertSame(1, $webhook->jwsChecks);
    }

    public function testCardNotificationSignedWithAnotherShopSecretIsRejected()
    {
        $_POST = $this->cardPost(self::SHOP_B_SECRET);
        $webhook = new TestableJWSVerifiedPaymentNotification(self::SHOP_A_SECRET);

        $this->expectTException('Card sign checksum is invalid');

        $webhook->getCardNotification();
    }

    public function testCardNotificationSignedWithDifferentHashAlgIsRejected()
    {
        $_POST = $this->cardPost(self::SHOP_A_SECRET, 'sha1');
        $webhook = new TestableJWSVerifiedPaymentNotification(self::SHOP_A_SECRET, true, 'sha256');

        $this->expectTException('Card sign checksum is invalid');

        $webhook->getCardNotification();
    }

    public function testCardNotificationWithTamperedAmountIsRejected()
    {
        $_POST = $this->cardPost(self::SHOP_A_SECRET);
        $_POST['amount'] = '5000.00';
        $webhook = new TestableJWSVerifiedPaymentNotification(self::SHOP_A_SECRET);

        $this->expectTException('Card sign checksum is invalid');

        $webhook->getCardNotification();
    }

    public function testCardNotificationWithoutSignIsRejected()
    {
        $_POST = $this->cardPost(self::SHOP_A_SECRET);
        unset($_POST['sign']);
        $webhook = new TestableJWSVerifiedPaymentNotification(self::SHOP_A_SECRET);

        $this->expectTException('sign');

        $webhook->getCardNotification();
    }

    public function testCardNotificationIsRejectedWhenMerchantSecretIsEmpty()
    {
        // a sign computed with an empty secret is not accepted
        $_POST = $this->cardPost('');
        $webhook = new TestableJWSVerifiedPaymentNotification('');

        $this->expectTException('Card verification code (merchant secret) is not configured');

        $webhook->getCardNotification();
    }

    public function testCardNotificationIsRejectedWhenMerchantSecretIsNull()
    {
        $_POST = $this->cardPost('');
        $webhook = new TestableJWSVerifiedPaymentNotification(null);

        $this->expectTException('Card verification code (merchant secret) is not configured');

        $webhook->getCardNotification();
    }

    public function testCardNotificationWithValidSignButInvalidJwsIsRejected()
    {
        $_POST = $this->cardPost(self::SHOP_A_SECRET);
        $webhook = new TestableJWSVerifiedPaymentNotification(self::SHOP_A_SECRET);
        $webhook->jwsValid = false;

        $this->expectTException('Invalid JWS signature');

        $webhook->getCardNotification();
    }

    public function testCardNotificationWithArrayFieldIsRejected()
    {
        $_POST = $this->cardPost(self::SHOP_A_SECRET);
        $_POST['reason'] = ['x'];
        $webhook = new TestableJWSVerifiedPaymentNotification(self::SHOP_A_SECRET);

        $this->expectException('Tpay\OriginApi\Utilities\TException');

        $webhook->getCardNotification();
    }

    public function testCardFieldInPostDoesNotSwitchGetNotificationToCardPath()
    {
        // JWS-valid card notification of shop B sent to shop A's transfer endpoint
        $_POST = $this->cardPost(self::SHOP_B_SECRET);
        $webhook = new TestableJWSVerifiedPaymentNotification(self::SHOP_A_SECRET);

        try {
            $webhook->getNotification();
            $this->fail('Card notification must not be accepted by getNotification()');
        } catch (TException $e) {
            $this->assertTrue(false !== strpos($e->getMessage(), 'Not recognised or invalid notification type'));
        }
        // the JWS signature is verified first, the notification is then rejected by its type
        $this->assertSame(1, $webhook->jwsChecks);
    }

    public function testCardFieldInPostDoesNotDisableMd5Check()
    {
        $_POST = $this->basicPost(self::SHOP_B_SECRET);
        $_POST['card'] = '****1111';
        $webhook = new TestableJWSVerifiedPaymentNotification(self::SHOP_A_SECRET);

        $this->expectTException('MD5 checksum is invalid');

        $webhook->getNotification();
    }

    public function testCardFieldInPostWithCardFieldsDoesNotDisableMd5Check()
    {
        $_POST = array_merge($this->cardPost(self::SHOP_B_SECRET), $this->basicPost(self::SHOP_B_SECRET));
        $webhook = new TestableJWSVerifiedPaymentNotification(self::SHOP_A_SECRET);

        $this->expectTException('MD5 checksum is invalid');

        $webhook->getNotification();
    }

    public function testValidBasicNotificationIsAccepted()
    {
        $_POST = $this->basicPost(self::SHOP_A_SECRET);
        $webhook = new TestableJWSVerifiedPaymentNotification(self::SHOP_A_SECRET);

        $notification = $webhook->getNotification();

        $this->assertSame('TR-ABCD-1234', $notification['tr_id']);
        $this->assertSame(1, $webhook->jwsChecks);
    }

    public function testValidBasicNotificationWithCardFieldStillUsesMd5Path()
    {
        $_POST = $this->basicPost(self::SHOP_A_SECRET);
        $_POST['card'] = '****1111';
        $webhook = new TestableJWSVerifiedPaymentNotification(self::SHOP_A_SECRET);

        $notification = $webhook->getNotification();

        $this->assertSame('TR-ABCD-1234', $notification['tr_id']);
        $this->assertArrayHasKey('md5sum', $notification);
        $this->assertSame(1, $webhook->jwsChecks);
    }

    public function testBasicNotificationSignedWithAnotherShopSecretIsRejected()
    {
        $_POST = $this->basicPost(self::SHOP_B_SECRET);
        $webhook = new TestableJWSVerifiedPaymentNotification(self::SHOP_A_SECRET);

        $this->expectTException('MD5 checksum is invalid');

        $webhook->getNotification();
    }

    public function testInvalidCardHashAlgIsRejected()
    {
        $this->expectTException('Invalid hash algorithm');

        new JWSVerifiedPaymentNotification(self::SHOP_A_SECRET, true, 'crc32');
    }

    public function testProductionCardNotificationWithHexAuthAndOptionalOrderIdIsAccepted()
    {
        $_POST = $this->cardPost(self::SHOP_A_SECRET, 'sha1', ['sale_auth' => str_repeat('a', 40), 'order_id' => null]);
        $notification = (new TestableJWSVerifiedPaymentNotification(self::SHOP_A_SECRET))->getCardNotification();
        $this->assertSame(str_repeat('a', 40), $notification['sale_auth']);
        $this->assertArrayNotHasKey('order_id', $notification);
    }

    public function testRefundSignIncludesSaleRef()
    {
        $_POST = $this->cardPost(self::SHOP_A_SECRET, 'sha1', ['type' => 'refund', 'sale_ref' => str_repeat('b', 40)]);
        $notification = (new TestableJWSVerifiedPaymentNotification(self::SHOP_A_SECRET))->getCardNotification();
        $this->assertSame(str_repeat('b', 40), $notification['sale_ref']);
    }

    public function testDeregisterNotificationHasItsOwnRequiredFields()
    {
        $token = str_repeat('a', 40);
        $date = '2026-12-17 10:00:00';
        $_POST = ['type' => 'deregister', 'cli_auth' => $token, 'date' => $date,
            'sign' => sha1('deregister'.$token.$date.self::SHOP_A_SECRET)];
        $notification = (new TestableJWSVerifiedPaymentNotification(self::SHOP_A_SECRET))->getCardNotification();
        $this->assertSame($token, $notification['cli_auth']);
    }

    /** @param string $message */
    private function expectTException($message)
    {
        $this->expectException('Tpay\OriginApi\Utilities\TException');
        $this->expectExceptionMessage($message);
    }

    /**
     * @param string $secret
     * @param string $hashAlg
     *
     * @return array
     */
    private function cardPost($secret, $hashAlg = 'sha1', array $extra = [])
    {
        $post = array_merge([
            'type' => 'sale',
            'order_id' => 'MDAwMDAwMDQy',
            'status' => 'correct',
            'sale_auth' => 't59c2810d59285e3e0ee9d1f1eda1c2f4c554e24',
            'date' => '2026-12-07 12:00:00',
            'card' => '****1111',
            'amount' => '250.00',
            'currency' => '985',
        ], $extra);

        $data = '';
        foreach (['type', 'test_mode', 'sale_auth', 'sale_ref', 'order_id', 'cli_auth', 'card', 'currency', 'amount', 'date', 'status', 'reason'] as $field) {
            $data .= isset($post[$field]) ? $post[$field] : '';
        }
        $post['sign'] = hash($hashAlg, $data.$secret);

        return $post;
    }

    /**
     * @param string $secret
     *
     * @return array
     */
    private function basicPost($secret)
    {
        $post = [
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
        ];
        $post['md5sum'] = md5($post['id'].$post['tr_id'].$post['tr_amount'].$post['tr_crc'].$secret);

        return $post;
    }
}
