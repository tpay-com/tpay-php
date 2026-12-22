<?php

namespace Tpay\OriginApi\Validators;

use Tpay\OriginApi\Dictionaries\FieldsConfigDictionary;
use Tpay\OriginApi\Utilities\TException;

trait ResponseFieldsValidator
{
    /**
     * Check all variables required in response ($_POST)
     * Parse variables to valid types
     *
     * @param object $paymentType
     *
     * @throws TException
     *
     * @return array
     */
    public function getResponse($paymentType)
    {
        return $this->getResponseFromData($paymentType, $_POST);
    }

    /**
     * Check all variables required in response given explicitly (e.g. parsed from a JWS-signed request body)
     * Parse variables to valid types
     *
     * @param object $paymentType
     * @param array  $data        notification fields
     *
     * @throws TException
     *
     * @return array
     */
    public function getResponseFromData($paymentType, array $data)
    {
        $ready = [];
        $missed = [];

        $responseFields = $paymentType->getResponseFields();

        foreach ($responseFields as $fieldName => $field) {
            $postType = (isset($field[FieldsConfigDictionary::TYPE])
                && FieldsConfigDictionary::ARR === $field[FieldsConfigDictionary::TYPE])
                ? FieldsConfigDictionary::ARR : FieldsConfigDictionary::STRING;
            if (isset($data[$fieldName]) && is_array($data[$fieldName]) && FieldsConfigDictionary::ARR !== $postType) {
                throw new TException(sprintf('Invalid notification field: %s', $fieldName));
            }
            if (!isset($data[$fieldName])
                || (false === $field[FieldsConfigDictionary::REQUIRED] && '' === $data[$fieldName])
            ) {
                if (true === $field[FieldsConfigDictionary::REQUIRED] && !isset($data[$fieldName])) {
                    $missed[] = $fieldName;
                }
            } else {
                $val = FieldsConfigDictionary::ARR === $postType ? (array) $data[$fieldName] : (string) $data[$fieldName];
                switch ($field[FieldsConfigDictionary::TYPE]) {
                    case FieldsConfigDictionary::STRING:
                        $val = (string) $val;
                        break;
                    case FieldsConfigDictionary::INT:
                        if (!is_int($data[$fieldName]) && 1 !== preg_match('/^-?[0-9]+$/D', trim($val))) {
                            throw new TException(sprintf('Field "%s" must be an integer', $fieldName));
                        }
                        $val = (int) $val;
                        break;
                    case FieldsConfigDictionary::FLOAT:
                        if (!is_numeric($val)) {
                            throw new TException(sprintf('Field "%s" must be a float|int number', $fieldName));
                        }
                        $val = (float) $val;
                        break;
                    case FieldsConfigDictionary::ARR:
                        $val = (array) $val;
                        break;
                    default:
                        throw new TException(sprintf('unknown field type in getResponse - field name= %s', $fieldName));
                }
                $ready[$fieldName] = $val;
            }
        }

        if (count($missed) > 0) {
            throw new TException(sprintf('Missing fields in tpay response: %s', implode(',', $missed)));
        }
        $this->setPaymentFields($paymentType, false);
        foreach ($ready as $fieldName => $fieldVal) {
            $ready[$fieldName] = $this->isValidField($fieldName, $fieldVal);
        }

        return $ready;
    }
}
