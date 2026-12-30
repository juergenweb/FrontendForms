<?php

declare(strict_types=1);

namespace FrontendForms\Tests\Unit;

use FrontendForms\EmailProtector;
use PHPUnit\Framework\TestCase;
use ProcessWire\FrontendForms;

use function ProcessWire\wire;

/**
 * FrontendForms::linkifyText(): web and email addresses in HTML texts for the website,
 * email addresses protected against spambots
 */
final class LinkifyTextTest extends TestCase
{
    private FrontendForms $module;

    protected function setUp(): void
    {
        $this->module = wire('modules')->get('FrontendForms');
    }

    private function linkify(string $html): string
    {
        return $this->module->linkifyText($html);
    }

    /**
     * All decoded mailto targets of the protected links in $html
     */
    private function targets(string $html): array
    {
        preg_match_all('/data-ff-mail="([^"]*)"/', $html, $m);
        return array_map(fn ($e) => strrev((string) base64_decode($e, true)), $m[1]);
    }

    // --- web addresses ---

    public function testWebAddressesOpenInANewTab(): void
    {
        $this->assertSame(
            '<p>See <a href="https://example.com/a" target="_blank" rel="noopener">https://example.com/a</a> and '
            . '<a href="https://www.example.at" target="_blank" rel="noopener">www.example.at</a>.</p>',
            $this->linkify('<p>See https://example.com/a and www.example.at.</p>')
        );
    }

    // --- email addresses ---

    public function testEmailAddressIsProtected(): void
    {
        $result = $this->linkify('<p>Write to info@example.com.</p>');

        $this->assertSame(
            '<p>Write to <a data-ff-mail="' . base64_encode(strrev('info@example.com')) . '"><span class="ff-mail-at">info [at] example.com</span></a>.</p>',
            $result
        );
        $this->assertSame(['info@example.com'], $this->targets($result));
    }

    public function testNoAddressInPlainTextInTheResult(): void
    {
        $html = '<p>Contact: office@example.com, <a href="mailto:privacy@example.com">privacy@example.com</a>, '
            . '<a href="mailto:dpo@example.com" title="Mail to dpo@example.com">our DPO (dpo@example.com)</a>, '
            . '<a href="mailto:Max%20Muster%20%3Cmax@example.com%3E?subject=Hi">Max</a></p>';
        $result = $this->linkify($html);

        $this->assertStringNotContainsString('@', $result);
        $this->assertStringNotContainsString('mailto:', $result);
        $this->assertStringNotContainsString(base64_encode('office@example.com'), $result);
        $this->assertSame(['office@example.com', 'privacy@example.com', 'dpo@example.com'], array_slice($this->targets($result), 0, 3));
    }

    public function testWithoutJavaScriptNameAtDomainIsShown(): void
    {
        $result = $this->linkify('info@example.at');
        $this->assertSame('info [at] example.at', strip_tags($result));
    }

    // --- existing links ---

    public function testExistingWebLinksStayUnchanged(): void
    {
        $html = '<a href="https://x.com" class="ext">https://x.com</a> <a href="/kontakt/">www.y.com info@y.com</a>';
        $this->assertSame($html, $this->linkify($html));
    }

    public function testExistingMailtoLinksAreProtectedAndKeepTheirText(): void
    {
        $result = $this->linkify('<a href="mailto:team@example.com?subject=Auskunft%20DSGVO" class="btn" id="m">Write to <strong>our team</strong></a>');

        $this->assertSame(
            '<a data-ff-mail="' . base64_encode(strrev('team@example.com?subject=Auskunft%20DSGVO')) . '" class="btn" id="m">Write to <strong>our team</strong></a>',
            $result
        );
    }

    public function testExistingMailtoLinkWithTheAddressAsTextShowsTheAddress(): void
    {
        $result = $this->linkify("<a href='mailto:team@example.com'>team@example.com</a>");

        $this->assertSame('<a data-ff-mail="' . base64_encode(strrev('team@example.com')) . '"><span class="ff-mail-at">team [at] example.com</span></a>', $result);
    }

    public function testAttributesStyleAndScriptStayUnchanged(): void
    {
        $html = '<style>a::after{content:"www.s.com"}</style><script>var m = "x@y.at", u = "https://j.com";</script>'
            . '<img alt="see https://y.com" src="https://z.com/a.png"><!-- info@c.com -->';
        $this->assertSame($html, $this->linkify($html));
    }

    // --- umlauts and special characters ---

    public function testUmlautsAndSpecialCharacters(): void
    {
        $result = $this->linkify('<p>Bäckerei Müller: info+web@bäckerei-müller.at &amp; www.müller.at/über?a=1&amp;b=2 – „Grüße“</p>');

        $this->assertSame(['info+web@bäckerei-müller.at'], $this->targets($result));
        $this->assertStringContainsString('<span class="ff-mail-at">info+web [at] bäckerei-müller.at</span>', $result);
        $this->assertStringContainsString(
            '<a href="https://www.müller.at/über?a=1&amp;b=2" target="_blank" rel="noopener">www.müller.at/über?a=1&amp;b=2</a>',
            $result
        );
        $this->assertStringStartsWith('<p>Bäckerei Müller: ', $result);
        $this->assertStringEndsWith(' – „Grüße“</p>', $result);
    }

    public function testEncodedAddressesAreDecodedCorrectly(): void
    {
        $result = $this->linkify('<a href="mailto:o&#39;brien@example.com">Mail</a> and <a href="mailto:j%C3%BCrgen@example.at">Jürgen</a>');

        $this->assertSame(["o'brien@example.com", 'jürgen@example.at'], $this->targets($result));
    }

    // --- calling it twice ---

    public function testCallingItTwiceDoesNotLinkTwice(): void
    {
        $html = '<p>info@example.com, https://example.com, <a href="mailto:a@b.at">Mail</a>, <a href="mailto:x@y.at">x@y.at</a></p>';
        $once = $this->linkify($html);

        $this->assertSame($once, $this->linkify($once));
        $this->assertSame(4, substr_count($once, '<a '));
    }

    // --- independent of the email setting, emails unchanged ---

    public function testIndependentOfTheEmailSetting(): void
    {
        $backup = $this->module->get('input_autolink');
        try {
            $this->module->set('input_autolink', 0);
            $off = $this->linkify('info@example.com https://example.com');
            $this->module->set('input_autolink', 1);
            $on = $this->linkify('info@example.com https://example.com');
        } finally {
            $this->module->set('input_autolink', $backup);
        }
        $this->assertSame($off, $on);
        $this->assertStringContainsString('data-ff-mail=', $off);
    }

    public function testLinkingInEmailsIsNotProtected(): void
    {
        // emails get plain mailto links (no JavaScript in emails)
        $this->assertSame('<a href="mailto:info@example.com">info@example.com</a>',
            \FrontendForms\MailAutoLinker::linkHtml('info@example.com'));
    }

    public function testEmptyAndPlainText(): void
    {
        $this->assertSame('', $this->linkify(''));
        $this->assertSame('<p>No address here &amp; there</p>', $this->linkify('<p>No address here &amp; there</p>'));
    }

    // --- script ---

    public function testScriptIsAddedOnceBeforeTheClosingBodyTag(): void
    {
        $url = $this->module->getMailProtectScriptUrl();
        $page = '<html><body><p>' . $this->linkify('info@example.com') . '</p></body></html>';

        $once = EmailProtector::injectScript($page, $url);
        $this->assertSame(1, substr_count($once, 'frontendforms-mailprotect.js'));
        $this->assertStringContainsString('<script src="' . htmlspecialchars($url) . '" defer></script></body>', $once);
        $this->assertSame($once, EmailProtector::injectScript($once, $url));
    }

    public function testScriptIsNotAddedWithoutProtectedAddresses(): void
    {
        $page = '<html><body><p><a href="https://x.com">x</a></p></body></html>';
        $this->assertSame($page, EmailProtector::injectScript($page, $this->module->getMailProtectScriptUrl()));
        // no full page (fe an Ajax response): nothing is added
        $fragment = $this->linkify('info@example.com');
        $this->assertSame($fragment, EmailProtector::injectScript($fragment, $this->module->getMailProtectScriptUrl()));
    }

    public function testScriptFileExistsAndUsesItsOwnAttributes(): void
    {
        $url = $this->module->getMailProtectScriptUrl();
        $this->assertMatchesRegularExpression('~/site/modules/FrontendForms/assets/js/frontendforms-mailprotect\.js\?v=\d+$~', $url);

        $js = (string) file_get_contents(dirname(__DIR__) . '/' . EmailProtector::SCRIPT_FILE);
        $this->assertStringContainsString('data-ff-mail', $js);
        $this->assertStringContainsString('MutationObserver', $js);
        $this->assertStringContainsString('window.FrontendFormsMailProtect', $js);
        $this->assertStringNotContainsString('data-mk', str_replace('(data-mk)', '', $js)); // TextformatterMkEmail
    }
}
