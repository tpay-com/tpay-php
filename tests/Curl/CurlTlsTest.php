<?php

namespace Tpay\OriginApi\Tests\Curl;

use PHPUnit\Framework\TestCase;
use Tpay\OriginApi\Curl\Curl;
use Tpay\OriginApi\Tests\Fixtures\TestCurlFactory;
use Tpay\OriginApi\Utilities\Util;

/**
 * Tests of the cURL TLS and verbose options.
 */
class CurlTlsTest extends TestCase
{
    /** @var array<string> */
    private $warnings = [];

    /** @var bool */
    private $loggingBackup;

    /** @before */
    public function captureWarnings()
    {
        $this->loggingBackup = Util::$loggingEnabled;
        Util::$loggingEnabled = false;
        $this->warnings = [];
        $warnings = &$this->warnings;
        set_error_handler(function ($errno, $errstr) use (&$warnings) {
            $warnings[] = $errstr;

            return true;
        }, E_USER_WARNING);
    }

    /** @after */
    public function restoreErrorHandler()
    {
        restore_error_handler();
        Util::$loggingEnabled = $this->loggingBackup;
    }

    public function testFreshCurlVerifiesPeerAndHostByDefault()
    {
        $options = (new Curl())->getOptionsArray();

        $this->assertTrue($options[CURLOPT_SSL_VERIFYPEER]);
        $this->assertSame(2, $options[CURLOPT_SSL_VERIFYHOST]);
        $this->assertSame([], $this->warnings);
    }

    public function testCurlCreatedBySdkForApiRequestsVerifiesTls()
    {
        $options = (new TestCurlFactory())->createCurlForTest()->getOptionsArray();

        $this->assertTrue($options[CURLOPT_SSL_VERIFYPEER]);
        $this->assertSame(2, $options[CURLOPT_SSL_VERIFYHOST]);
        $this->assertArrayNotHasKey(CURLOPT_CAINFO, $options);
        $this->assertSame([], $this->warnings);
    }

    public function testDisablingTlsVerificationIsExplicitAndRaisesWarning()
    {
        $factory = new TestCurlFactory();
        $factory->disableTlsVerification();

        $options = $factory->createCurlForTest()->getOptionsArray();

        $this->assertFalse($options[CURLOPT_SSL_VERIFYPEER]);
        $this->assertSame(0, $options[CURLOPT_SSL_VERIFYHOST]);
        $this->assertCount(1, $this->warnings);
        $this->assertStringHas('TLS certificate verification is DISABLED', $this->warnings[0]);
    }

    public function testDisableVerifyPeerAndVerifyHostZeroRaiseWarnings()
    {
        $curl = new Curl();
        $curl->disableVerifyPeer();
        $curl->setVerifyHost(0);

        $this->assertCount(2, $this->warnings);

        $curl->setVerifyHost(1);
        $options = $curl->getOptionsArray();
        $this->assertSame(2, $options[CURLOPT_SSL_VERIFYHOST]);
        $this->assertCount(2, $this->warnings);
    }

    public function testWarningIsLoggedWhenLoggingIsConfigured()
    {
        $dir = sys_get_temp_dir().'/tpay_tls_test_'.uniqid().'/';
        mkdir($dir);
        Util::$loggingEnabled = true;
        Util::$customLogPatch = $dir;

        try {
            (new Curl())->disableVerifyPeer();
            $files = glob($dir.'log_*.log');
            $this->assertCount(1, $files);
            $this->assertNotFalse(strpos(file_get_contents($files[0]), 'SECURITY WARNING'));
        } finally {
            Util::$customLogPatch = null;
            array_map('unlink', glob($dir.'*'));
            rmdir($dir);
            \Tpay\OriginApi\Utilities\Logger::disableLogging();
        }
    }

    public function testCustomCaBundleCanBeUsedInsteadOfDisablingVerification()
    {
        $factory = new TestCurlFactory();
        $factory->setCurlCaInfo('/etc/ssl/certs/ca-certificates.crt');

        $options = $factory->createCurlForTest()->getOptionsArray();

        $this->assertTrue($options[CURLOPT_SSL_VERIFYPEER]);
        $this->assertSame('/etc/ssl/certs/ca-certificates.crt', $options[CURLOPT_CAINFO]);
    }

    /** CURLOPT_VERBOSE is disabled by default. */
    public function testVerboseIsDisabledByDefault()
    {
        $this->assertFalse((new Curl())->getOptionsArray()[CURLOPT_VERBOSE]);
        $this->assertFalse((new TestCurlFactory())->createCurlForTest()->getOptionsArray()[CURLOPT_VERBOSE]);
    }

    public function testVerboseCanStillBeEnabledExplicitly()
    {
        $curl = new Curl();
        $curl->enableVerbose();

        $this->assertTrue($curl->getOptionsArray()[CURLOPT_VERBOSE]);
    }

    private function assertStringHas($needle, $haystack)
    {
        $this->assertNotFalse(strpos($haystack, $needle), $haystack);
    }
}
