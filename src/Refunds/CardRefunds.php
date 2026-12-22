<?php

namespace Tpay\OriginApi\Refunds;

use Tpay\OriginApi\CardApi;
use Tpay\OriginApi\Dictionaries\CardDictionary;
use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Utilities\Util;

class CardRefunds extends CardApi
{
    /**
     * Method used to transfer money back to the client.
     * The refund can reference to chosen sale (sale_auth) or directly to client (cli_auth).
     * In both cases amount is adjustable in parameter amount.
     * If only cli_auth is sent amount parameter is required,
     * if sale_auth is passed amount and currency is not necessary -
     * system will take default values from the specified sale.
     *
     * @param null|string $saleAuthCode optional sale auth code
     * @param string      $refundDesc   refund description
     *
     * @throws TException
     *
     * @return array
     */
    public function refund($saleAuthCode, $refundDesc)
    {
        if (empty($this->clientAuthCode) && empty($saleAuthCode)) {
            throw new TException('Empty Token or sale auth');
        }
        if (!empty($this->clientAuthCode) && empty($this->amount)) {
            throw new TException('Amount is required for Token based refunds.');
        }
        if (!empty($saleAuthCode) && (!is_string($saleAuthCode) || 40 !== strlen($saleAuthCode))) {
            throw new TException('invalid sale_auth code');
        }
        if (!is_string($refundDesc) || 0 === strlen($refundDesc) || strlen($refundDesc) > 128) {
            throw new TException('Refund desc is empty or too long.');
        }

        $this->setMethod(CardDictionary::REFUND);
        $params = [
            CardDictionary::METHOD => CardDictionary::REFUND,
            CardDictionary::CLIAUTH => !empty($this->clientAuthCode) ? $this->clientAuthCode : '',
            CardDictionary::SALE_AUTH => !empty($saleAuthCode) ? $saleAuthCode : '',
            CardDictionary::DESC => $refundDesc,
            CardDictionary::AMOUNT => !empty($this->amount) ? $this->amount : '',
            CardDictionary::CURRENCY => isset($this->currency) ? $this->currency : '',
            CardDictionary::LANGUAGE => !empty($this->lang) ? $this->lang : '',
        ];
        $params[CardDictionary::SIGN] = hash($this->cardHashAlg, implode('&', $params).'&'.$this->cardVerificationCode);
        foreach ($params as $paramsKey => $paramsValue) {
            if ('' === $paramsValue) {
                unset($params[$paramsKey]);
            }
        }
        $params[CardDictionary::APIPASS] = $this->cardApiPass;
        Util::log('Card refund', print_r(Util::maskSensitiveData($params), true));
        $result = $this->requests($this->cardsApiURL.$this->cardApiKey, $params);
        $expected = [];
        if (!empty($saleAuthCode)) {
            $expected['sale_ref'] = $saleAuthCode;
        }
        if (!empty($this->clientAuthCode)) {
            $expected['cli_auth'] = $this->clientAuthCode;
        }
        if (isset($params['amount'])) {
            $expected['amount'] = $params['amount'];
        }
        if (isset($params['currency'])) {
            $expected['currency'] = $params['currency'];
        }
        $this->verifyCardApiResponse($result);
        $this->checkCardResponseFields($result, $expected, true);
        Util::log('Card refund result', print_r(Util::maskSensitiveData($result), true));

        return $result;
    }
}
