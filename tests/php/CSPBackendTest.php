<?php

namespace Springtimesoft\CSPSuite\Tests;

use Silverstripe\CSP\CSPMiddleware;
use Silverstripe\CSP\Nonce\NonceGenerator;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\SapphireTest;
use Springtimesoft\CSPSuite\Requirements\CSPBackend;

/**
 * Covers this module's override of the CSP backend: nonces on external file tags, plus silverstripeltd/silverstripe-csp's
 * own inline script tests, re-run here because includeInHTML() and the script attribute tracking are copied from it.
 */
class CSPBackendTest extends SapphireTest
{
    protected $usesDatabase = false;

    private const TEMPLATE = '<head></head><body></body>';

    protected function setUp(): void
    {
        parent::setUp();

        Config::modify()->set(CSPMiddleware::class, 'sri_enabled', false);
    }

    public function testExternalScriptGetsNonce()
    {
        $nonce = NonceGenerator::get();

        $backend = CSPBackend::create();
        $backend->javascript('springtimesoft/silverstripe-csp-suite: tests/php/example.js');

        $html = $backend->includeInHTML(self::TEMPLATE);

        $script = $this->getFirstElement($html, 'script');
        $this->assertStringContainsString('example.js', $script->getAttribute('src'));
        $this->assertSame($nonce, $script->getAttribute('nonce'));
    }

    public function testCssLinkGetsNonce()
    {
        $nonce = NonceGenerator::get();

        $backend = CSPBackend::create();
        $backend->css('springtimesoft/silverstripe-csp-suite: tests/php/example.css');

        $html = $backend->includeInHTML(self::TEMPLATE);

        $link = $this->getFirstElement($html, 'link');
        $this->assertStringContainsString('example.css', $link->getAttribute('href'));
        $this->assertSame($nonce, $link->getAttribute('nonce'));
    }

    public function testContentWithoutHeadIsUntouched()
    {
        $backend = CSPBackend::create();
        $backend->javascript('springtimesoft/silverstripe-csp-suite: tests/php/example.js');

        $content = '<p>no head tag here</p>';

        $this->assertSame($content, $backend->includeInHTML($content));
    }

    public function testCustomScriptAttributesAreKept()
    {
        $nonce = NonceGenerator::get();

        $backend = CSPBackend::create();
        $backend->customScriptWithAttributes('alert(1);', ['type' => 'module', 'data-test' => 'one'], 'module');
        $backend->customScriptWithAttributes('alert(2);', ['async' => true]);

        $html = $backend->includeInHTML(self::TEMPLATE);

        $expected = <<<HTML
        <head></head><body><script type="module" data-test="one" nonce="$nonce">//<![CDATA[
        alert(1);
        //]]></script>
        <script type="application/javascript" async nonce="$nonce">//<![CDATA[
        alert(2);
        //]]></script>
        </body>
        HTML;

        $this->assertSame($expected, $html);
    }

    public function testCustomScriptReplacesAttributes()
    {
        $nonce = NonceGenerator::get();

        $backend = CSPBackend::create();
        $backend->customScriptWithAttributes('alert(1);', ['type' => 'module'], 'replaced');
        $backend->customScript('alert(2);', 'replaced');

        $html = $backend->includeInHTML(self::TEMPLATE);

        $this->assertStringContainsString('<script type="application/javascript" nonce="' . $nonce . '">', $html);
        $this->assertStringNotContainsString('type="module"', $html);
    }

    public function testNonceCannotBeOverridden()
    {
        $nonce = NonceGenerator::get();

        $backend = CSPBackend::create();
        $backend->customScriptWithAttributes('alert(1);', ['nonce' => 'not-the-nonce']);

        $html = $backend->includeInHTML(self::TEMPLATE);

        $this->assertStringContainsString('nonce="' . $nonce . '"', $html);
        $this->assertStringNotContainsString('not-the-nonce', $html);
    }

    public function testCustomScriptsAndCSSKeepTheFrameworkReturnType()
    {
        $backend = CSPBackend::create();
        $backend->customScript('alert(1);', 'script');
        $backend->customCSS('p { height: 0; }', 'style');

        $this->assertSame(['script' => 'alert(1);'], $backend->getCustomScripts());
        $this->assertSame(['style' => 'p { height: 0; }'], $backend->getCustomCSS());
    }

    private function getFirstElement(string $html, string $tagName): \DOMElement
    {
        $document = new \DOMDocument();
        $document->loadHTML($html);

        $elements = $document->getElementsByTagName($tagName);
        $this->assertGreaterThan(0, $elements->length, "Expected a <{$tagName}> tag in the HTML output");

        return $elements->item(0);
    }
}
