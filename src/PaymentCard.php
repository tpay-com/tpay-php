<?php

namespace Tpay\OriginApi;

use Tpay\OriginApi\Dictionaries\CardDictionary;
use Tpay\OriginApi\Utilities\CardSign;
use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Utilities\Util;

/**
 * Class handles credit card payments through "Card API".
 * Depending on the chosen method:
 *  - client is redirected to card payment panel
 *  - card gate form is rendered
 *  - when user has saved card data only button is shown
 */
class PaymentCard extends CardApi
{
    /**
     * PaymentCard class constructor for payment:
     * - card by panel
     * - card direct sale
     * - for saved cards
     */
    public function __construct()
    {
        parent::__construct();
        $this->isNotEmptyString($this->cardKeyRSA, 'Card RSA key');
    }

    public function registerSale(
        $clientName,
        $clientEmail,
        $orderDesc,
        $cardData = null
    ) {
        if (!is_null($cardData)) {
            $this->setCardData($cardData);
        }
        if (!is_null($this->cardData)) {
            $this->setEnablePowUrl(true)->setMethod(CardDictionary::SECURESALE);
        } else {
            $this->setEnablePowUrl(false)->setMethod(CardDictionary::REGISERSALE);
        }

        $response = $this->registerSaleMethod(
            $clientName,
            $clientEmail,
            $orderDesc
        );
        Util::log($this->method.' response', print_r(Util::maskSensitiveData($response), true));

        return $response;
    }

    /**
     * Register sale for client saved card
     *
     * @param string $saleAuth client sale sign
     * @param mixed  $cliAuth
     *
     * @return bool|mixed
     */
    public function sale($saleAuth, $cliAuth)
    {
        return $this->setClientToken($cliAuth)->saleMethod($saleAuth);
    }

    public function presale($description, $cliAuth)
    {
        return $this->setClientToken($cliAuth)->presaleMethod($description);
    }

    /**
     * Check "sign" of a card payment result:
     * hash(alg, type + test_mode + sale_auth + sale_ref + order_id + cli_auth + card + currency + amount + date
     *      + status + reason + verification_code), where order_id, cli_auth, currency and amount are the values set on
     *      this object. The arguments must match the CardSign formats.
     *
     * @param string $sign
     * @param string $saleAuth
     * @param string $card
     * @param string $saleDate
     * @param string $status
     * @param string $testMode
     * @param string $sale
     * @param mixed  $reason
     * @param string $saleRef
     *
     * @throws TException
     */
    public function validateCardSign(
        $sign,
        $saleAuth,
        $card,
        $saleDate,
        $status,
        $testMode = '',
        $sale = 'sale',
        $reason = '',
        $saleRef = ''
    ) {
        if (!is_string($this->cardVerificationCode) || '' === trim($this->cardVerificationCode)) {
            throw new TException('Card verification code is not configured');
        }
        if (null === $reason || false === $reason) {
            $reason = '';
        }
        if (!is_scalar($reason)) {
            throw new TException('Invalid card field: reason');
        }
        $type = CardSign::validate('type', $sale, true);
        $validatedSaleRef = CardSign::validate('sale_ref', $saleRef, false);
        if ('sale' === $type && '' !== $validatedSaleRef) {
            throw new TException('Unexpected card field: sale_ref');
        }
        $validatedAmount = CardSign::validate('amount', $this->amount, true);
        $amountValue = (is_float($this->amount) || is_int($this->amount))
            ? Util::numberFormat((float) $this->amount)
            : $validatedAmount;
        $data = $type
            .CardSign::validate('test_mode', $testMode, false)
            .CardSign::validate('sale_auth', $saleAuth, true)
            .$validatedSaleRef
            .CardSign::validate('order_id', $this->orderID, false)
            .CardSign::validate('cli_auth', $this->clientAuthCode, false)
            .CardSign::validate('card', $card, true)
            .CardSign::validate('currency', $this->currency, true)
            .$amountValue
            .CardSign::validate('date', $saleDate, true)
            .CardSign::validate('status', $status, true)
            .(string) $reason;
        $hash = hash($this->cardHashAlg, $data.$this->cardVerificationCode);

        if (!is_string($sign) || '' === $sign || !hash_equals($hash, strtolower($sign))) {
            throw new TException('Card payment - invalid checksum');
        }
    }

    /**
     * Verify "sign" of card notification (raw POST fields):
     * hash(alg, type + test_mode + sale_auth + sale_ref + order_id + cli_auth + card + currency + amount + date + status
     *      + reason + verification_code). The fields must match the CardSign formats.
     *
     * @param array $post raw notification fields
     *
     * @throws TException
     */
    public function validateCardNotificationSign(array $post)
    {
        if (!is_string($this->cardVerificationCode) || '' === $this->cardVerificationCode) {
            throw new TException('Card verification code is not configured');
        }
        $data = CardSign::notificationData($post);
        $sign = $this->getCardScalarField($post, CardDictionary::SIGN);
        $hash = hash($this->cardHashAlg, $data.$this->cardVerificationCode);

        if ('' === $sign || !hash_equals($hash, strtolower($sign))) {
            throw new TException('Card notification - invalid checksum');
        }
    }
}
