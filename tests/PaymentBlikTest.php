<?php

namespace Tpay\OriginApi\Tests;

use PHPUnit\Framework\TestCase;
use stdClass;
use Tpay\OriginApi\PaymentBlik;
use Tpay\OriginApi\Utilities\Util;

/**
 * BLIK payment results, including ERR82 with the list of the payer's BLIK applications.
 */
class PaymentBlikTest extends TestCase
{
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

    public function testErr82ReturnsApplicationsDecodedAsArrays()
    {
        $blik = new TestPaymentBlik();
        $blik->fakeResponse = [
            'result' => 0,
            'err' => 'ERR82',
            'availableUserApps' => [['label' => 'Bank A', 'key' => 'a1'], ['label' => 'Bank B', 'key' => 'b2']],
        ];

        $this->assertSame(
            [['label' => 'Bank A', 'key' => 'a1'], ['label' => 'Bank B', 'key' => 'b2']],
            $blik->handleBlikPayment(['code' => '123456', 'title' => 'TR-ABC-1'])
        );
    }

    public function testErr82ReturnsApplicationsDecodedAsObjects()
    {
        $app = new stdClass();
        $app->label = 'Bank A';
        $app->key = 'a1';
        $blik = new TestPaymentBlik();
        $blik->fakeResponse = ['result' => 0, 'err' => 'ERR82', 'availableUserApps' => [$app]];

        $this->assertSame([['label' => 'Bank A', 'key' => 'a1']], $blik->handleBlikPayment(['code' => '123456', 'title' => 'TR-ABC-1']));
    }

    public function testResultIsEvaluated()
    {
        $blik = new TestPaymentBlik();
        $blik->fakeResponse = ['result' => 1];
        $this->assertTrue($blik->handleBlikPayment(['code' => '123456', 'title' => 'TR-ABC-1']));

        $blik->fakeResponse = ['result' => 0, 'err' => 'ERR63'];
        $this->assertFalse($blik->handleBlikPayment(['code' => '123456', 'title' => 'TR-ABC-1']));

        $blik->fakeResponse = null;
        $this->assertFalse($blik->handleBlikPayment(['code' => '123456', 'title' => 'TR-ABC-1']));
    }
}

class TestPaymentBlik extends PaymentBlik
{
    /** @var mixed */
    public $fakeResponse;

    public function __construct()
    {
        $this->merchantId = 1010;
        $this->merchantSecret = 'secret';
        $this->trApiKey = 'api_key';
        $this->trApiPass = 'api_pass';
        parent::__construct();
    }

    public function requests($url, $params)
    {
        return $this->fakeResponse;
    }
}
