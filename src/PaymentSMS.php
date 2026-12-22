<?php

namespace Tpay\OriginApi;

use Tpay\OriginApi\Utilities\ObjectsHelper;
use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Utilities\Util;

class PaymentSMS extends ObjectsHelper
{
    /**
     * Hash (tfHash) of YOUR SMS widget / service from the merchant panel. Codes are verified only against it,
     * so a code bought for another (e.g. cheaper) widget is rejected.
     *
     * @var null|string
     */
    protected $smsTfHash;

    /**
     * Url to verify SMS code
     *
     * @var string
     */
    private $secureURL = 'https://sms.tpay.com/widget/verifyCode.php';

    /**
     * Set the expected hash (tfHash) of your SMS widget / service; required before doSmsRequest().
     *
     * @param string $tfHash
     *
     * @throws TException
     *
     * @return $this
     */
    public function setExpectedTfHash($tfHash)
    {
        if (!is_string($tfHash) || '' === trim($tfHash)) {
            throw new TException('Invalid SMS widget hash');
        }
        $this->smsTfHash = trim($tfHash);

        return $this;
    }

    /**
     * Get code sent by from tpay SMS widget and verify it by sending cURL to tpay server.
     * The code is checked against the configured widget hash (setExpectedTfHash()), not the posted one.
     *
     * @throws TException
     *
     * @return bool true only when Tpay confirms the code
     */
    public function doSmsRequest()
    {
        if (!is_string($this->smsTfHash) || '' === $this->smsTfHash) {
            throw new TException('SMS widget hash is not configured - call setExpectedTfHash()');
        }
        $codeToCheck = Util::post('tfCodeToCheck', 'string');
        $hash = Util::post('tfHash', 'string');

        if (!is_string($codeToCheck) || '' === $codeToCheck) {
            throw new TException('Invalid input data');
        }
        if (is_string($hash) && '' !== $hash && !hash_equals($this->smsTfHash, $hash)) {
            throw new TException('SMS code is not issued for this service');
        }

        $postData = [
            'tfCodeToCheck' => $codeToCheck,
            'tfHash' => $this->smsTfHash,
        ];
        Util::log('Sms verification request', json_encode(Util::maskSensitiveData($postData)));
        $response = $this->requests($this->secureURL, $postData);
        Util::log('Sms verification response', print_r(Util::maskSensitiveData($response), true));

        return $this->isValidCode($response);
    }

    public function requests($url, $params)
    {
        $this->curl = $this->createCurl();

        return $this->curl
            ->setRequestUrl($url)
            ->setPostData($params)
            ->doRequest()
            ->getResult();
    }

    /**
     * Only the exact status "1" in the first line means a valid code.
     *
     * @param mixed $response
     *
     * @return bool
     */
    private function isValidCode($response)
    {
        if (!is_string($response)) {
            return false;
        }
        $data = explode("\n", $response);

        return '1' === trim($data[0]);
    }
}
