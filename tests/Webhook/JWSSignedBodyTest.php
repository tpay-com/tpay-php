<?php

namespace Tpay\OriginApi\Tests\Webhook;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tpay\OriginApi\Tests\Fixtures\InMemoryReplayGuard;
use Tpay\OriginApi\Tests\Fixtures\JwsTestKit;
use Tpay\OriginApi\Tests\Fixtures\TestJwsSignatureVerifier;
use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Utilities\Util;
use Tpay\OriginApi\Webhook\NotificationReplayGuardInterface;

/**
 * Tests of JWSVerifiedPaymentNotification: signed body parsing, certificate dates, processed notifications store
 * (JwsTestKit).
 */
class JWSSignedBodyTest extends TestCase
{
    const SECRET = 'sekret_sklepu_A_123456';

    /** @var array */
    private $postBackup;

    /** @var array */
    private $serverBackup;

    /** @var bool */
    private $loggingBackup;

    /** @before */
    public function backupGlobals()
    {
        $this->postBackup = $_POST;
        $this->serverBackup = $_SERVER;
        $this->loggingBackup = Util::$loggingEnabled;
        Util::$loggingEnabled = false;
        unset($_SERVER['CONTENT_TYPE'], $_SERVER['HTTP_CONTENT_TYPE']);
    }

    /** @after */
    public function restoreGlobals()
    {
        $_POST = $this->postBackup;
        $_SERVER = $this->serverBackup;
        Util::$loggingEnabled = $this->loggingBackup;
    }

    public function testBasicNotificationFieldsComeFromTheSignedBodyNotFromPost()
    {
        $body = http_build_query($this->basicFields());
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign($body);
        $_POST = $this->basicFields();
        $_POST['tr_paid'] = '9999.00';

        $notification = $this->webhook($body)->getNotification();

        $this->assertSame(250.0, $notification['tr_paid']);
        $this->assertSame('TR-ABCD-1234', $notification['tr_id']);
    }

    public function testBasicNotificationAsSignedJsonIsAccepted()
    {
        $body = json_encode($this->basicFields());
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign($body);
        $_POST = [];

        $notification = $this->webhook($body)->getNotification();

        $this->assertSame('TR-ABCD-1234', $notification['tr_id']);
        $this->assertSame(250.0, $notification['tr_amount']);
    }

    public function testMultipartIsRejected()
    {
        $body = http_build_query($this->basicFields());
        $_SERVER['CONTENT_TYPE'] = 'multipart/form-data; boundary=----x';
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign($body);

        $this->expectTException('Unsupported notification content type');
        $this->webhook($body)->getNotification();
    }

    public function testEmptySignedBodyIsRejectedWithoutNetworkAccess()
    {
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign('');
        $_POST = $this->basicFields();
        $webhook = $this->webhook('');

        try {
            $webhook->getNotification();
            $this->fail('Exception expected');
        } catch (TException $e) {
            $this->assertNotFalse(strpos($e->getMessage(), 'Empty notification body'));
        }
        $this->assertSame([], $webhook->fetchedUrls);
    }

    public function testCardNotificationFieldsComeFromTheSignedBody()
    {
        $fields = $this->cardFields();
        $body = http_build_query($fields);
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign($body);
        $_POST = array_merge($fields, ['amount' => '5000.00', 'order_id' => 'OTHER']);

        $notification = $this->webhook($body)->getCardNotification();

        $this->assertSame('MDAwMDAwMDQy', $notification['order_id']);
        $this->assertSame(250.0, $notification['amount']);
    }

    public function testCardNotificationWithShiftedFieldsIsRejected()
    {
        // valid sign, the last character of sale_auth moved to order_id - signed body
        $fields = $this->cardFields();
        $fields['order_id'] = substr($fields['sale_auth'], -1).$fields['order_id'];
        $fields['sale_auth'] = substr($fields['sale_auth'], 0, -1);
        $body = http_build_query($fields);
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign($body);

        $this->expectTException('Invalid card field: sale_auth');
        $this->webhook($body)->getCardNotification();
    }

    /** without a valid JWS the md5sum is not compared */
    public function testJwsIsVerifiedBeforeMd5sum()
    {
        $fields = $this->basicFields();
        $fields['md5sum'] = str_repeat('0', 32);
        $body = http_build_query($fields);
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign('other body');

        $this->expectTException('Invalid JWS signature');
        $this->webhook($body)->getNotification();
    }

    public function testJwsIsVerifiedBeforeCardSign()
    {
        $fields = $this->cardFields();
        $fields['sign'] = str_repeat('0', 40);
        $body = http_build_query($fields);
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign('other body');

        $this->expectTException('Invalid JWS signature');
        $this->webhook($body)->getCardNotification();
    }

    public function testWrongMd5sumWithValidJwsIsRejected()
    {
        $fields = $this->basicFields();
        $fields['md5sum'] = strtoupper($fields['md5sum']);
        $body = http_build_query($fields);
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign($body);

        $this->expectTException('MD5 checksum is invalid');
        $this->webhook($body)->getNotification();
    }

    /** no ===/!== comparison of a computed md5()/hash() with a received value in src/ */
    public function testChecksumsAreNotComparedWithIdentityOperators()
    {
        $offenders = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(dirname(__DIR__)).'/src'));
        foreach ($files as $file) {
            if ('php' !== pathinfo($file, PATHINFO_EXTENSION) || false !== strpos((string) $file, 'phpseclib')) {
                continue;
            }
            $code = preg_replace('/\s+/', ' ', file_get_contents((string) $file));
            if (preg_match('/[!=]==\s*(md5|sha1|hash)\(|\b(md5|sha1|hash)\([^;{]*\)\s*[!=]==/', $code)) {
                $offenders[] = basename((string) $file);
            }
        }

        $this->assertSame([], $offenders);
    }

    /**
     * @dataProvider datesOutsideCertificateValidity
     *
     * @param string $date
     */
    public function testCertificateOutsideItsValidityIsRejected($date)
    {
        $body = http_build_query($this->basicFields());
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign($body);
        $webhook = $this->webhook($body);
        $webhook->validationDate = $date;

        $this->expectTException('Signing certificate is expired or not yet valid');
        $webhook->getNotification();
    }

    public function datesOutsideCertificateValidity()
    {
        return [['+60 days'], ['-2 days']];
    }

    public function testReplayGuardRejectsAProcessedNotificationButAllowsARetryOfAFailedOne()
    {
        $body = http_build_query($this->basicFields());
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = JwsTestKit::sign($body);
        $guard = new InMemoryReplayGuard();

        // first delivery: verified, processing failed - not marked, Tpay retry must still be accepted
        $first = $this->webhook($body);
        $first->setReplayGuard($guard);
        $first->getNotification();
        $this->assertSame(hash('sha256', $body), $first->getNotificationFingerprint());
        $this->assertSame([], $guard->processed);

        $retry = $this->webhook($body);
        $retry->setReplayGuard($guard);
        $retry->getNotification();
        $retry->markNotificationProcessed();

        $replay = $this->webhook($body);
        $replay->setReplayGuard($guard);
        try {
            $replay->getNotification();
            $this->fail('Replay must be rejected');
        } catch (TException $e) {
            $this->assertSame(NotificationReplayGuardInterface::REPLAY_ERROR_CODE, $e->getCode());
            $this->assertNotFalse(strpos($e->getMessage(), 'Notification already processed'));
        }
    }

    public function testMarkProcessedBeforeVerificationIsAnError()
    {
        $this->expectTException('Notification has not been verified');
        $this->webhook('x')->markNotificationProcessed();
    }

    /**
     * @param string $body
     *
     * @return TestJwsSignatureVerifier
     */
    private function webhook($body)
    {
        return new TestJwsSignatureVerifier($body, true, null, self::SECRET);
    }

    /** @param string $message */
    private function expectTException($message)
    {
        $this->expectException(TException::class);
        $this->expectExceptionMessage($message);
    }

    /** @return array */
    private function basicFields()
    {
        $fields = [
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
        $fields['md5sum'] = md5($fields['id'].$fields['tr_id'].$fields['tr_amount'].$fields['tr_crc'].self::SECRET);

        return $fields;
    }

    /** @return array */
    private function cardFields()
    {
        $fields = [
            'type' => 'sale',
            'order_id' => 'MDAwMDAwMDQy',
            'status' => 'correct',
            'sale_auth' => 't59c2810d59285e3e0ee9d1f1eda1c2f4c554e24',
            'date' => '2026-12-07 12:00:00',
            'card' => '****1111',
            'amount' => '250.00',
            'currency' => '985',
        ];
        $fields['sign'] = sha1('sale'.$fields['sale_auth'].$fields['order_id'].$fields['card'].$fields['currency']
            .$fields['amount'].$fields['date'].$fields['status'].self::SECRET);

        return $fields;
    }
}
