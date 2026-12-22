<?php

namespace Tpay\OriginApi\Webhook;

use Tpay\OriginApi\Utilities\CardSign;
use Tpay\OriginApi\Utilities\phpseclib\Crypt\RSA;
use Tpay\OriginApi\Utilities\phpseclib\File\X509;
use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Utilities\Util;
use Tpay\OriginApi\Validators\FieldsConfigValidator;
use Tpay\OriginApi\Validators\PaymentTypes\PaymentTypeBasic;
use Tpay\OriginApi\Validators\PaymentTypes\PaymentTypeCard;
use Tpay\OriginApi\Validators\PaymentTypes\PaymentTypeCardDeregister;

/**
 * @psalm-suppress UndefinedClass
 */
class JWSVerifiedPaymentNotification
{
    use FieldsConfigValidator;

    const PRODUCTION_PREFIX = 'https://secure.tpay.com';
    const SANDBOX_PREFIX = 'https://secure.sandbox.tpay.com';

    /** Path where Tpay publishes JWS certificates (x5u must point there) */
    const CERTIFICATE_PATH_PREFIX = '/x509/';

    /** Timeout (seconds) of certificate download */
    const CERTIFICATE_FETCH_TIMEOUT = 5;

    const CERTIFICATE_CACHE_TTL = 7200;
    const MAX_CERTIFICATE_SIZE = 65536;

    /** @var array<string, array{content: string, expiresAt: int}> validated certificates, by URL */
    private static $certificateCache = [];

    /** @var bool */
    private $productionMode;

    /** @var string */
    private $merchantSecret;

    /** @var string */
    private $cardHashAlg;

    /** @var null|string expected merchant id ("id" field) of transfer and BLIK alias notifications */
    private $merchantId;

    /** @var null|string raw request body (read once - the very bytes the JWS signature is verified against) */
    private $signedBody;

    /** @var null|string SHA-256 of the verified body */
    private $fingerprint;

    /** @var null|NotificationReplayGuardInterface */
    private $replayGuard;

    /**
     * One instance verifies one type of notification: getNotification() for transfers, getCardNotification()
     * for cards (with the card API verification code and $cardHashAlg).
     * getNotification() and verifyJwsSignature() require the merchant id ($merchantId or setMerchantId()).
     *
     * @param string          $merchantSecret Merchant notification check secret (security code for transfers,
     *                                        card verification code for card notifications)
     * @param bool            $productionMode is prod or sandbox flag
     * @param string          $cardHashAlg    Card API hash algorithm used to verify card notification "sign" field
     * @param null|int|string $merchantId     Expected merchant id of transfer / BLIK alias notifications
     *
     * @throws TException
     */
    public function __construct($merchantSecret, $productionMode = true, $cardHashAlg = 'sha1', $merchantId = null)
    {
        self::validateCardHashAlg($cardHashAlg);

        $this->productionMode = $productionMode;
        $this->merchantSecret = $merchantSecret;
        $this->cardHashAlg = $cardHashAlg;
        if (null !== $merchantId) {
            $this->setMerchantId($merchantId);
        }
    }

    /**
     * Merchant id the transfer / BLIK alias notifications must be addressed to ("id" field).
     *
     * @param mixed $merchantId positive integer (or its decimal string)
     *
     * @throws TException
     *
     * @return $this
     */
    public function setMerchantId($merchantId)
    {
        if ((!is_int($merchantId) && !is_string($merchantId)) || 1 !== preg_match('/^[1-9][0-9]*$/D', (string) $merchantId)) {
            throw new TException('Invalid merchant id');
        }
        $this->merchantId = (string) $merchantId;

        return $this;
    }

    /**
     * Get checked transfer (Basic) notification object.
     * If exception occurs it means that something went wrong with notification verification process.
     *
     * Fields are read from the JWS-signed request body. Use getCardNotification() for card notifications.
     *
     * @throws TException
     *
     * @return array
     */
    public function getNotification()
    {
        $this->assertSecretConfigured();
        $this->assertMerchantIdConfigured();
        $fields = $this->getVerifiedFields();
        $notification = $this->getNotificationObject($fields);

        $this->checkMerchantId($fields);
        $this->checkMd5($notification);
        $this->checkReplay();

        return $notification;
    }

    /**
     * Get checked card (Cards Origin API) notification object.
     * Verifies the JWS signature, the field formats and "sign" of the signed request body.
     * If exception occurs it means that notification must be rejected.
     *
     * @throws TException
     *
     * @return array
     */
    public function getCardNotification()
    {
        $this->assertCardSecretConfigured();
        $fields = $this->getVerifiedFields();
        $this->checkCardSign($fields);
        $notification = $this->getCardNotificationObject($fields);
        $this->checkReplay();

        return $notification;
    }

    /**
     * Verifies the JWS signature of the request body, that the notification is addressed to the configured merchant
     * ("id" field) and that it has not been processed yet (replay guard); returns the fields of the signed body
     * without other field checks (e.g. BLIK alias). If exception occurs the notification must be rejected.
     *
     * @throws TException
     *
     * @return array fields of the signed body
     */
    public function verifyJwsSignature()
    {
        $this->assertMerchantIdConfigured();
        $fields = $this->getVerifiedFields();
        $this->checkMerchantId($fields);
        $this->checkReplay();

        return $fields;
    }

    /**
     * Optional store of processed notifications, see NotificationReplayGuardInterface.
     *
     * @return $this
     */
    public function setReplayGuard(NotificationReplayGuardInterface $replayGuard)
    {
        $this->replayGuard = $replayGuard;

        return $this;
    }

    /**
     * SHA-256 (hex) of the verified notification body; null before a successful verification.
     *
     * @return null|string
     */
    public function getNotificationFingerprint()
    {
        return $this->fingerprint;
    }

    /**
     * Records the verified notification as processed - call it after the notification has been processed.
     *
     * @throws TException
     */
    public function markNotificationProcessed()
    {
        if (null === $this->fingerprint) {
            throw new TException('Notification has not been verified');
        }
        if (null !== $this->replayGuard) {
            $this->replayGuard->markProcessed($this->fingerprint);
        }
    }

    /**
     * Verifies the JWS signature of the request body and parses the notification fields from the very same bytes.
     *
     * @throws TException
     *
     * @return array
     */
    protected function getVerifiedFields()
    {
        // offline checks first
        $this->parseJwsHeader();
        $this->rejectUnsupportedContentType();
        $body = $this->getSignedBody();
        if ('' === $body) {
            throw new TException('Empty notification body');
        }

        $this->checkJwsSignature();

        $fields = $this->parseSignedBody($body);
        $this->fingerprint = hash('sha256', $body);

        return $fields;
    }

    /**
     * Fields of the signed body: a JSON object, otherwise application/x-www-form-urlencoded (parse_str).
     *
     * @param string $body
     *
     * @throws TException
     *
     * @return array
     */
    protected function parseSignedBody($body)
    {
        $trimmed = ltrim($body);
        if ('' !== $trimmed && '{' === $trimmed[0]) {
            $json = json_decode($body, true);
            if (is_array($json)) {
                if ([] === $json) {
                    throw new TException('Invalid notification body');
                }

                return $json;
            }
        }

        $fields = [];
        parse_str($body, $fields);
        if ([] === $fields) {
            throw new TException('Invalid notification body');
        }

        return $fields;
    }

    /**
     * multipart/form-data is not supported (php://input is empty for it).
     *
     * @throws TException
     */
    protected function rejectUnsupportedContentType()
    {
        $contentType = '';
        foreach (['CONTENT_TYPE', 'HTTP_CONTENT_TYPE'] as $key) {
            if (isset($_SERVER[$key]) && is_string($_SERVER[$key])) {
                $contentType .= strtolower($_SERVER[$key]);
            }
        }

        if (false !== strpos($contentType, 'multipart/')) {
            throw new TException('Unsupported notification content type');
        }
    }

    /**
     * Rejects an already processed notification (only when a store is set).
     *
     * @throws TException
     */
    protected function checkReplay()
    {
        if (null !== $this->replayGuard && null !== $this->fingerprint
            && $this->replayGuard->isProcessed($this->fingerprint)
        ) {
            throw new TException(
                'Notification already processed',
                NotificationReplayGuardInterface::REPLAY_ERROR_CODE
            );
        }
    }

    /**
     * Date (DateTime-compatible string) the signing certificate validity is checked against.
     * An explicit "now" is passed, because phpseclib 2 raises a deprecation notice for null on PHP >= 8.1.
     *
     * @return string
     */
    protected function getCertificateValidationDate()
    {
        return 'now';
    }

    /**
     * Verifies the JWS signature of the request body against the x5u certificate and the Tpay root CA.
     *
     * @throws TException
     */
    protected function checkJwsSignature()
    {
        $jwsHeader = $this->parseJwsHeader();
        $headers = $jwsHeader['headers'];
        $signature = $jwsHeader['signature'];

        $certificateUrl = $jwsHeader['x5u'];
        $trustedUrl = $this->getResourcePrefix().self::CERTIFICATE_PATH_PREFIX.'tpay-jws-root.pem';
        $certificate = $this->fetchResource($certificateUrl);
        $trusted = $this->fetchResource($trustedUrl);

        $x509 = new X509();
        if (method_exists($x509, 'disableURLFetch')) {
            $x509->disableURLFetch();
        }
        $caX509 = new X509();
        if (method_exists($caX509, 'disableURLFetch')) {
            $caX509->disableURLFetch();
        }
        if (false === $caX509->loadX509($trusted) || false === $x509->loadCA($trusted)) {
            unset(self::$certificateCache[$trustedUrl]);

            throw new TException('Invalid Tpay CA certificate');
        }
        if (false === $x509->loadX509($certificate) || !$x509->validateSignature()) {
            unset(self::$certificateCache[$certificateUrl]);
            throw new TException('Signing certificate is not signed by Tpay CA certificate');
        }

        if (!$x509->validateDate($this->getCertificateValidationDate())) {
            unset(self::$certificateCache[$certificateUrl]);
            throw new TException('Signing certificate is expired or not yet valid');
        }

        if (!$caX509->validateDate($this->getCertificateValidationDate())) {
            unset(self::$certificateCache[$trustedUrl]);
            throw new TException('Invalid Tpay CA certificate');
        }

        foreach ([$certificateUrl => $certificate, $trustedUrl => $trusted] as $url => $content) {
            if (!isset(self::$certificateCache[$url])) {
                self::$certificateCache[$url] = ['content' => $content, 'expiresAt' => time() + self::CERTIFICATE_CACHE_TTL];
            }
        }

        $body = $this->getSignedBody();
        $payload = str_replace('=', '', strtr(base64_encode($body), '+/', '-_'));
        $decodedSignature = base64_decode(strtr($signature, '-_', '+/'), true);
        if (!is_string($decodedSignature) || '' === $decodedSignature) {
            throw new TException('FALSE - Invalid JWS signature');
        }
        $publicKey = $x509->getPublicKey();

        $publicKey = $x509->withSettings($publicKey, 'sha256', RSA::SIGNATURE_PKCS1);
        if (!$publicKey->verify($headers.'.'.$payload, $decodedSignature)) {
            throw new TException('FALSE - Invalid JWS signature');
        }
    }

    /**
     * Raw request body - the JWS payload
     *
     * @return string
     */
    protected function getRequestBody()
    {
        $body = file_get_contents('php://input');

        return is_string($body) ? $body : '';
    }

    /**
     * Request body read once per instance.
     *
     * @return string
     */
    protected function getSignedBody()
    {
        if (null === $this->signedBody) {
            $body = $this->getRequestBody();
            $this->signedBody = is_string($body) ? $body : '';
        }

        return $this->signedBody;
    }

    /**
     * Parses X-JWS-Signature header and validates x5u URL. No network access.
     *
     * @throws TException
     *
     * @return array{headers: string, signature: string, x5u: string}
     */
    protected function parseJwsHeader()
    {
        $jws = isset($_SERVER['HTTP_X_JWS_SIGNATURE']) && is_string($_SERVER['HTTP_X_JWS_SIGNATURE'])
            ? $_SERVER['HTTP_X_JWS_SIGNATURE'] : null;

        if (null === $jws || '' === $jws) {
            throw new TException('Missing JSW header');
        }

        $jwsData = explode('.', $jws);
        if (3 !== count($jwsData)) {
            throw new TException('Invalid JWS header');
        }
        $headers = $jwsData[0];
        $detachedPayload = $jwsData[1];
        $signature = $jwsData[2];

        if ('' === $headers || '' !== $detachedPayload || '' === $signature) {
            throw new TException('Invalid JWS header');
        }

        $headersJson = base64_decode(strtr($headers, '-_', '+/'), true);
        $headersData = is_string($headersJson) ? json_decode($headersJson, true) : null;
        if (!is_array($headersData) || (array_key_exists('alg', $headersData) && 'RS256' !== $headersData['alg'])) {
            throw new TException('Invalid JWS header');
        }

        $x5u = isset($headersData['x5u']) ? $headersData['x5u'] : null;

        if (null === $x5u) {
            throw new TException('Missing x5u header');
        }

        if (!$this->isValidX5u($x5u)) {
            throw new TException('Wrong x5u url');
        }

        return ['headers' => $headers, 'signature' => $signature, 'x5u' => $x5u];
    }

    /**
     * x5u must be exactly https://<Tpay host>/x509/<file>
     *
     * @param mixed $x5u
     *
     * @return bool
     */
    protected function isValidX5u($x5u)
    {
        if (!is_string($x5u) || 1 === preg_match('/[\x00-\x20\x7F\\\\]/', $x5u)) {
            return false;
        }

        $prefix = $this->getResourcePrefix().self::CERTIFICATE_PATH_PREFIX;
        if (0 !== strpos($x5u, $prefix)) {
            return false;
        }

        $relativePath = substr($x5u, strlen($prefix));
        if (!is_string($relativePath) || strlen($relativePath) <= 4 || '.pem' !== substr($relativePath, -4)) {
            return false;
        }

        foreach (explode('/', $relativePath) as $segment) {
            if ('' === $segment
                || '.' === $segment
                || '..' === $segment
                || 1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', $segment)
            ) {
                return false;
            }
        }

        $parts = parse_url($x5u);
        $expectedHost = parse_url($this->getResourcePrefix(), PHP_URL_HOST);

        return is_array($parts)
            && isset($parts['scheme'], $parts['host'], $parts['path'])
            && 'https' === $parts['scheme']
            && $expectedHost === $parts['host']
            && !isset($parts['user'])
            && !isset($parts['pass'])
            && !isset($parts['port'])
            && !isset($parts['query'])
            && !isset($parts['fragment'])
            && 0 === strpos($parts['path'], self::CERTIFICATE_PATH_PREFIX)
            && false === strpos($parts['path'], '..');
    }

    /**
     * Download certificate with a short timeout and TLS verification; cached per process.
     *
     * @param string $url
     *
     * @throws TException
     *
     * @return string
     */
    protected function fetchResource($url)
    {
        if (isset(self::$certificateCache[$url]) && self::$certificateCache[$url]['expiresAt'] > time()) {
            return self::$certificateCache[$url]['content'];
        }
        unset(self::$certificateCache[$url]);

        $content = @file_get_contents($url, false, stream_context_create($this->getFetchContextOptions()), 0, self::MAX_CERTIFICATE_SIZE + 1);

        if (!is_string($content) || '' === $content) {
            throw new TException('Unable to download JWS certificate');
        }

        if (strlen($content) > self::MAX_CERTIFICATE_SIZE) {
            throw new TException('JWS certificate is too large');
        }

        return $content;
    }

    /** @return array */
    protected function getFetchContextOptions()
    {
        return [
            'http' => [
                'method' => 'GET',
                'timeout' => self::CERTIFICATE_FETCH_TIMEOUT,
                'follow_location' => 0,
                'ignore_errors' => false,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
            ],
        ];
    }

    /**
     * @param string $id
     * @param string $transactionId
     * @param string $amount
     * @param string $orderId
     * @param string $merchantSecret
     * @param mixed  $requestMd5
     *
     * @throws TException
     */
    private function checkMd5Validity($id, $transactionId, $amount, $orderId, $merchantSecret, $requestMd5)
    {
        if (!is_string($requestMd5)
            || !hash_equals(md5($id.$transactionId.$amount.$orderId.$merchantSecret), $requestMd5)
        ) {
            throw new TException('MD5 checksum is invalid');
        }
    }

    /**
     * @param mixed $notification
     *
     * @throws TException
     */
    private function checkMd5($notification)
    {
        $this->checkMd5Validity(
            (string) $this->merchantId,
            $notification['tr_id'],
            Util::numberFormat($notification['tr_amount']),
            $notification['tr_crc'],
            $this->merchantSecret,
            $notification['md5sum']
        );
    }

    /** @throws TException */
    private function assertSecretConfigured()
    {
        if (!is_string($this->merchantSecret) || '' === trim($this->merchantSecret)) {
            throw new TException('Merchant secret (security code) is not configured');
        }
    }

    /** @throws TException */
    private function assertMerchantIdConfigured()
    {
        if (null === $this->merchantId) {
            throw new TException('Merchant id is not configured - pass it to the constructor or call setMerchantId()');
        }
    }

    /**
     * The notification must be addressed to the configured merchant.
     *
     * @throws TException
     */
    private function checkMerchantId(array $fields)
    {
        $id = isset($fields['id']) && (is_string($fields['id']) || is_int($fields['id'])) ? (string) $fields['id'] : '';
        if ('' === $id || !hash_equals($this->merchantId, $id)) {
            throw new TException('Notification is not addressed to this merchant');
        }
    }

    /** @throws TException */
    private function assertCardSecretConfigured()
    {
        if (!is_string($this->merchantSecret) || '' === trim($this->merchantSecret)) {
            throw new TException('Card verification code (merchant secret) is not configured');
        }
    }

    /**
     * Verifies card notification "sign" field (fields of the signed body):
     * hash(alg, type + test_mode + sale_auth + sale_ref + order_id + cli_auth + card + currency + amount + date + status
     *      + reason + verification_code); the fields must match the CardSign formats.
     *
     * @throws TException
     */
    private function checkCardSign(array $fields)
    {
        $this->assertCardSecretConfigured();

        $data = CardSign::notificationData($fields, true);
        $requestSign = isset($fields['sign']) && is_string($fields['sign']) ? $fields['sign'] : '';
        $expectedSign = hash($this->cardHashAlg, $data.$this->merchantSecret);

        if ('' === $requestSign || !hash_equals($expectedSign, strtolower($requestSign))) {
            throw new TException('Card sign checksum is invalid');
        }
    }

    /** @return string */
    private function getResourcePrefix()
    {
        if ($this->productionMode) {
            return self::PRODUCTION_PREFIX;
        }

        return self::SANDBOX_PREFIX;
    }

    private function getNotificationObject(array $fields)
    {
        if (!isset($fields['tr_id'])) {
            throw new TException('Not recognised or invalid notification type');
        }

        return $this->getResponseFromData(new PaymentTypeBasic(), $fields);
    }

    private function getCardNotificationObject(array $fields)
    {
        $paymentType = 'deregister' === $fields['type'] ? new PaymentTypeCardDeregister() : new PaymentTypeCard();

        return $this->getResponseFromData($paymentType, $fields);
    }
}
