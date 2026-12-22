<?php

namespace Tpay\OriginApi\Tests\Webhook;

use PHPUnit\Framework\TestCase;
use Tpay\OriginApi\Tests\Fixtures\X5uJWSVerifiedPaymentNotification;
use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Utilities\Util;

/**
 * Tests of the JWS header / x5u validation and TException messages.
 */
class JWSHeaderAndErrorHardeningTest extends TestCase
{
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
        unset($_SERVER['HTTP_X_JWS_SIGNATURE']);
    }

    /** @after */
    public function restoreGlobals()
    {
        $_POST = $this->postBackup;
        $_SERVER = $this->serverBackup;
        Util::$loggingEnabled = $this->loggingBackup;
    }

    /**
     * @dataProvider foreignX5u
     *
     * @param string $x5u
     * @param bool   $productionMode
     */
    public function testForeignX5uIsRejectedBeforeAnyNetworkAccess($x5u, $productionMode)
    {
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = $this->jws($x5u);
        $_POST = $this->basicPost();
        $webhook = new X5uJWSVerifiedPaymentNotification('secret', $productionMode);

        try {
            $webhook->getNotification();
            $this->fail('Exception expected');
        } catch (TException $e) {
            $this->assertSame('0 : Wrong x5u url', $e->getMessage());
        }
        $this->assertSame([], $webhook->fetchedUrls);
    }

    public function foreignX5u()
    {
        return [
            ['https://secure.tpay.com.attacker.invalid/x509/notifications-jws.pem', true],
            ['https://secure.tpay.com@attacker.invalid/x509/cert.pem', true],
            ['https://secure.tpay.com:8443/x509/notifications-jws.pem', true],
            ['https://secure.tpay.com/x509/../admin', true],
            ['https://secure.tpay.com/other/notifications-jws.pem', true],
            ['https://secure.tpay.com/x509/a.pem?x=1', true],
            ['https://secure.tpay.com/x509/a.pem#x', true],
            ['http://secure.tpay.com/x509/notifications-jws.pem', true],
            ['https://secure.tpay.com/x509\\@attacker.invalid/a.pem', true],
            ['https://secure.sandbox.tpay.com/x509/notifications-jws.pem', true],
            ['https://secure.sandbox.tpay.com.attacker.invalid/x509/a.pem', false],
            ['https://secure.tpay.com/x509/notifications-jws.pem', false],
        ];
    }

    /**
     * @dataProvider malformedJwsHeaders
     *
     * @param string $jws
     * @param string $message
     */
    public function testMalformedJwsHeaderIsRejectedBeforeAnyNetworkAccess($jws, $message)
    {
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = $jws;
        $_POST = $this->basicPost();
        $webhook = new X5uJWSVerifiedPaymentNotification('secret');

        try {
            $webhook->getNotification();
            $this->fail('Exception expected');
        } catch (TException $e) {
            $this->assertSame('0 : '.$message, $e->getMessage());
        }
        $this->assertSame([], $webhook->fetchedUrls);
    }

    public function malformedJwsHeaders()
    {
        $x5u = 'https://secure.tpay.com/x509/notifications-jws.pem';
        $header = function (array $data) {
            return rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '=');
        };

        return [
            [$header(['alg' => 'none', 'x5u' => $x5u]).'..c2lnbmF0dXJl', 'Invalid JWS header'],
            [$header(['alg' => 'HS256', 'x5u' => $x5u]).'..c2lnbmF0dXJl', 'Invalid JWS header'],
            [$header(['alg' => 'RS256', 'x5u' => $x5u]).'.cGF5bG9hZA.c2lnbmF0dXJl', 'Invalid JWS header'],
            [$header(['alg' => 'RS256', 'x5u' => $x5u]).'..c2lnbmF0dXJl.extra', 'Invalid JWS header'],
            ['eyJhbGciOiJSUzI1NiJ9*..c2lnbmF0dXJl', 'Invalid JWS header'],
            [$header(['alg' => 'RS256', 'x5u' => 'https://secure.tpay.com/x509/']).'..c2lnbmF0dXJl', 'Wrong x5u url'],
            [$header(['alg' => 'RS256', 'x5u' => 'https://secure.tpay.com/x509/a/./b.pem']).'..c2lnbmF0dXJl', 'Wrong x5u url'],
            [$header(['alg' => 'RS256', 'x5u' => 'https://secure.tpay.com/x509/cert.txt']).'..c2lnbmF0dXJl', 'Wrong x5u url'],
        ];
    }

    public function testCardPathAlsoRejectsForeignX5uFirst()
    {
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = $this->jws('https://secure.tpay.com.attacker.invalid/x509/a.pem');
        $_POST = ['card' => '****1111'];
        $webhook = new X5uJWSVerifiedPaymentNotification('secret');

        try {
            $webhook->getCardNotification();
            $this->fail('Exception expected');
        } catch (TException $e) {
            $this->assertSame('0 : Wrong x5u url', $e->getMessage());
        }
        $this->assertSame([], $webhook->fetchedUrls);
    }

    public function testTpayX5uIsFetchedWithShortTimeoutAndTlsVerification()
    {
        $x5u = 'https://secure.tpay.com/x509/notifications-jws.pem';
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = $this->jws($x5u);
        $_POST = $this->basicPost();
        $webhook = new X5uJWSVerifiedPaymentNotification('secret');

        try {
            $webhook->getNotification();
            $this->fail('Exception expected');
        } catch (TException $e) {
            $this->assertSame('0 : Network access blocked in test', $e->getMessage());
        }
        $this->assertSame([$x5u], $webhook->fetchedUrls);

        $options = $webhook->exposeFetchContextOptions();
        $this->assertLessThanOrEqual(5, $options['http']['timeout']);
        $this->assertSame(0, $options['http']['follow_location']);
        $this->assertTrue($options['ssl']['verify_peer']);
        $this->assertTrue($options['ssl']['verify_peer_name']);
    }

    public function testInvalidPostIsNotReflectedAndJwsHeaderIsCheckedFirst()
    {
        $_POST = ['x' => '<b>QA_TEST</b><script>alert(1)</script>'];
        $webhook = new X5uJWSVerifiedPaymentNotification('secret');

        foreach (['getNotification', 'getCardNotification'] as $method) {
            try {
                $webhook->{$method}();
                $this->fail('Exception expected');
            } catch (TException $e) {
                $this->assertSame('0 : Missing JSW header', $e->getMessage(), $method);
            }
        }
    }

    public function testInvalidPostWithValidHeaderIsNotReflected()
    {
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = $this->jws('https://secure.tpay.com/x509/notifications-jws.pem');
        $_POST = ['x' => '<b>QA_TEST</b>'];
        $webhook = new X5uJWSVerifiedPaymentNotification('secret');

        try {
            $webhook->getNotification();
            $this->fail('Exception expected');
        } catch (TException $e) {
            // the JWS signature is verified before any field is parsed
            $this->assertSame('0 : Network access blocked in test', $e->getMessage());
            $this->assertFalse(strpos($e->getMessage(), 'QA_TEST'));
            $this->assertFalse(strpos($e->getMessage(), '<'));
        }
        $this->assertSame(['https://secure.tpay.com/x509/notifications-jws.pem'], $webhook->fetchedUrls);
    }

    public function testExceptionMessageDoesNotDiscloseServerPaths()
    {
        $exception = new TException('Some error', 12);

        $this->assertSame('12 : Some error', $exception->getMessage());
        $this->assertFalse(strpos($exception->getMessage(), __FILE__));
        $this->assertFalse(strpos($exception->getMessage(), ' in file '));
        $this->assertSame(__FILE__, $exception->getFile());
        $this->assertSame(12, $exception->getCode());
    }

    /**
     * @param string $x5u
     *
     * @return string
     */
    private function jws($x5u)
    {
        $header = rtrim(strtr(base64_encode(json_encode(['alg' => 'RS256', 'x5u' => $x5u])), '+/', '-_'), '=');

        return $header.'..c2lnbmF0dXJl';
    }

    /** @return array */
    private function basicPost()
    {
        return [
            'id' => '1010',
            'tr_id' => 'TR-ABC-1',
            'tr_date' => '2026-12-15 10:00:00',
            'tr_crc' => 'crc',
            'tr_amount' => '10.00',
            'tr_paid' => '10.00',
            'tr_desc' => 'Order',
            'tr_status' => 'TRUE',
            'tr_error' => 'none',
            'tr_email' => 'jan@example.com',
            'md5sum' => md5('1010TR-ABC-110.00crcsecret'),
        ];
    }
}
