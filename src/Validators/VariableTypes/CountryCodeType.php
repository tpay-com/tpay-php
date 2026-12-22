<?php

namespace Tpay\OriginApi\Validators\VariableTypes;

use Tpay\OriginApi\Dictionaries\ISO_codes\CountryCodesDictionary;
use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Validators\VariableTypesInterface;

class CountryCodeType implements VariableTypesInterface
{
    public function validateType($value, $name)
    {
        $code = is_string($value) ? strtoupper($value) : null;
        if (null === $code
            || (2 !== strlen($code) && 3 !== strlen($code))
            || (!array_key_exists($code, CountryCodesDictionary::CODES)
                && !in_array($code, CountryCodesDictionary::CODES, true))
        ) {
            throw new TException(
                sprintf('Field "%s" has invalid country code', $name)
            );
        }
    }
}
