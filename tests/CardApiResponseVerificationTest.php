<?php

namespace Tpay\OriginApi\Tests;

use PHPUnit\Framework\TestCase;
use Tpay\OriginApi\Refunds\CardRefunds;
use Tpay\OriginApi\Tests\Fixtures\TestPaymentCard;
use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Utilities\Util;

/**
 * Tests of the Card API response verification (sign, 3ds_url).
 */
class CardApiResponseVerificationTest extends TestCase
{
    const SALE_AUTH = 't59c28295aeb071b0cf6471b24f727f6456998de';
    const CLI_AUTH = 't5ca63654a3c44a8fac1dea7f1227b9f5d8dc4af';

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

    public function testValidSignedNon3dsResponseIsAccepted()
    {
        $card = $this->card();
        $card->fakeResponse = $this->signedResponse(TestPaymentCard::VERIFICATION_CODE);

        $response = $card->registerSale('Jan', 'jan@example.com', 'Order 1', 'encrypted_card_data');

        $this->assertSame('correct', $response['status']);
    }

    public function testForgedCorrectStatusWithoutSignIsRejected()
    {
        $card = $this->card();
        $card->fakeResponse = $this->signedResponse(TestPaymentCard::VERIFICATION_CODE);
        unset($card->fakeResponse['sign']);

        $this->expectTException('Card API response - invalid checksum');

        $card->registerSale('Jan', 'jan@example.com', 'Order 1', 'encrypted_card_data');
    }

    public function testResponseSignedWithOtherSecretIsRejected()
    {
        $card = $this->card();
        $card->fakeResponse = $this->signedResponse('secret_of_attacker');

        $this->expectTException('Card API response - invalid checksum');

        $card->registerSale('Jan', 'jan@example.com', 'Order 1', 'encrypted_card_data');
    }

    public function testResponseForDifferentAmountIsRejected()
    {
        $card = $this->card();
        $card->fakeResponse = $this->signedResponse(TestPaymentCard::VERIFICATION_CODE, '0.01');

        $this->expectTException('Card API response - unexpected amount');

        $card->registerSale('Jan', 'jan@example.com', 'Order 1', 'encrypted_card_data');
    }

    public function testForgedSaleResponseIsRejected()
    {
        $card = $this->card();
        $card->fakeResponse = $this->signedResponse(TestPaymentCard::VERIFICATION_CODE);
        $card->fakeResponse['sign'] = str_repeat('0', 40);

        $this->expectTException('Card API response - invalid checksum');

        $card->sale(self::SALE_AUTH, self::CLI_AUTH);
    }

    public function testValidSaleResponseIsAccepted()
    {
        $card = $this->card();
        $card->fakeResponse = $this->signedResponse(TestPaymentCard::VERIFICATION_CODE);

        $response = $card->sale(self::SALE_AUTH, self::CLI_AUTH);

        $this->assertSame('correct', $response['status']);
    }

    /**
     * @dataProvider foreign3dsUrls
     *
     * @param string $url
     */
    public function testForeign3dsUrlIsRejected($url)
    {
        $card = $this->card();
        $card->fakeResponse = ['result' => 1, 'sale_auth' => self::SALE_AUTH, '3ds_url' => $url];

        $this->expectTException('Card API response - invalid 3ds_url');

        $card->registerSale('Jan', 'jan@example.com', 'Order 1', 'encrypted_card_data');
    }

    public function foreign3dsUrls()
    {
        return [
            ['https://phishing.example/3ds'],
            ['http://secure.tpay.com/cards/3ds'],
            ['https://secure.tpay.com.phishing.example/3ds'],
            ['https://secure.tpay.com@phishing.example/3ds'],
            ['https://secure.tpay.com:8443/3ds'],
            ['javascript:alert(1)'],
        ];
    }

    public function testTpay3dsUrlIsAccepted()
    {
        $card = $this->card();
        $card->fakeResponse = [
            'result' => 1,
            'sale_auth' => self::SALE_AUTH,
            '3ds_url' => 'https://secure.tpay.com/cards/3ds/?sale_auth='.self::SALE_AUTH,
        ];

        $response = $card->registerSale('Jan', 'jan@example.com', 'Order 1', 'encrypted_card_data');

        $this->assertSame($card->fakeResponse['3ds_url'], $response['3ds_url']);
    }

    public function testResponseWithoutStatusIsReturnedUnchanged()
    {
        $card = $this->card();
        $card->fakeResponse = ['result' => 1, 'sale_auth' => self::SALE_AUTH,
            'sign' => sha1(self::SALE_AUTH.TestPaymentCard::VERIFICATION_CODE)];

        $this->assertSame($card->fakeResponse, $card->registerSale('Jan', 'jan@example.com', 'Order 1'));
    }

    public function testUnsignedPresaleResponseIsRejected()
    {
        $card = $this->card();
        $card->fakeResponse = ['result' => 1, 'sale_auth' => self::SALE_AUTH, 'sign' => str_repeat('0', 40)];
        $this->expectTException('Card API response - invalid checksum');
        $card->presale('Order 1', self::CLI_AUTH);
    }

    public function testProductionDeclinedResponseDoesNotRequireCardOrDate()
    {
        $card = $this->card();
        $auth = str_repeat('a', 40);
        $card->fakeResponse = ['result' => 1, 'sale_auth' => $auth, 'currency' => 985,
            'amount' => '12.50', 'status' => 'declined', 'reason' => '1',
            'sign' => sha1($auth.'98512.50declined1'.TestPaymentCard::VERIFICATION_CODE)];

        $this->assertSame('declined', $card->registerSale('Jan', 'jan@example.com', 'Order 1', 'encrypted_card_data')['status']);
    }

    public function testTamperedResponseAmountIsRejectedEvenWithOriginalValidSign()
    {
        $card = $this->card();
        $card->fakeResponse = $this->signedResponse(TestPaymentCard::VERIFICATION_CODE);
        $card->fakeResponse['amount'] = '9999.99';
        $this->expectTException('Card API response - invalid checksum');
        $card->registerSale('Jan', 'jan@example.com', 'Order 1', 'encrypted_card_data');
    }

    public function testEquivalentRequestAmountAndSignedResponseAmountAreAccepted()
    {
        $card = $this->card()->setAmount('10');
        $card->fakeResponse = $this->signedResponse(TestPaymentCard::VERIFICATION_CODE, '10.00');
        $this->assertSame('10.00', $card->registerSale('Jan', 'jan@example.com', 'Order 1', 'encrypted_card_data')['amount']);
    }

    public function testSaleResponseIsBoundToRequestedSaleAndClient()
    {
        $card = $this->card();
        $card->fakeResponse = $this->signedResponse(TestPaymentCard::VERIFICATION_CODE);
        $this->expectTException('Card API response - unexpected sale_auth');
        $card->sale(str_repeat('b', 40), self::CLI_AUTH);
    }

    public function testAlreadyExecutedSaleUsesSignedAmountAndCurrencyOfPresale()
    {
        $card = new TestPaymentCard();
        $card->fakeResponse = ['result' => 1, 'sale_auth' => self::SALE_AUTH, 'cli_auth' => self::CLI_AUTH,
            'currency' => 840, 'amount' => '42.00', 'status' => 'done',
            'sign' => sha1(self::SALE_AUTH.self::CLI_AUTH.'84042.00done'.TestPaymentCard::VERIFICATION_CODE)];

        $this->assertSame('done', $card->sale(self::SALE_AUTH, self::CLI_AUTH)['status']);
    }

    public function testRefundResponseUsesSaleRefInSignatureAndChecksRequest()
    {
        $card = new CardRefundsFixture();
        $refundAuth = str_repeat('b', 40);
        $card->fakeResponse = ['result' => 1, 'sale_auth' => $refundAuth, 'sale_ref' => self::SALE_AUTH,
            'order_id' => 'ORDER1', 'card' => '****1111', 'currency' => 985, 'amount' => '10.00',
            'date' => '2026-12-17 10:00:00', 'status' => 'correct',
            'sign' => sha1($refundAuth.self::SALE_AUTH.'ORDER1****111198510.002026-12-17 10:00:00correct'.TestPaymentCard::VERIFICATION_CODE)];
        $card->setAmount('10')->setCurrency(985);
        $response = $card->refund(self::SALE_AUTH, 'Test refund');
        $this->assertSame(self::SALE_AUTH, $response['sale_ref']);

        $card->fakeResponse['sale_ref'] = str_repeat('c', 40);
        $this->expectTException('Card API response - invalid checksum');
        $card->refund(self::SALE_AUTH, 'Test refund');
    }

    /** @return TestPaymentCard */
    private function card()
    {
        $card = new TestPaymentCard();
        $card->setAmount('12.50')->setCurrency(985);

        return $card;
    }

    /**
     * @param string $secret
     * @param string $amount
     *
     * @return array
     */
    private function signedResponse($secret, $amount = '12.50')
    {
        $response = [
            'result' => 1,
            'test_mode' => '1',
            'sale_auth' => self::SALE_AUTH,
            'cli_auth' => self::CLI_AUTH,
            'card' => '****1111',
            'currency' => '985',
            'amount' => $amount,
            'date' => '2026-12-15 10:00:00',
            'status' => 'correct',
        ];
        $response['sign'] = sha1('1'.self::SALE_AUTH.self::CLI_AUTH.'****1111985'.$amount.'2026-12-15 10:00:00'
            .'correct'.$secret);

        return $response;
    }

    /** @param string $message */
    private function expectTException($message)
    {
        $this->expectException(TException::class);
        $this->expectExceptionMessage($message);
    }
}

class CardRefundsFixture extends CardRefunds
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
