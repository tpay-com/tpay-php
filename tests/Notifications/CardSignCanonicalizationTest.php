<?php

namespace Tpay\OriginApi\Tests\Notifications;

use Tpay\OriginApi\Tests\Fixtures\TestCardNotificationHandler;
use Tpay\OriginApi\Tests\Fixtures\TestPaymentCard;
use Tpay\OriginApi\Utilities\CardSign;
use Tpay\OriginApi\Utilities\TException;

/**
 * Tests of the CardSign field formats used in the card "sign" verification.
 */
class CardSignCanonicalizationTest extends NotificationTestCase
{
    const SALE_AUTH = 't59c28295aeb071b0cf6471b24f727f6456998de';
    const CLI_AUTH = 't5ca63654a3c44a8fac1dea7f1227b9f5d8dc4af';

    public function testGenuineSaleNotificationWithAllFieldsIsAccepted()
    {
        $_SERVER['REMOTE_ADDR'] = self::TPAY_IP;
        $_POST = $this->signed($this->sale(['test_mode' => '1', 'cli_auth' => self::CLI_AUTH, 'reason' => 'ok']));

        $captured = $this->handle();

        $this->assertNull($captured['exception']);
        $this->assertSame('{"result":"1"}', $captured['output']);
    }

    public function testGenuineDeregisterNotificationIsAccepted()
    {
        $_SERVER['REMOTE_ADDR'] = self::TPAY_IP;
        $_POST = $this->signed(['type' => 'deregister', 'cli_auth' => self::CLI_AUTH, 'date' => '2026-12-15 10:00:00']);

        $captured = $this->handle();

        $this->assertNull($captured['exception']);
        $this->assertSame('{"result":"1"}', $captured['output']);
    }

    /** test_mode=1 removed, "1" moved to the beginning of sale_auth */
    public function testTestModeMovedIntoSaleAuthIsRejected()
    {
        $post = $this->signed($this->sale(['test_mode' => '1']));
        unset($post['test_mode']);
        $post['sale_auth'] = '1'.$post['sale_auth'];

        $this->assertForgedNotificationRejected($post, 'sale_auth');
    }

    /** card ****9850 / 985 / 1.00 sent as card **** / 985 / 09851.00 */
    public function testCardDigitsMovedIntoAmountAreRejected()
    {
        $post = $this->signed($this->sale(['card' => '****9850', 'currency' => '985', 'amount' => '1.00']));
        $post['card'] = '****';
        $post['amount'] = '09851.00';

        $this->assertForgedNotificationRejected($post, 'card');
    }

    public function testAmountAndCurrencyWithLeadingZeroAreRejected()
    {
        $this->assertForgedNotificationRejected($this->signed($this->sale(['amount' => '010.00'])), 'amount');
        $this->assertForgedNotificationRejected($this->signed($this->sale(['currency' => '0985'])), 'currency');
    }

    /** the last character of sale_auth moved to order_id */
    public function testSaleAuthCharacterMovedIntoOrderIdIsRejected()
    {
        $post = $this->signed($this->sale(['order_id' => '1001']));
        $post['order_id'] = substr($post['sale_auth'], -1).$post['order_id'];
        $post['sale_auth'] = substr($post['sale_auth'], 0, -1);

        $this->assertForgedNotificationRejected($post, 'sale_auth');
    }

    /** characters of cli_auth moved to order_id */
    public function testCliAuthCharactersMovedIntoOrderIdAreRejected()
    {
        $post = $this->signed($this->sale(['order_id' => '1001', 'cli_auth' => self::CLI_AUTH]));
        $post['order_id'] .= substr($post['cli_auth'], 0, 4);
        $post['cli_auth'] = substr($post['cli_auth'], 4);

        $this->assertForgedNotificationRejected($post, 'cli_auth');
    }

    public function testWholeCliAuthMovedIntoOrderIdIsRejected()
    {
        $post = $this->signed($this->sale(['order_id' => 'ORDER1', 'cli_auth' => self::CLI_AUTH]));
        $post['order_id'] .= $post['cli_auth'];
        unset($post['cli_auth']);

        $this->assertForgedNotificationRejected($post, 'order_id');
    }

    public function testMalformedCardFieldIsNotReflectedInException()
    {
        $_SERVER['REMOTE_ADDR'] = self::TPAY_IP;
        $_POST = $this->signed($this->sale(['order_id' => '<img src=x onerror=alert(1)>']));
        $captured = $this->handle();
        $this->assertInstanceOf(TException::class, $captured['exception']);
        $this->assertFalse(strpos($captured['exception']->getMessage(), '<img'));
        $this->assertSame('', $captured['output']);
    }

    /**
     * @dataProvider invalidTestModes
     *
     * @param string $testMode
     */
    public function testTestModeOtherThanZeroOrOneIsRejected($testMode)
    {
        $this->assertForgedNotificationRejected($this->signed($this->sale(['test_mode' => $testMode])), 'test_mode');
    }

    public function invalidTestModes()
    {
        return [['2'], ['10'], ['true'], [' 1']];
    }

    public function testDeregisterNotificationWithSaleFieldsIsRejected()
    {
        $post = $this->signed([
            'type' => 'deregister',
            'cli_auth' => self::CLI_AUTH,
            'amount' => '10.00',
            'date' => '2026-12-15 10:00:00',
        ]);

        $this->assertForgedNotificationRejected($post, 'amount');
    }

    public function testCardApiResponseWithTestModeMovedIntoSaleAuthIsRejected()
    {
        $card = $this->card();
        $card->fakeResponse = $this->signedResponse(['test_mode' => '1']);
        unset($card->fakeResponse['test_mode']);
        $card->fakeResponse['sale_auth'] = '1'.$card->fakeResponse['sale_auth'];

        $this->expectInvalidField('sale_auth');
        $card->registerSale('Jan', 'jan@example.com', 'Order 1', 'encrypted_card_data');
    }

    public function testCardApiResponseWithSaleAuthPresentedAsCliAuthIsRejected()
    {
        $card = $this->card();
        $card->fakeResponse = $this->signedResponse([]);
        $card->fakeResponse['cli_auth'] = $card->fakeResponse['sale_auth'];
        unset($card->fakeResponse['sale_auth']);

        $this->expectException(TException::class);
        $this->expectExceptionMessage('Missing card field: sale_auth');
        $card->registerSale('Jan', 'jan@example.com', 'Order 1', 'encrypted_card_data');
    }

    public function testCardApiResponseWithCardDigitMovedIntoDateIsRejected()
    {
        $card = $this->card();
        $card->fakeResponse = $this->signedResponse(['card' => '****1112']);
        $card->fakeResponse['card'] = '****111';
        $card->fakeResponse['date'] = '2'.$card->fakeResponse['date'];

        $this->expectInvalidField('card');
        $card->registerSale('Jan', 'jan@example.com', 'Order 1', 'encrypted_card_data');
    }

    public function testValidateCardSignRejectsTestModeMovedIntoSaleAuth()
    {
        $handler = new TestCardNotificationHandler();
        $handler->setAmount('10.00')->setCurrency(985)->setOrderID('ORDER1');
        $sign = sha1('sale1'.self::SALE_AUTH.'ORDER1****111198510.002026-12-15 10:00:00correct'
            .TestCardNotificationHandler::VERIFICATION_CODE);
        $handler->validateCardSign($sign, self::SALE_AUTH, '****1111', '2026-12-15 10:00:00', 'correct', '1');

        $this->expectInvalidField('sale_auth');
        $handler->validateCardSign($sign, '1'.self::SALE_AUTH, '****1111', '2026-12-15 10:00:00', 'correct', '');
    }

    public function testValidateCardSignKeepsCurrencyBelow100AndFormatsFloatAmount()
    {
        $handler = new TestCardNotificationHandler();
        $handler->setAmount(10.5)->setCurrency(36)->setOrderID('ORDER1');
        $sign = sha1('sale'.self::SALE_AUTH.'ORDER1****11113610.502026-12-15 10:00:00correct'
            .TestCardNotificationHandler::VERIFICATION_CODE);

        $handler->validateCardSign($sign, self::SALE_AUTH, '****1111', '2026-12-15 10:00:00', 'correct');
        $this->addToAssertionCount(1);
    }

    public function testValidateCardSignCoversSaleRefOfRefund()
    {
        $handler = new TestCardNotificationHandler();
        $handler->setAmount('10.00')->setCurrency(985)->setOrderID('ORDER1');
        $saleRef = 't'.str_repeat('a', 39);
        $sign = sha1('refund'.self::SALE_AUTH.$saleRef.'ORDER1****111198510.002026-12-15 10:00:00correct'
            .TestCardNotificationHandler::VERIFICATION_CODE);

        $handler->validateCardSign($sign, self::SALE_AUTH, '****1111', '2026-12-15 10:00:00', 'correct', '', 'refund', '', $saleRef);

        $this->expectException(TException::class);
        $this->expectExceptionMessage('Unexpected card field: sale_ref');
        $handler->validateCardSign($sign, self::SALE_AUTH, '****1111', '2026-12-15 10:00:00', 'correct', '', 'sale', '', $saleRef);
    }

    /**
     * @dataProvider strictFormats
     *
     * @param string $field
     * @param string $valid
     * @param string $invalid
     */
    public function testCardSignFieldFormats($field, $valid, $invalid)
    {
        $this->assertSame($valid, CardSign::validate($field, $valid, true));

        $this->expectInvalidField($field);
        CardSign::validate($field, $invalid, true);
    }

    public function strictFormats()
    {
        return [
            ['type', 'sale', 'sale1'],
            ['test_mode', '1', '01'],
            ['sale_auth', self::SALE_AUTH, strtoupper(self::SALE_AUTH)],
            ['cli_auth', self::CLI_AUTH, substr(self::CLI_AUTH, 1)],
            ['order_id', 'MDAwMDAwMDQy', 'ORDER*1'],
            ['order_id', 'order-42_A.1', str_repeat('1', 41)],
            ['card', '1234****', '***12345'],
            ['currency', '985', '0985'],
            ['amount', '0.50', '.50'],
            ['amount', '1250.00', '1250.000'],
            ['amount', '1250', '1250,00'],
            ['amount', '1250.5', '-1250.50'],
            ['date', '2026-12-15 10:00:00', '2026-12-15T10:00:00'],
            ['status', 'declined', 'correct '],
        ];
    }

    public function testMissingRequiredSaleFieldIsRejected()
    {
        $this->expectException(TException::class);
        $this->expectExceptionMessage('Missing card field: date');

        CardSign::notificationData(array_diff_key($this->sale([]), ['date' => true]));
    }

    public function testLegacyNotificationStillRequiresOrderId()
    {
        $this->expectException(TException::class);
        $this->expectExceptionMessage('Missing card field: order_id');

        CardSign::notificationData(array_diff_key($this->sale([]), ['order_id' => true]));
    }

    /** @param null|string $field field expected in the error message (null - any TException) */
    private function assertForgedNotificationRejected(array $post, $field)
    {
        $_SERVER['REMOTE_ADDR'] = self::TPAY_IP;
        $_POST = $post;

        $captured = $this->handle();

        $this->assertInstanceOf(TException::class, $captured['exception']);
        if (null !== $field) {
            $this->assertNotFalse(strpos($captured['exception']->getMessage(), $field), $captured['exception']->getMessage());
        }
        $this->assertSame('', $captured['output']);
    }

    /** @return array */
    private function handle()
    {
        return $this->capture(function () {
            return (new TestCardNotificationHandler())->handleNotification();
        });
    }

    /** @param string $field */
    private function expectInvalidField($field)
    {
        $this->expectException(TException::class);
        $this->expectExceptionMessage('Invalid card field: '.$field);
    }

    /** @return array */
    private function sale(array $override)
    {
        return array_merge([
            'type' => 'sale',
            'sale_auth' => self::SALE_AUTH,
            'order_id' => 'ORDER1',
            'card' => '****1111',
            'currency' => '985',
            'amount' => '10.00',
            'date' => '2026-12-15 10:00:00',
            'status' => 'correct',
        ], $override);
    }

    /**
     * Genuine notification: sign computed by Tpay over the fields as they are
     *
     * @return array
     */
    private function signed(array $post)
    {
        $data = '';
        foreach (['type', 'test_mode', 'sale_auth', 'sale_ref', 'order_id', 'cli_auth', 'card', 'currency', 'amount', 'date', 'status', 'reason'] as $field) {
            $data .= isset($post[$field]) ? $post[$field] : '';
        }
        $post['sign'] = sha1($data.TestCardNotificationHandler::VERIFICATION_CODE);

        return $post;
    }

    /** @return TestPaymentCard */
    private function card()
    {
        $card = new TestPaymentCard();
        $card->setAmount('12.50')->setCurrency(985);

        return $card;
    }

    /** @return array */
    private function signedResponse(array $override)
    {
        $response = array_merge([
            'result' => 1,
            'sale_auth' => self::SALE_AUTH,
            'card' => '****1111',
            'currency' => '985',
            'amount' => '12.50',
            'date' => '2026-12-15 10:00:00',
            'status' => 'correct',
        ], $override);
        $data = '';
        foreach (['test_mode', 'sale_auth', 'sale_ref', 'order_id', 'cli_auth', 'card', 'currency', 'amount', 'date', 'status', 'reason'] as $field) {
            $data .= isset($response[$field]) ? $response[$field] : '';
        }
        $response['sign'] = sha1($data.TestPaymentCard::VERIFICATION_CODE);

        return $response;
    }
}
