<?php

namespace Tpay\OriginApi;

use Tpay\OriginApi\Dictionaries\FieldsConfigDictionary;
use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Utilities\Util;
use Tpay\OriginApi\Validators\PaymentTypes\PaymentTypeBlikAlias;
use Tpay\OriginApi\Validators\PaymentTypes\PaymentTypeT6Register;
use Tpay\OriginApi\Validators\PaymentTypes\PaymentTypeT6Standard;

class PaymentBlik extends TransactionApi
{
    public function handleBlikPayment($params)
    {
        if (!is_array($params) || count($params) <= 0) {
            throw new TException('Invalid or empty input parameters');
        }
        if (isset($params[FieldsConfigDictionary::CODE]) && !isset($params[static::ALIAS])) {
            $response = $this->handleBlik(new PaymentTypeT6Standard(), $params);
        } elseif (isset($params[FieldsConfigDictionary::CODE]) && isset($params[static::ALIAS])) {
            $response = $this->handleBlik(new PaymentTypeT6Register(), $params);
        } else {
            $response = $this->handleBlik(new PaymentTypeBlikAlias(), $params);
        }

        if (!is_array($response) || !isset($response[static::RESULT])) {
            return false;
        }

        if (1 === $response[static::RESULT] || '1' === $response[static::RESULT]) {
            return true;
        }

        if ((0 === $response[static::RESULT] || '0' === $response[static::RESULT])
            && isset($response[static::ERR])
            && 'ERR82' === $response[static::ERR]
        ) {
            $apps = [];
            $rawApps = [];
            if (isset($response['availableUserApps'])) {
                if (is_array($response['availableUserApps'])) {
                    $rawApps = $response['availableUserApps'];
                } elseif (is_object($response['availableUserApps'])) {
                    $rawApps = get_object_vars($response['availableUserApps']);
                }
            }
            foreach ($rawApps as $userApp) {
                if (is_array($userApp)) {
                    $apps[] = $userApp;
                } elseif (is_object($userApp)) {
                    $apps[] = get_object_vars($userApp);
                }
            }

            return $apps;
        }

        return false;
    }

    /**
     * @param object $type
     * @param array  $params
     *
     * @return array
     */
    public function handleBlik($type, $params)
    {
        if (!($type instanceof PaymentTypeT6Standard)
            && !($type instanceof PaymentTypeT6Register)
            && !($type instanceof PaymentTypeBlikAlias)
        ) {
            throw new TException('Undefined transaction type!');
        }

        $params = $this->validateConfig($type, $params);

        if ($type instanceof PaymentTypeT6Standard) {
            return $this->blik($params[static::TITLE], $params[FieldsConfigDictionary::CODE]);
        }
        if ($type instanceof PaymentTypeT6Register) {
            return $this->blik(
                $params[static::TITLE],
                $params[FieldsConfigDictionary::CODE],
                $params[static::ALIAS]
            );
        }

        return $this->blik($params[static::TITLE], '', $params[static::ALIAS]);
    }

    /**
     * @param string       $title
     * @param string       $code
     * @param array|string $alias
     *
     * @return array
     */
    public function blik($title, $code = '', $alias = '')
    {
        if (empty($title) || !is_string($title)) {
            throw new TException('Transaction title is empty or invalid');
        }
        $config = ['title' => $title];
        if (!empty($code)) {
            $config[FieldsConfigDictionary::CODE] = $code;
        }
        if (!empty($alias)) {
            $config[static::ALIAS][] = $alias;
        }

        $url = $this->apiURL.$this->trApiKey.'/transaction/blik';
        Util::log('Blik request params', print_r(Util::maskSensitiveData($config), true));
        $res = $this->requests($url, $config);
        Util::log('Blik response', print_r(Util::maskSensitiveData($res), true));

        return $res;
    }
}
