<?php

namespace Tpay\OriginApi\Tests\Fixtures;

use RuntimeException;

/**
 * Generates (once per process, in memory) a test "Tpay" CA with a signing certificate and an unrelated CA
 * + certificate, and creates JWS signatures (RS256, detached payload) the same way Tpay does.
 */
class JwsTestKit
{
    const ROOT = 'root';
    const SIGNER = 'signer';
    const ATTACKER_ROOT = 'attacker_root';
    const ATTACKER_SIGNER = 'attacker_signer';

    /** @var null|array<string, array{cert: string, key: object|resource}> */
    private static $pki;

    /**
     * @param string $name one of the class constants
     *
     * @return string PEM certificate
     */
    public static function certificate($name)
    {
        $pki = self::pki();

        return $pki[$name]['cert'];
    }

    /**
     * X-JWS-Signature header value for $body
     *
     * @param string $body   raw request body
     * @param string $x5u    certificate URL put into the JWS header
     * @param string $signer self::SIGNER or self::ATTACKER_SIGNER
     *
     * @return string
     */
    public static function sign($body, $x5u = 'https://secure.tpay.com/x509/notifications-jws.pem', $signer = self::SIGNER)
    {
        $pki = self::pki();
        $header = self::base64Url(json_encode(['alg' => 'RS256', 'x5u' => $x5u]));
        $signature = '';
        if (!openssl_sign($header.'.'.self::base64Url($body), $signature, $pki[$signer]['key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('openssl_sign failed');
        }

        return $header.'..'.self::base64Url($signature);
    }

    /**
     * @param string $data
     *
     * @return string
     */
    private static function base64Url($data)
    {
        return str_replace('=', '', strtr(base64_encode($data), '+/', '-_'));
    }

    /** @return array<string, array{cert: string, key: object|resource}> */
    private static function pki()
    {
        if (null === self::$pki) {
            $root = self::issue('Test Tpay JWS Root CA', null);
            $attackerRoot = self::issue('Test Tpay JWS Root CA', null);
            self::$pki = [
                self::ROOT => $root,
                self::SIGNER => self::issue('Test Tpay JWS signer', $root),
                self::ATTACKER_ROOT => $attackerRoot,
                self::ATTACKER_SIGNER => self::issue('Test Tpay JWS signer', $attackerRoot),
            ];
        }

        return self::$pki;
    }

    /**
     * @param string                                         $commonName
     * @param null|array{cert: string, key: object|resource} $issuer     null - self-signed CA
     *
     * @return array{cert: string, key: object|resource}
     */
    private static function issue($commonName, $issuer)
    {
        $config = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'digest_alg' => 'sha256'];
        $key = openssl_pkey_new($config);
        if (false === $key) {
            throw new RuntimeException('openssl_pkey_new failed');
        }
        $csr = openssl_csr_new(['commonName' => $commonName, 'organizationName' => 'Test'], $key, $config);
        if (false === $csr) {
            throw new RuntimeException('openssl_csr_new failed');
        }
        $cert = null === $issuer
            ? openssl_csr_sign($csr, null, $key, 30, $config, mt_rand(1, PHP_INT_MAX))
            : openssl_csr_sign($csr, $issuer['cert'], $issuer['key'], 30, $config, mt_rand(1, PHP_INT_MAX));
        $pem = '';
        if (false === $cert || !openssl_x509_export($cert, $pem)) {
            throw new RuntimeException('openssl_csr_sign failed');
        }

        return ['cert' => $pem, 'key' => $key];
    }
}
