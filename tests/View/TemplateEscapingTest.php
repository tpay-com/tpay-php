<?php

namespace Tpay\OriginApi\Tests\View;

use PHPUnit\Framework\TestCase;
use Tpay\OriginApi\Tests\Fixtures\TestPaymentBasicForms;
use Tpay\OriginApi\Tests\Fixtures\TestPaymentCardForms;
use Tpay\OriginApi\Utilities\TException;
use Tpay\OriginApi\Utilities\Util;

/**
 * Tests of output encoding in src/View/Templates/*.php, the static files URL and field filters/validators.
 *
 * Every rendering test runs in a separate process.
 *
 * @runTestsInSeparateProcesses
 *
 * @preserveGlobalState disabled
 */
class TemplateEscapingTest extends TestCase
{
    const PAYLOAD = '"\'><script>alert(1)</script>&';

    /** @before */
    public function prepare()
    {
        Util::$loggingEnabled = false;
        Util::$libraryPath = null;
        Util::$customTemplateDirectory = null;
    }

    public function testGateDoesNotLoadScriptsFromProtocolRelativeRequestUri()
    {
        $_SERVER['REQUEST_URI'] = '//attacker.invalid/a/b';

        $html = (new TestPaymentCardForms())->getOnSiteCardForm('index.html');

        $this->assertHtmlNotContains('"\\/\\/attacker.invalid', $html);
        $this->assertHtmlContains('staticBaseUrl = "\\/attacker.invalid\\/a\\/b\\/..\\/..\\/src\\/"', $html);
        $this->assertHtmlContains("queue.push(staticBaseUrl + 'View/JS/jquery.min.js')", $html);
    }

    public function testStaticFilesUrlIgnoresBackslashWhitespaceAndQueryTricks()
    {
        foreach (['/\\attacker.invalid/x', "/\t/attacker.invalid/x", '///attacker.invalid/x'] as $uri) {
            $_SERVER['REQUEST_URI'] = $uri;
            $this->assertSame('/attacker.invalid/x/../../src/', Util::getDefaultStaticFilesUrl(), $uri);
        }
        $_SERVER['REQUEST_URI'] = '/shop/pay.php?x="><script>';
        $this->assertSame('/shop/pay.php/../../src/', Util::getDefaultStaticFilesUrl());
    }

    public function testGateEncodesRedirectPathAndRsaKeyInJavaScript()
    {
        Util::$libraryPath = '/static/"><script>alert(1)</script>/';

        $html = (new TestPaymentCardForms('rsa"key</script><script>alert(2)</script>'))
            ->getOnSiteCardForm("index.html');alert(document.cookie);//");

        $this->assertHtmlNotContains("alert(document.cookie);//'", $html);
        $this->assertHtmlNotContains("index.html');alert", $html);
        $this->assertHtmlNotContains('</script><script>alert(2)', $html);
        $this->assertHtmlNotContains('/static/"><script>', $html);
        $this->assertHtmlContains('redirectUrl = "index.html\\u0027);alert(document.cookie);\/\/",', $html);
        $this->assertHtmlContains('staticBaseUrl = "\\/static\\/\\u0022\\u003E\\u003Cscript\\u003Ealert(1)\\u003C\\/script\\u003E\\/",', $html);
        $this->assertNoInjectedMarkup($html);
    }

    public function testSavedCardFormEncodesCardData()
    {
        Util::$libraryPath = '/static/';
        $savedCards = [[
            'cardId' => '1" onmouseover="alert(1)',
            'shortCode' => '<img src=x onerror=alert(2)>',
            'vendor' => 'visa"><script>alert(3)</script>',
        ]];

        $html = (new TestPaymentCardForms())->getOnSiteCardForm('/pay" onsubmit="alert(4)', true, true, $savedCards);

        $this->assertHtmlNotContains('onmouseover="alert(1)', $html);
        $this->assertHtmlNotContains('<img src=x', $html);
        $this->assertHtmlNotContains('<script>alert(3)', $html);
        $this->assertHtmlNotContains('onsubmit="alert(4)', $html);
        $this->assertHtmlContains('value="1&quot; onmouseover=&quot;alert(1)"', $html);
        $this->assertNoInjectedMarkup($html);
    }

    public function testPaymentFormEncodesFieldValues()
    {
        Util::$libraryPath = '/static/';

        $html = (new TestPaymentBasicForms())->getTransactionForm([
            'amount' => 10.5,
            'description' => 'Order 1',
            'crc' => 'crc" data-injected="1',
            'payer_user_agent' => 'Mozilla" data-injected="1"><script>alert(1)</script>',
            'payer_ip' => '1.2.3.4"><b>',
            'return_url' => 'https://shop.example/ok?a=1&b=2',
            'phone' => '1"><b>x',
        ]);

        $this->assertHtmlNotContains('data-injected="1"', $html);
        $this->assertHtmlNotContains('<script>alert', $html);
        $this->assertHtmlContains('value="crc&quot; data-injected=&quot;1"', $html);
        $this->assertHtmlContains('value="https://shop.example/ok?a=1&amp;b=2"', $html);
        $this->assertNoInjectedMarkup($html);
    }

    public function testPhoneFilterRemovesEverythingExceptDigitsPlusAndSpace()
    {
        Util::$libraryPath = '/static/';

        $html = (new TestPaymentBasicForms())->getTransactionForm([
            'amount' => 10,
            'description' => 'Order 1',
            'phone' => '+48 123"<b>456',
        ]);

        $this->assertHtmlContains('name="phone"', $html);
        $this->assertHtmlContains('value="+48 123456"', $html);
    }

    public function testInvalidCountryCodeIsRejected()
    {
        $this->expectException(TException::class);
        $this->expectExceptionMessage('invalid country code');

        (new TestPaymentBasicForms())->getTransactionForm([
            'amount' => 10,
            'description' => 'Order 1',
            'country' => 'PL" data-injected="1',
        ]);
    }

    public function testValidCountryCodesAreAccepted()
    {
        Util::$libraryPath = '/static/';
        $forms = new TestPaymentBasicForms();

        $html = $forms->getTransactionForm(['amount' => 10, 'description' => 'Order 1', 'country' => 'PL']);
        $this->assertHtmlContains('value="PL"', $html);

        foreach (['pl', 'POL', 'DE'] as $code) {
            $config = $forms->prepareConfig(['amount' => 10, 'description' => 'Order 1', 'country' => $code]);
            $this->assertSame($code, $config['country']);
        }
    }

    public function testUrlWithQuotesIsRejected()
    {
        $this->expectException(TException::class);
        $this->expectExceptionMessage('contains illegal characters');

        (new TestPaymentBasicForms())->prepareConfig([
            'amount' => 10,
            'description' => 'Order 1',
            'return_url' => 'https://shop.example/ok?a="><script>alert(2)</script>',
        ]);
    }

    public function testUrlFilterIsAnchored()
    {
        $this->expectException(TException::class);
        $this->expectExceptionMessage('contains illegal characters');

        (new TestPaymentBasicForms())->prepareConfig([
            'amount' => 10,
            'description' => 'Order 1',
            'return_url' => 'javascript:alert(1)//https://shop.example/',
        ]);
    }

    public function testBankSelectionAndBlikFormsEncodeActionUrls()
    {
        Util::$libraryPath = '/static/';
        $forms = new TestPaymentBasicForms();

        $bank = $forms->getBankSelectionForm([], false, true, '/pay" onmouseover="alert(1)');
        $blik = $forms->getBlikSelectionForm('/blik" onmouseover="alert(2)');

        $this->assertHtmlNotContains('onmouseover="alert(1)', $bank);
        $this->assertHtmlNotContains('onmouseover="alert(2)', $blik);
        $this->assertHtmlContains('action="/pay&quot; onmouseover=&quot;alert(1)"', $bank);
        $this->assertNoInjectedMarkup($bank);
        $this->assertNoInjectedMarkup($blik);
    }

    public function testCardLinkBuilderEncodesValues()
    {
        $html = (new TestPaymentCardForms())->getCardPaymentLinkBuilderForm([
            'actionPath' => '/build" onmouseover="alert(1)',
            'currencies' => ['985\'><script>alert(2)</script>' => 'PLN<b>'],
            'languages' => ['pl\' onmouseover=\'alert(3)'],
        ]);

        $this->assertHtmlNotContains('onmouseover="alert(1)', $html);
        $this->assertHtmlNotContains('<script>alert(2)', $html);
        $this->assertHtmlNotContains("onmouseover='alert(3)", $html);
        $this->assertHtmlNotContains('PLN<b>', $html);
        $this->assertNoInjectedMarkup($html);
    }

    public function testEscapeHelpers()
    {
        $this->assertSame('&quot;&#039;&lt;&gt;&amp;', Util::escapeHtml('"\'<>&'));
        $this->assertSame('"\\u0022\\u0027\\u003C\/script\\u003E\\u0026"', Util::escapeJs('"\'</script>&'));
        $this->assertSame('', Util::escapeHtml(['array']));
    }

    public function testDangerousFormActionSchemesAreRemoved()
    {
        $forms = new TestPaymentCardForms();
        $html = $forms->getOnSiteCardForm("java\tscript:alert(1)");
        $this->assertHtmlNotContains('javascript:', $html);
        $this->assertHtmlContains('redirectUrl = "",', $html);
        $this->assertSame('', Util::sanitizeUrl('data:text/html,test'));
        $this->assertSame('', Util::sanitizeUrl('//example.invalid/path'));
        $this->assertSame('', Util::sanitizeUrl('/\\example.invalid/path'));
        $this->assertSame('', Util::sanitizeUrl('\\\\example.invalid/path'));
        $this->assertSame('/checkout?a=1&b=2', Util::sanitizeUrl('/checkout?a=1&b=2'));
        $this->assertSame('https://shop.example/checkout', Util::sanitizeUrl('https://shop.example/checkout'));
    }

    /**
     * No markup other than the template's own may appear: a raw "<script>" in the input is encoded.
     *
     * @param string $html
     */
    private function assertNoInjectedMarkup($html)
    {
        $this->assertHtmlNotContains('<script>alert', $html);
        $this->assertHtmlNotContains(self::PAYLOAD, $html);
    }

    /**
     * PHPUnit 5.7 / 9.6 compatible string assertions
     *
     * @param string $needle
     * @param string $haystack
     * @param string $message
     */
    private function assertHtmlContains($needle, $haystack, $message = '')
    {
        $this->assertTrue(false !== strpos($haystack, $needle), $message ?: sprintf('Failed asserting that HTML contains "%s"', $needle));
    }

    /**
     * @param string $needle
     * @param string $haystack
     * @param string $message
     */
    private function assertHtmlNotContains($needle, $haystack, $message = '')
    {
        $this->assertTrue(false === strpos($haystack, $needle), $message ?: sprintf('Failed asserting that HTML does not contain "%s"', $needle));
    }
}
