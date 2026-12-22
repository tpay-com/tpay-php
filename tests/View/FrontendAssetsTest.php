<?php

namespace Tpay\OriginApi\Tests\View;

use PHPUnit\Framework\TestCase;

/**
 * Tests of the bundled frontend assets (jQuery version, bank channel rendering).
 */
class FrontendAssetsTest extends TestCase
{
    public function testBundledJqueryIsNotVulnerableVersion()
    {
        $header = fgets(fopen(__DIR__.'/../../src/View/JS/jquery.min.js', 'r'));

        $this->assertSame(1, preg_match('/jQuery v(\d+)\.(\d+)\.(\d+)/', $header, $version), $header);
        $this->assertTrue(
            version_compare($version[1].'.'.$version[2].'.'.$version[3], '3.5.0', '>='),
            'jQuery >= 3.5.0 required, found '.$version[0]
        );
    }

    public function testBundledJqueryIsUnmodifiedOfficialRelease()
    {
        // SRI hash of the official jquery-3.7.1.min.js (code.jquery.com / npm jquery@3.7.1 dist)
        $this->assertSame(
            '/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=',
            base64_encode(hash_file('sha256', __DIR__.'/../../src/View/JS/jquery.min.js', true))
        );
    }

    public function testTemplatesDoNotAssignToInnerHtml()
    {
        foreach (glob(__DIR__.'/../../src/View/Templates/*.php') as $template) {
            $this->assertSame(
                0,
                preg_match('/\.innerHTML\s*=|\.outerHTML\s*=|insertAdjacentHTML|document\.write/', file_get_contents($template)),
                basename($template).' writes HTML strings into the DOM'
            );
        }
    }

    public function testBlikHelpersHideElementsInsteadOfRerenderingThem()
    {
        foreach (['showHide.js', 'blikHandler.js'] as $name) {
            $content = file_get_contents(__DIR__.'/../../src/View/JS/'.$name);
            // re-rendering with innerHTML drops the click handlers of the bank tiles and buttons
            $this->assertSame(0, preg_match('/innerHTML|outerHTML|insertAdjacentHTML|document\.write/', $content), $name);
        }
        $this->assertNotFalse(strpos(file_get_contents(__DIR__.'/../../src/View/JS/showHide.js'), 'style.display'));
        $this->assertSame(0, preg_match('/"GET"/', file_get_contents(__DIR__.'/../../src/View/JS/blikHandler.js')));
    }

    public function testBankSelectionBuildsDomNodesAndValidatesLogoUrl()
    {
        foreach (['bankSelection.php', 'bankSelectionSimple.php'] as $name) {
            $content = file_get_contents(__DIR__.'/../../src/View/Templates/'.$name);
            $this->assertNotFalse(strpos($content, 'textContent'), $name);
            $this->assertNotFalse(strpos($content, 'isSafeLogoUrl(logoSrc)'), $name);
            $this->assertNotFalse(strpos($content, "(int) \$data['merchant_id']"), $name);
        }
    }
}
