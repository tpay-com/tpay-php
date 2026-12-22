<?php

namespace Tpay\OriginApi\Utilities;

/**
 * Format validation of the fields covered by the Card API (Origin) "sign" (values are concatenated without
 * separators, so each field has a fixed format).
 */
class CardSign
{
    /** Fields of a card notification covered by "sign", in the order of concatenation (+ verification code) */
    const NOTIFICATION_FIELDS = [
        'type',
        'test_mode',
        'sale_auth',
        'sale_ref',
        'order_id',
        'cli_auth',
        'card',
        'currency',
        'amount',
        'date',
        'status',
        'reason',
    ];

    /** Fields of a synchronous Card API response covered by "sign" (+ verification code) */
    const RESPONSE_FIELDS = [
        'test_mode',
        'sale_auth',
        'sale_ref',
        'order_id',
        'cli_auth',
        'card',
        'currency',
        'amount',
        'date',
        'status',
        'reason',
    ];

    /** Field formats; "reason" is not restricted. */
    const FORMATS = [
        // closed list (CardFieldsDictionary)
        'type' => '/^(sale|refund|deregister)$/D',
        // "1" on test accounts, otherwise absent (or "0")
        'test_mode' => '/^[01]$/D',
        'sale_auth' => '/^(?:[0-9a-f]{40}|t[0-9a-f]{39})$/D',
        'sale_ref' => '/^(?:[0-9a-f]{40}|t[0-9a-f]{39})$/D',
        // merchant order id (max 40)
        'order_id' => '/^[A-Za-z0-9+\/=_.:#-]{1,40}$/D',
        'cli_auth' => '/^(?:[0-9a-f]{40}|t[0-9a-f]{39})$/D',
        // masked card number, "****1234" or "1234****"
        'card' => '/^(\*{4}[0-9]{4}|[0-9]{4}\*{4})$/D',
        // ISO 4217 numeric code (e.g. 985); codes below 100 may come without leading zeros (e.g. AUD "036" or "36")
        'currency' => '/^(?:[0-9]{3}|[1-9][0-9]?)$/D',
        // dot as the decimal separator, no leading zeros (e.g. 10.00)
        'amount' => '/^(0|[1-9][0-9]*)\.?[0-9]{0,2}$/D',
        // "YYYY-MM-DD HH:MM:SS"
        'date' => '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D',
        // closed list (CardFieldsDictionary)
        'status' => '/^(correct|declined|done)$/D',
    ];

    /** Required notification fields per notification type; other fields covered by sign are optional */
    const REQUIRED_NOTIFICATION_FIELDS = [
        'sale' => ['type', 'sale_auth', 'currency', 'amount', 'status'],
        'refund' => ['type', 'sale_auth', 'currency', 'amount', 'status'],
        'deregister' => ['type', 'cli_auth', 'date'],
    ];

    /** Fields that must NOT be present in a notification of the given type */
    const FORBIDDEN_NOTIFICATION_FIELDS = [
        'sale' => ['sale_ref'],
        'refund' => [],
        'deregister' => ['sale_auth', 'sale_ref', 'order_id', 'card', 'currency', 'amount', 'status', 'reason'],
    ];

    /** Fields required in a Card API response carrying "status" */
    const REQUIRED_RESPONSE_FIELDS = ['sale_auth', 'currency', 'amount', 'status'];

    /**
     * Validated concatenation of card notification fields (without the verification code).
     *
     * @param array $fields      raw notification fields
     * @param bool  $jwsVerified whether the complete notification body has been authenticated by JWS
     *
     * @throws TException
     *
     * @return string
     */
    public static function notificationData(array $fields, $jwsVerified = false)
    {
        $type = self::value($fields, 'type');
        $requiredByType = self::REQUIRED_NOTIFICATION_FIELDS;
        $forbiddenByType = self::FORBIDDEN_NOTIFICATION_FIELDS;
        if (!isset($requiredByType[$type])) {
            throw new TException('Invalid card field: type');
        }
        foreach ($forbiddenByType[$type] as $field) {
            if ('' !== self::value($fields, $field)) {
                throw new TException(sprintf('Unexpected card field: %s', $field));
            }
        }

        $required = $requiredByType[$type];
        if ('deregister' !== $type) {
            if (!$jwsVerified) {
                $required[] = 'order_id';
            }
            if (!$jwsVerified || 'declined' !== self::value($fields, 'status')) {
                $required[] = 'card';
                $required[] = 'date';
            }
        }

        return self::concatenate($fields, self::NOTIFICATION_FIELDS, $required);
    }

    /**
     * Validated concatenation of the actual Card API response fields (without the verification code).
     *
     * @param array $response decoded Card API response
     *
     * @throws TException
     *
     * @return string
     */
    public static function responseData(array $response)
    {
        $required = self::REQUIRED_RESPONSE_FIELDS;
        $status = self::value($response, 'status');
        if ('correct' === $status) {
            $required[] = 'date';
        }

        return self::concatenate($response, self::RESPONSE_FIELDS, $required);
    }

    /**
     * Validates one value covered by sign.
     *
     * @param string $field
     * @param mixed  $value
     * @param bool   $required
     *
     * @throws TException
     *
     * @return string the value as string ('' when absent and not required)
     */
    public static function validate($field, $value, $required)
    {
        if (null === $value || '' === $value || false === $value) {
            if ($required) {
                throw new TException(sprintf('Missing card field: %s', $field));
            }

            return '';
        }
        if ('amount' === $field && is_float($value) && is_finite($value)) {
            // JSON number decoded as float
            $value = number_format($value, 2, '.', '');
        }
        if (!is_string($value) && !is_int($value)) {
            throw new TException(sprintf('Invalid card field: %s', $field));
        }
        $value = (string) $value;
        $formats = self::FORMATS;
        if (isset($formats[$field]) && 1 !== preg_match($formats[$field], $value)) {
            throw new TException(sprintf('Invalid card field: %s', $field));
        }

        return $value;
    }

    /**
     * Validates a merchant order id against the format Tpay uses in signed responses and notifications.
     *
     * @param mixed $orderId
     *
     * @throws TException
     *
     * @return string
     */
    public static function validateOrderId($orderId)
    {
        if (!is_string($orderId) && !is_int($orderId)) {
            throw new TException('Invalid order_id: must be a string');
        }
        $orderId = (string) $orderId;
        $formats = self::FORMATS;
        if (1 !== preg_match($formats['order_id'], $orderId)) {
            throw new TException('Invalid order_id: use 1-40 characters A-Z a-z 0-9 + / = _ . : # -');
        }

        return $orderId;
    }

    /**
     * Canonical 3-digit form of an ISO 4217 numeric currency code (36, "36" and "036" give "036").
     *
     * @param mixed $currency
     *
     * @return null|string null when the value is not a numeric code
     */
    public static function normalizeCurrency($currency)
    {
        if (is_int($currency)) {
            $currency = (string) $currency;
        }
        $normalized = null;
        if (is_string($currency) && 1 === preg_match('/^[0-9]{1,3}$/D', $currency)) {
            $normalized = sprintf('%03d', (int) $currency);
        }

        return $normalized;
    }

    /**
     * @param array<string> $order
     * @param array<string> $required
     *
     * @throws TException
     *
     * @return string
     */
    private static function concatenate(array $fields, array $order, array $required)
    {
        $data = '';
        foreach ($order as $field) {
            $data .= self::validate($field, isset($fields[$field]) ? $fields[$field] : null, in_array($field, $required, true));
        }

        return $data;
    }

    /**
     * @param string $field
     *
     * @throws TException
     *
     * @return string
     */
    private static function value(array $fields, $field)
    {
        if (!isset($fields[$field])) {
            return '';
        }
        if (!is_scalar($fields[$field])) {
            throw new TException(sprintf('Invalid card field: %s', $field));
        }

        return (string) $fields[$field];
    }
}
