<?php

namespace Tpay\OriginApi;

use Tpay\OriginApi\Dictionaries\CardDictionary;
use Tpay\OriginApi\PaymentOptions\CardOptions;
use Tpay\OriginApi\Utilities\CardSign;
use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Utilities\Util;
use Tpay\OriginApi\Validators\PaymentTypes\PaymentTypeCard;

class CardApi extends CardOptions
{
    /**
     * Prepare for register sale @see $this->registerSale
     *
     * @param string $clientName      client name
     * @param string $clientEmail     client email
     * @param string $saleDescription sale description
     *
     * @return array
     */
    public function registerSaleMethod(
        $clientName,
        $clientEmail,
        $saleDescription
    ) {
        $this->assertValidOrderId();
        $params = [CardDictionary::METHOD => $this->method];
        if (!is_null($this->cardData)) {
            $params['card'] = $this->cardData;
        }
        $params = array_merge($params, [
            CardDictionary::NAME => $clientName,
            CardDictionary::EMAIL => $clientEmail,
            CardDictionary::DESC => $saleDescription,
            CardDictionary::AMOUNT => $this->amount,
        ]);
        $params[CardDictionary::CURRENCY] = $this->currency;
        $optionalParams = [
            'order_id' => !empty($this->orderID) ? $this->orderID : '',
            'onetimer' => $this->oneTimer ?: '',
            CardDictionary::LANGUAGE => $this->lang,
            'enable_pow_url' => $this->enablePowUrl ? 1 : '',
        ];
        if ('register_sale' === $this->method) {
            unset($optionalParams['enable_pow_url']);
        }
        $params = array_merge($params, $optionalParams);
        $params[CardDictionary::SIGN] = hash($this->cardHashAlg, implode('&', $params).'&'.$this->cardVerificationCode);
        foreach ($optionalParams as $optionalParamKey => $optionalParamValue) {
            if ('' === $optionalParamValue) {
                unset($params[$optionalParamKey]);
            }
        }
        $params[CardDictionary::APIPASS] = $this->cardApiPass;
        $params = array_merge($params, $this->checkReturnUrls());
        if (!is_null($this->moduleName)) {
            $params['module'] = $this->moduleName;
        }
        $this->validateConfig(new PaymentTypeCard(), $params);
        Util::log('Card request', print_r(Util::maskSensitiveData($params), true));

        $response = $this->requests($this->cardsApiURL.$this->cardApiKey, $params);
        $this->verifyCardApiResponse($response);
        $this->checkCardResponseFields($response, [
            'currency' => $this->currency,
            'amount' => $this->amount,
        ]);

        return $response;
    }

    /**
     * Method used to create new sale for payment on demand.
     * It can be called after receiving notification with cli_auth (see communication schema in register_sale method).
     * It cannot be used if oneTimer option was sent in register_sale or client has unregistered
     * (by link in email or by API).
     *
     * @param string $saleDescription sale description
     *
     * @throws TException
     *
     * @return bool|mixed
     */
    public function presaleMethod($saleDescription)
    {
        $this->assertValidOrderId();
        $params = [
            CardDictionary::AMOUNT => $this->amount,
            CardDictionary::METHOD => CardDictionary::PRESALE,
            CardDictionary::CLIAUTH => $this->clientAuthCode,
            CardDictionary::DESC => $saleDescription,
            CardDictionary::CURRENCY => $this->currency,
            CardDictionary::LANGUAGE => $this->lang,
        ];
        if (!empty($this->orderID)) {
            $params[CardDictionary::ORDERID] = $this->orderID;
        }
        $hashParams = [
            CardDictionary::PRESALE,
            $this->clientAuthCode,
            $saleDescription,
            $this->amount,
            $this->currency,
            $this->orderID,
            $this->lang,
            $this->cardVerificationCode,
        ];
        $params[CardDictionary::SIGN] = hash($this->cardHashAlg, implode('&', $hashParams));
        $params[CardDictionary::APIPASS] = $this->cardApiPass;
        Util::log('Pre sale params with hash ', print_r(Util::maskSensitiveData($params), true));

        $response = $this->requests($this->cardsApiURL.$this->cardApiKey, $params);
        $this->verifyCardApiResponse($response);

        return $response;
    }

    /**
     * Method used to execute created sale with presale method. Sale defined with sale_auth can be executed only once.
     * If the method is called second time with the same parameters, system returns sale actual status - in parameter
     * status - done for correct payment and declined for rejected payment.
     * In that case, client card is not charged the second time.
     *
     * @param string $saleAuthCode sale auth code
     *
     * @throws TException
     *
     * @return bool|mixed
     */
    public function saleMethod($saleAuthCode)
    {
        if (40 !== strlen($saleAuthCode)) {
            throw new TException('invalid sale_auth code');
        }
        $params = [
            CardDictionary::METHOD => CardDictionary::SALE,
            CardDictionary::CLIAUTH => $this->clientAuthCode,
            CardDictionary::SALEAUTH => $saleAuthCode,
        ];
        $hashParams = [
            CardDictionary::SALE,
            $this->clientAuthCode,
            $saleAuthCode,
            $this->cardVerificationCode,
        ];

        $params[CardDictionary::SIGN] = hash($this->cardHashAlg, implode('&', $hashParams));
        $params[CardDictionary::APIPASS] = $this->cardApiPass;
        Util::log('Sale request params', print_r(Util::maskSensitiveData($params), true));

        $response = $this->requests($this->cardsApiURL.$this->cardApiKey, $params);
        // The sale amount and currency belong to the previously created presale, not this object's defaults.
        $this->verifyCardApiResponse($response);
        $expected = ['sale_auth' => $saleAuthCode];
        // cli_auth is covered by the verified sign only when returned; the sale is bound by sale_auth
        if (is_array($response) && isset($response['cli_auth'])) {
            $expected['cli_auth'] = $this->clientAuthCode;
        }
        $this->checkCardResponseFields($response, $expected, true);

        return $response;
    }

    /**
     * Method used to deregister client card data from system.
     * Client can also do it himself from link in email after payment - if oneTimer was not set - in that case system
     * will send notification. After successful deregistration Merchant can no more charge client's card
     *
     * @return array
     */
    public function deregisterClient()
    {
        $params = [];
        $params[CardDictionary::METHOD] = CardDictionary::DEREGISTER;
        $params[CardDictionary::CLIAUTH] = $this->clientAuthCode;
        $params[CardDictionary::LANGUAGE] = $this->lang;
        $params[CardDictionary::SIGN] = hash($this->cardHashAlg, implode('&', $params).'&'.$this->cardVerificationCode);
        $params[CardDictionary::APIPASS] = $this->cardApiPass;

        return $this->requests($this->cardsApiURL.$this->cardApiKey, $params);
    }

    /**
     * Verify signed Origin API responses using the received fields, then bind them to the request.
     * Error responses and the HTTPS 3DS challenge are the unsigned response types of the backend.
     *
     * @param mixed $response
     *
     * @throws TException
     */
    protected function verifyCardApiResponse($response)
    {
        if (!is_array($response)) {
            return;
        }

        if (isset($response['3ds_url'])) {
            $this->verify3dsUrl($response['3ds_url']);
        }

        if (!array_key_exists('status', $response)) {
            if (isset($response['sale_auth']) && !isset($response['3ds_url'])) {
                $data = CardSign::validate('sale_auth', $this->getCardScalarField($response, 'sale_auth'), true);
                $this->assertCardResponseSign($response, $data);
            }

            return;
        }
        $data = CardSign::responseData($response);
        $this->assertCardResponseSign($response, $data);
    }

    /**
     * @param mixed $response
     * @param array $expected       Fields known from this request
     * @param bool  $requiresStatus A successful sale or refund must include a signed status
     */
    protected function checkCardResponseFields($response, array $expected, $requiresStatus = false)
    {
        if (!is_array($response)) {
            return;
        }
        if (!array_key_exists('status', $response)) {
            if ($requiresStatus && '1' === $this->getCardScalarField($response, CardDictionary::RESULT)) {
                throw new TException('Missing status in Card API response');
            }

            return;
        }

        foreach ($expected as $field => $value) {
            $actual = $this->getCardScalarField($response, $field);
            if ('amount' === $field && is_numeric($value)) {
                $value = Util::numberFormat((float) $value);
                $actual = Util::numberFormat((float) $actual);
            }
            if ('currency' === $field) {
                // codes below 100 (e.g. AUD 36) may be sent as "36" and returned as "036"
                $value = CardSign::normalizeCurrency($value);
                $actual = CardSign::normalizeCurrency($actual);
                if (null === $value || null === $actual) {
                    throw new TException(sprintf('Card API response - unexpected %s', $field));
                }
            }
            if ((string) $value !== $actual) {
                throw new TException(sprintf('Card API response - unexpected %s', $field));
            }
        }
    }

    /**
     * @param mixed $url
     *
     * @throws TException
     */
    protected function verify3dsUrl($url)
    {
        $allowedHost = parse_url($this->cardsApiURL, PHP_URL_HOST);
        $parts = is_string($url) ? parse_url($url) : false;

        if (!is_array($parts)
            || !isset($parts['scheme'], $parts['host'])
            || 'https' !== strtolower($parts['scheme'])
            || !is_string($allowedHost)
            || strtolower($parts['host']) !== strtolower($allowedHost)
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['port'])
            || 1 === preg_match('/[\s"\'<>\\\\]/', $url)
        ) {
            throw new TException('Card API response - invalid 3ds_url');
        }
    }

    /**
     * @param string $field
     *
     * @throws TException
     *
     * @return string
     */
    protected function getCardScalarField(array $data, $field)
    {
        if (!isset($data[$field])) {
            return '';
        }
        if (!is_scalar($data[$field])) {
            throw new TException(sprintf('Invalid card field: %s', $field));
        }

        return (string) $data[$field];
    }

    /**
     * Rejects an order id that Tpay responses could not be verified with, before any request is sent
     * (the property may also be set by a subclass).
     *
     * @throws TException
     */
    protected function assertValidOrderId()
    {
        if (null !== $this->orderID && '' !== $this->orderID) {
            CardSign::validateOrderId($this->orderID);
        }
    }

    /** @param string $data concatenated signed response fields */
    private function assertCardResponseSign(array $response, $data)
    {
        if (!is_string($this->cardVerificationCode) || '' === $this->cardVerificationCode) {
            throw new TException('Card verification code is not configured');
        }
        $sign = $this->getCardScalarField($response, CardDictionary::SIGN);
        $hash = hash($this->cardHashAlg, $data.$this->cardVerificationCode);

        if ('' === $sign || !hash_equals($hash, strtolower($sign))) {
            throw new TException('Card API response - invalid checksum');
        }
    }

    /** @return array<string, string> */
    private function checkReturnUrls()
    {
        $params = [];
        if (filter_var($this->powUrl, FILTER_VALIDATE_URL)) {
            $params['pow_url'] = $this->powUrl;
        }
        if (filter_var($this->powUrlBlad, FILTER_VALIDATE_URL)) {
            $params['pow_url_blad'] = $this->powUrlBlad;
        }

        return $params;
    }
}
