<?php

namespace Tpay\OriginApi\Tests;

use PHPUnit\Framework\TestCase;
use Tpay\OriginApi\Refunds\CardRefunds;
use Tpay\OriginApi\Tests\Fixtures\TestPaymentCard;
use Tpay\OriginApi\Utilities\CardSign;
use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Utilities\Util;

/**
 * order_id is validated before the card is charged; currency codes below 100 (e.g. AUD 36) and amounts decoded
 * from JSON as float are accepted in signed responses and notifications.
 */
class CardOrderIdAndCurrencyTest extends TestCase
{
    const SALE_AUTH = 't59c28295aeb071b0cf6471b24f727f6456998de';
    const CLI_AUTH = 't5ca63654a3c44a8fac1dea7f1227b9f5d8dc4af';
    const DATE = '2026-12-15 10:00:00';

    /** @var bool */
    private $loggingBackup;

    /** @before */
    public function disableLogging()
    {
        $this->loggingBackup = Util::$loggingEnabled;
        Util::$loggingEnabled = false;
    }

    /** @after */
    public function restoreLogging()
    {
        Util::$loggingEnabled = $this->loggingBackup;
    }

    /**
     * @dataProvider invalidOrderIds
     *
     * @param mixed $orderId
     */
    public function testInvalidOrderIdIsRejectedBeforeAnyRequest($orderId)
    {
        $card = $this->card();
        $card->fakeResponse = $this->signedResponse('985', '12.50');

        try {
            $card->setOrderID($orderId);
            $card->registerSale('Jan', 'jan@example.com', 'Order 1', 'encrypted_card_data');
            $this->fail('TException expected');
        } catch (TException $e) {
            $this->assertStringContainsStringCompat('Invalid order_id', $e->getMessage());
            $this->assertStringNotContainsStringCompat((string) $orderId, $e->getMessage());
        }
        $this->assertSame([], $card->sentParams);
    }

    public function invalidOrderIds()
    {
        return [
            ['Zamówienie 123'],
            ['Zam 123'],
            ['ORDER(1)'],
            ['a@b'],
            [str_repeat('A', 41)],
        ];
    }

    public function testOrderIdSetBySubclassIsCheckedBeforeRegisterSaleAndPresale()
    {
        $card = new OrderIdCard();
        $card->setAmount('12.50')->setCurrency(985);
        $card->forceOrderId('Zamówienie 123');

        foreach (['registerSale', 'presale'] as $method) {
            try {
                if ('registerSale' === $method) {
                    $card->registerSale('Jan', 'jan@example.com', 'Order 1', 'encrypted_card_data');
                } else {
                    $card->presale('Order 1', self::CLI_AUTH);
                }
                $this->fail('TException expected for '.$method);
            } catch (TException $e) {
                $this->assertStringContainsStringCompat('Invalid order_id', $e->getMessage());
            }
        }
        $this->assertSame([], $card->sentParams);
    }

    /**
     * @dataProvider validOrderIds
     *
     * @param int|string $orderId
     */
    public function testValidOrderIdIsSent($orderId)
    {
        $card = $this->card()->setOrderID($orderId);
        $card->fakeResponse = ['result' => 1, 'sale_auth' => self::SALE_AUTH,
            'sign' => sha1(self::SALE_AUTH.TestPaymentCard::VERIFICATION_CODE)];

        $card->registerSale('Jan', 'jan@example.com', 'Order 1');

        $this->assertSame((string) $orderId, $card->sentParams['order_id']);
    }

    public function validOrderIds()
    {
        return [
            // Magento sends base64(increment_id)
            [base64_encode('000000123')],
            ['ORDER-1_a.b:c#d/e+f='],
            [12345],
        ];
    }

    public function testEmptyOrderIdIsNotSent()
    {
        $card = $this->card()->setOrderID('');
        $card->fakeResponse = ['result' => 1, 'sale_auth' => self::SALE_AUTH,
            'sign' => sha1(self::SALE_AUTH.TestPaymentCard::VERIFICATION_CODE)];

        $card->registerSale('Jan', 'jan@example.com', 'Order 1');

        $this->assertArrayNotHasKey('order_id', $card->sentParams);
    }

    /**
     * @dataProvider audResponseCurrencies
     *
     * @param int|string $responseCurrency
     */
    public function testAudSaleIsSentAsBeforeAndSignedResponseIsAccepted($responseCurrency)
    {
        $card = $this->card()->setCurrency('AUD');
        $card->fakeResponse = $this->signedResponse($responseCurrency, '12.50');

        $response = $card->registerSale('Jan', 'jan@example.com', 'Order 1', 'encrypted_card_data');

        $this->assertSame('correct', $response['status']);
        // request unchanged: numeric code as before
        $this->assertSame(36, $card->sentParams['currency']);
    }

    public function audResponseCurrencies()
    {
        return [['036'], ['36'], [36]];
    }

    public function testResponseInOtherCurrencyIsStillRejected()
    {
        $card = $this->card()->setCurrency('AUD');
        $card->fakeResponse = $this->signedResponse('978', '12.50');

        $this->expectException(TException::class);
        $this->expectExceptionMessage('Card API response - unexpected currency');

        $card->registerSale('Jan', 'jan@example.com', 'Order 1', 'encrypted_card_data');
    }

    public function testAudRefundResponseIsAccepted()
    {
        $card = new AudCardRefunds();
        $refundAuth = str_repeat('b', 40);
        $card->fakeResponse = ['result' => 1, 'sale_auth' => $refundAuth, 'sale_ref' => self::SALE_AUTH,
            'order_id' => 'ORDER1', 'card' => '****1111', 'currency' => '036', 'amount' => '10.00',
            'date' => self::DATE, 'status' => 'correct',
            'sign' => sha1($refundAuth.self::SALE_AUTH.'ORDER1****111103610.00'.self::DATE.'correct'
                .TestPaymentCard::VERIFICATION_CODE)];
        $card->setAmount('10')->setCurrency('AUD');

        $response = $card->refund(self::SALE_AUTH, 'Test refund');

        $this->assertSame('correct', $response['status']);
    }

    /**
     * @dataProvider audResponseCurrencies
     *
     * @param int|string $currency
     */
    public function testAudCardNotificationIsAccepted($currency)
    {
        $post = ['type' => 'sale', 'sale_auth' => self::SALE_AUTH, 'order_id' => 'ORDER1', 'card' => '****1111',
            'currency' => $currency, 'amount' => '10.00', 'date' => self::DATE, 'status' => 'correct'];
        $post['sign'] = sha1('sale'.self::SALE_AUTH.'ORDER1****1111'.$currency.'10.00'.self::DATE.'correct'
            .TestPaymentCard::VERIFICATION_CODE);

        $this->card()->validateCardNotificationSign($post);
        $this->addToAssertionCount(1);
    }

    /**
     * @dataProvider invalidCurrencies
     *
     * @param mixed $currency
     */
    public function testCurrencyFormatStillRejectsShiftedOrPaddedValues($currency)
    {
        $this->expectException(TException::class);
        $this->expectExceptionMessage('Invalid card field: currency');

        CardSign::validate('currency', $currency, true);
    }

    public function invalidCurrencies()
    {
        return [['0036'], ['06'], ['1234'], ['3.6'], [' 36'], ['036 ']];
    }

    public function testNormalizeCurrency()
    {
        $this->assertSame('036', CardSign::normalizeCurrency(36));
        $this->assertSame('036', CardSign::normalizeCurrency('36'));
        $this->assertSame('036', CardSign::normalizeCurrency('036'));
        $this->assertSame('985', CardSign::normalizeCurrency('985'));
        $this->assertNull(CardSign::normalizeCurrency('AUD'));
        $this->assertNull(CardSign::normalizeCurrency(36.0));
    }

    public function testAmountDecodedFromJsonAsFloatIsAccepted()
    {
        $card = $this->card();
        $response = $this->signedResponse('985', '12.50');
        $response['amount'] = 12.5;
        $card->fakeResponse = $response;

        $this->assertSame('correct', $card->registerSale('Jan', 'jan@example.com', 'Order 1', 'encrypted_card_data')['status']);
        $this->assertSame('12.50', CardSign::validate('amount', 12.5, true));
    }

    public function testFloatIsAcceptedOnlyForAmount()
    {
        $this->expectException(TException::class);
        $this->expectExceptionMessage('Invalid card field: currency');

        CardSign::validate('currency', 985.0, true);
    }

    /** @return TestPaymentCard */
    private function card()
    {
        $card = new TestPaymentCard();
        $card->setAmount('12.50')->setCurrency(985);

        return $card;
    }

    /**
     * @param int|string $currency
     * @param string     $amount
     *
     * @return array
     */
    private function signedResponse($currency, $amount)
    {
        return [
            'result' => 1,
            'test_mode' => '1',
            'sale_auth' => self::SALE_AUTH,
            'cli_auth' => self::CLI_AUTH,
            'card' => '****1111',
            'currency' => $currency,
            'amount' => $amount,
            'date' => self::DATE,
            'status' => 'correct',
            'sign' => sha1('1'.self::SALE_AUTH.self::CLI_AUTH.'****1111'.$currency.$amount.self::DATE.'correct'
                .TestPaymentCard::VERIFICATION_CODE),
        ];
    }

    /**
     * @param string $needle
     * @param string $haystack
     */
    private function assertStringContainsStringCompat($needle, $haystack)
    {
        $this->assertNotFalse(strpos($haystack, $needle), $haystack);
    }

    /**
     * @param string $needle
     * @param string $haystack
     */
    private function assertStringNotContainsStringCompat($needle, $haystack)
    {
        $this->assertFalse(strpos($haystack, $needle), $haystack);
    }
}

class OrderIdCard extends TestPaymentCard
{
    /** @param string $orderId */
    public function forceOrderId($orderId)
    {
        $this->orderID = $orderId;
    }
}

class AudCardRefunds extends CardRefunds
{
    public $fakeResponse;

    public function __construct()
    {
        $this->cardApiKey = 'test_card_api_key';
        $this->cardApiPass = 'test_card_api_pass';
        $this->cardVerificationCode = TestPaymentCard::VERIFICATION_CODE;
        $this->cardHashAlg = 'sha1';
        parent::__construct();
    }

    public function requests($url, $params)
    {
        return $this->fakeResponse;
    }
}
