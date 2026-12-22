<?php

namespace Tpay\OriginApi\Tests\Utilities;

use PHPUnit\Framework\TestCase;
use Tpay\OriginApi\Dictionaries\NotificationsIP;
use Tpay\OriginApi\Utilities\ServerValidator;

/**
 * Tests of ServerValidator X-Forwarded-For handling.
 */
class ServerValidatorTest extends TestCase
{
    /** @var array */
    private $serverBackup;

    /** @before */
    public function backup()
    {
        $this->serverBackup = $_SERVER;
    }

    /** @after */
    public function restore()
    {
        $_SERVER = $this->serverBackup;
    }

    /**
     * @dataProvider cases
     *
     * @param null|string $remote
     * @param null|string $forwarded
     * @param bool        $expected
     */
    public function testForwardedForIsTrustedOnlyFromTrustedProxy($remote, $forwarded, array $trustedProxies, $expected)
    {
        unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_X_FORWARDED_FOR']);
        if (null !== $remote) {
            $_SERVER['REMOTE_ADDR'] = $remote;
        }
        if (null !== $forwarded) {
            $_SERVER['HTTP_X_FORWARDED_FOR'] = $forwarded;
        }

        $validator = new ServerValidator(true, true, NotificationsIP::SECURE_IPS, $trustedProxies);

        $this->assertSame($expected, $validator->isValid());
    }

    public function cases()
    {
        $tpay = '195.149.229.109';

        return [
            'direct tpay' => [$tpay, null, [], true],
            'spoofed xff, no trusted proxies' => ['203.0.113.55', $tpay, [], false],
            'spoofed xff from untrusted client' => ['203.0.113.55', $tpay, ['10.0.0.0/8'], false],
            'no remote addr, only xff' => [null, $tpay, ['10.0.0.0/8'], false],
            'trusted proxy' => ['10.1.2.3', $tpay, ['10.0.0.0/8'], true],
            'trusted proxy, client prepended fake tpay ip' => ['10.1.2.3', $tpay.', 203.0.113.55', ['10.0.0.0/8'], false],
            'two trusted proxies' => ['10.1.2.3', $tpay.', 10.9.9.9', ['10.0.0.0/8'], true],
            'trusted ipv6 proxy' => ['2001:db8::1', $tpay, ['2001:db8::/32'], true],
            'garbage xff' => ['10.1.2.3', 'not-an-ip', ['10.0.0.0/8'], false],
        ];
    }

    public function testIpMatches()
    {
        $this->assertTrue(ServerValidator::ipMatches('192.168.1.10', '192.168.1.0/24'));
        $this->assertFalse(ServerValidator::ipMatches('192.168.2.10', '192.168.1.0/24'));
        $this->assertTrue(ServerValidator::ipMatches('192.168.1.10', '192.168.1.10'));
        $this->assertTrue(ServerValidator::ipMatches('172.16.5.4', '172.16.0.0/12'));
        $this->assertFalse(ServerValidator::ipMatches('172.32.0.1', '172.16.0.0/12'));
        $this->assertFalse(ServerValidator::ipMatches('192.168.1.10', '2001:db8::/32'));
        $this->assertFalse(ServerValidator::ipMatches('192.168.1.10', '192.168.1.0/99'));
        $this->assertTrue(ServerValidator::ipMatches('2001:db8:1::5', '2001:db8::/32'));
    }
}
