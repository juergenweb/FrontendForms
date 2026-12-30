<?php

declare(strict_types=1);

namespace FrontendForms\Tests\Unit;

use FrontendForms\Form;
use FrontendForms\MailAutoLinker;
use FrontendForms\MailTemplateRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ProcessWire\FrontendForms;
use ProcessWire\HookEvent;
use ProcessWire\WireMail;

use function ProcessWire\wire;

/**
 * Automatic linking of web and email addresses in HTML mails:
 * MailAutoLinker, the module setting input_autolink and $mail->autoLink()
 */
final class MailAutoLinkTest extends TestCase
{
    private string $captureHookId = '';
    private array $sentBodies = [];
    private array $sentTexts = [];

    protected function setUp(): void
    {
        MailTemplateRenderer::resetState();
        $this->sentBodies = [];
        $this->sentTexts = [];
        $this->captureHookId = wire()->addHookBefore('WireMail::send', function (HookEvent $event) {
            $event->replace = true;
            $event->return = 1;
            $this->sentBodies[] = (string) $event->object->bodyHTML;
            $this->sentTexts[] = (string) $event->object->body;
        }, ['priority' => 10000]);
    }

    protected function tearDown(): void
    {
        wire()->removeHook($this->captureHookId);
        MailTemplateRenderer::resetState();
    }

    private function link(string $html): string
    {
        return MailAutoLinker::linkHtml($html);
    }

    // --- web addresses ---

    public function testHttpAndHttpsBecomeLinks(): void
    {
        $this->assertSame('Visit <a href="https://example.com/a">https://example.com/a</a> now',
            $this->link('Visit https://example.com/a now'));
        $this->assertSame('Visit <a href="http://example.com">http://example.com</a> now',
            $this->link('Visit http://example.com now'));
    }

    public function testWwwGetsHttpsAsTarget(): void
    {
        $this->assertSame('See <a href="https://www.example.at/path">www.example.at/path</a>',
            $this->link('See www.example.at/path'));
        $this->assertSame('<a href="https://WWW.Example.com">WWW.Example.com</a>', $this->link('WWW.Example.com'));
    }

    public function testIncompleteAddressesStayText(): void
    {
        foreach (['www. alone', 'www.x', 'http:// alone', 'https://'] as $text) {
            $this->assertSame($text, $this->link($text), $text);
        }
    }

    // --- email addresses ---

    public function testEmailAddressesBecomeMailtoLinks(): void
    {
        $this->assertSame('Write to <a href="mailto:max.muster+news@example.co.at">max.muster+news@example.co.at</a>.',
            $this->link('Write to max.muster+news@example.co.at.'));
    }

    public function testInvalidEmailAddressesStayText(): void
    {
        foreach (['user@localhost', 'e-mail@x', '@example.com', 'a..b@example.com'] as $text) {
            $this->assertSame($text, $this->link($text), $text);
        }
    }

    // --- only visible text in the body ---

    public function testExistingLinksAreNotChanged(): void
    {
        $html = 'Read <a href="https://x.com" title="www.y.com">https://x.com or info@x.com</a> here';
        $this->assertSame($html, $this->link($html));
    }

    public function testAttributesAreNotChanged(): void
    {
        $html = '<img alt="see https://y.com and a@b.at" src="https://z.com/a.png"><p data-x=\'www.q.com\'>text</p>';
        $this->assertSame($html, $this->link($html));
    }

    public function testAttributeWithGreaterThanSignIsNotChanged(): void
    {
        $html = '<img alt="a > https://evil.com" src="x.png"> text';
        $this->assertSame($html, $this->link($html));
    }

    public function testStyleScriptCommentsAndHeadAreNotChanged(): void
    {
        $html = '<html><head><title>https://h.com</title><style>a{background:url(https://s.com/x.png)} /* a@b.at */</style></head>'
            . '<body><!-- https://c.com --><script>var u = "https://j.com"; if (a < b) {}</script>'
            . '<!--[if mso]><p>https://mso.com</p><![endif]--><p>https://b.com</p></body></html>';

        $expected = str_replace('<p>https://b.com</p>', '<p><a href="https://b.com">https://b.com</a></p>', $html);
        $this->assertSame($expected, $this->link($html));
    }

    public function testOnlyTheBodyIsChangedIfThereIsOne(): void
    {
        $html = '<html><head><meta name="x" content="y"></head>https://outside.com<body>https://inside.com</body></html>';
        $this->assertSame(
            '<html><head><meta name="x" content="y"></head>https://outside.com<body><a href="https://inside.com">https://inside.com</a></body></html>',
            $this->link($html)
        );
    }

    public function testFormControlsAreNotChanged(): void
    {
        $html = '<textarea>https://t.com</textarea><button>www.b.com</button><select><option>a@b.at</option></select>';
        $this->assertSame($html, $this->link($html));
    }

    // --- punctuation and brackets ---

    #[DataProvider('punctuationProvider')]
    public function testPunctuationAtTheEndDoesNotBelongToTheLink(string $text, string $address, string $after): void
    {
        $href = str_starts_with($address, 'www.') ? 'https://' . $address : $address;
        $this->assertSame('X <a href="' . $href . '">' . $address . '</a>' . $after, $this->link('X ' . $address . $after));
    }

    public static function punctuationProvider(): array
    {
        $cases = [];
        foreach (['.', ',', ';', ':', '!', '?', '...', '?!', "'"] as $p) {
            $cases['url ' . $p] = ['', 'https://example.com/x', $p];
        }
        $cases['www.'] = ['', 'www.example.com', '.'];
        return $cases;
    }

    public function testClosingBracketsAtTheEndDoNotBelongToTheLink(): void
    {
        $this->assertSame('(see <a href="https://example.com/a">https://example.com/a</a>).',
            $this->link('(see https://example.com/a).'));
        $this->assertSame('[<a href="https://example.com">https://example.com</a>]', $this->link('[https://example.com]'));
        $this->assertSame('(<a href="mailto:info@example.com">info@example.com</a>)', $this->link('(info@example.com)'));
    }

    public function testBracketsInsideTheAddressStay(): void
    {
        $this->assertSame(
            'Wiki <a href="https://en.wikipedia.org/wiki/Foo_(bar)">https://en.wikipedia.org/wiki/Foo_(bar)</a>, ok',
            $this->link('Wiki https://en.wikipedia.org/wiki/Foo_(bar), ok')
        );
        $this->assertSame(
            '(<a href="https://en.wikipedia.org/wiki/Foo_(bar)">https://en.wikipedia.org/wiki/Foo_(bar)</a>)',
            $this->link('(https://en.wikipedia.org/wiki/Foo_(bar))')
        );
    }

    // --- entities ---

    public function testEntitiesInAddressesAreNotEscapedTwice(): void
    {
        $this->assertSame(
            'Go to <a href="https://example.com/x?a=1&amp;b=2">https://example.com/x?a=1&amp;b=2</a>; then',
            $this->link('Go to https://example.com/x?a=1&amp;b=2; then')
        );
    }

    public function testEntitiesAroundAddressesAreNotPartOfTheLink(): void
    {
        $this->assertSame(
            '&quot;<a href="https://example.com">https://example.com</a>&quot; and &lt;<a href="mailto:a@b.at">a@b.at</a>&gt; '
            . '<a href="https://example.com/x">https://example.com/x</a>&nbsp;next',
            $this->link('&quot;https://example.com&quot; and &lt;a@b.at&gt; https://example.com/x&nbsp;next')
        );
    }

    public function testQuotesInTheAddressCannotBreakTheHrefAttribute(): void
    {
        $result = $this->link('https://example.com/a&#039;b');
        $this->assertSame('<a href="https://example.com/a&#039;b">https://example.com/a&#039;b</a>', $result);
    }

    public function testTextWithoutAddressIsUnchanged(): void
    {
        $html = '<p>Preis: 5.00&nbsp;EUR &amp; mehr</p>';
        $this->assertSame($html, $this->link($html));
    }

    // --- no other protocols ---

    public function testOtherProtocolsAreNotLinked(): void
    {
        foreach (['ftp://files.example.com', 'ftp://www.example.com', 'ftp://user@host.com', 'javascript:alert(1)',
                     'file:///etc/passwd', 'data:text/html,hi', 'news:comp.lang', 'xhttps://example.com'] as $text) {
            $this->assertSame($text, $this->link($text), $text);
        }
    }

    // --- modes ---

    public function testNormalizeMode(): void
    {
        $this->assertSame('on', MailAutoLinker::normalizeMode('on'));
        $this->assertSame('off', MailAutoLinker::normalizeMode(' OFF '));
        $this->assertSame('inherit', MailAutoLinker::normalizeMode('inherit'));
        foreach (['yes', '', 'none', 1, null, []] as $invalid) {
            $this->assertSame('inherit', MailAutoLinker::normalizeMode($invalid), var_export($invalid, true));
        }
    }

    public function testAutoLinkMethodReturnsTheMailAndStoresTheMode(): void
    {
        $mail = new WireMail();
        $this->assertSame($mail, $mail->autoLink('on'));
        $this->assertSame('on', $mail->get(MailAutoLinker::MAIL_PROPERTY));
        $mail->autoLink('nonsense');
        $this->assertSame('inherit', $mail->get(MailAutoLinker::MAIL_PROPERTY));
        $mail->autoLink();
        $this->assertSame('inherit', $mail->get(MailAutoLinker::MAIL_PROPERTY));
    }

    public function testDefaultSettingIsOff(): void
    {
        $this->assertSame(0, FrontendForms::getDefaultData()['input_autolink']);
    }

    // --- sending (global setting and per mail) ---

    /**
     * Send a mail of a submitted form with the given global setting, mail mode and template
     */
    private function send(bool $global, ?string $mode, string $template = 'template_1.html', ?string $textBody = null): string
    {
        $form = new Form('autolink-' . md5(uniqid('', true)));
        $config = new \ReflectionProperty(Form::class, 'frontendforms');
        $config->setValue($form, array_merge($config->getValue($form), ['input_autolink' => $global ? 1 : 0]));
        (new \ReflectionProperty(Form::class, 'mailTemplateRenderer'))->getValue($form)->init($template);
        MailTemplateRenderer::markSubmitted($form);

        $mail = new WireMail();
        $mail->to('test@example.com');
        $mail->subject('Test');
        $mail->bodyHTML('<p>Web: https://example.com/a?b=1&amp;c=2, Mail: info@example.com.</p>');
        if ($textBody !== null) {
            $mail->body($textBody);
        }
        if ($mode !== null) {
            $mail->autoLink($mode);
        }
        $mail->send();
        return (string) end($this->sentBodies);
    }

    private function assertLinked(string $html, string $message = ''): void
    {
        $this->assertStringContainsString('<a href="https://example.com/a?b=1&amp;c=2">https://example.com/a?b=1&amp;c=2</a>,', $html, $message);
        $this->assertStringContainsString('<a href="mailto:info@example.com">info@example.com</a>.', $html, $message);
    }

    private function assertNotLinked(string $html, string $message = ''): void
    {
        $this->assertStringNotContainsString('<a href="https://example.com/a', $html, $message);
        $this->assertStringNotContainsString('mailto:info@example.com', $html, $message);
        $this->assertStringContainsString('https://example.com/a?b=1&amp;c=2', $html, $message);
    }

    public static function modeProvider(): array
    {
        return [
            'global off, no call' => [false, null, false],
            'global off, inherit' => [false, 'inherit', false],
            'global off, on' => [false, 'on', true],
            'global off, off' => [false, 'off', false],
            'global off, invalid' => [false, 'yes', false],
            'global on, no call' => [true, null, true],
            'global on, inherit' => [true, 'inherit', true],
            'global on, on' => [true, 'on', true],
            'global on, off' => [true, 'off', false],
            'global on, invalid' => [true, 'yes', true],
        ];
    }

    #[DataProvider('modeProvider')]
    public function testGlobalSettingAndPerMailOverride(bool $global, ?string $mode, bool $linked): void
    {
        $html = $this->send($global, $mode);
        $linked ? $this->assertLinked($html) : $this->assertNotLinked($html);
    }

    public static function templateProvider(): array
    {
        $templates = ['none' => ['none']];
        foreach (glob(dirname(__DIR__) . '/email-templates/*.html') as $file) {
            $templates[basename($file)] = [basename($file)];
        }
        return $templates;
    }

    /**
     * Every template: the addresses in the body are linked, the rest of the template stays
     * exactly as without linking
     */
    #[DataProvider('templateProvider')]
    public function testWorksWithEveryTemplate(string $template): void
    {
        $off = $this->send(false, null, $template);
        $on = $this->send(true, null, $template);

        $this->assertLinked($on, $template);
        $this->assertNotLinked($off, $template);
        // remove the links the linker adds (an <a> without other attributes around its own address)
        // - also visible addresses of the template itself (fe the domain in the footer) are linked
        $strip = fn (string $html) => preg_replace('~<a href="(?:mailto:|https://(?=www\.))?([^"]*)">\1</a>~i', '$1', $html);
        $this->assertSame($strip($off), $strip($on), $template . ': only the addresses may change');
    }

    public function testTextVersionStaysUnchanged(): void
    {
        $this->send(true, 'on', 'template_1.html', 'Web: https://example.com/a Mail: info@example.com');
        $this->assertSame('Web: https://example.com/a Mail: info@example.com', (string) end($this->sentTexts));

        // derived text version (no body set): no markup of the links
        $this->send(true, 'on');
        $text = (string) end($this->sentTexts);
        $this->assertStringNotContainsString('<a ', $text);
        $this->assertStringNotContainsString('mailto:', $text);
    }

    public function testMailsNotBelongingToFrontendFormsStayUntouched(): void
    {
        $mail = new WireMail();
        $mail->to('test@example.com');
        $mail->bodyHTML('<p>https://example.com</p>');
        $mail->autoLink('on');
        $mail->send();

        $this->assertSame('<p>https://example.com</p>', (string) end($this->sentBodies));
    }

    public function testMailSentTwiceIsLinkedOnlyOnce(): void
    {
        $form = new Form('autolink-twice');
        (new \ReflectionProperty(Form::class, 'mailTemplateRenderer'))->getValue($form)->init('none');
        MailTemplateRenderer::markSubmitted($form);
        $mail = new WireMail();
        $mail->to('test@example.com');
        $mail->bodyHTML('<p>https://example.com</p>');
        $mail->autoLink('on');
        $mail->send();
        $mail->send();

        $this->assertSame('<p><a href="https://example.com">https://example.com</a></p>', (string) end($this->sentBodies));
        $this->assertSame(1, substr_count((string) end($this->sentBodies), '<a '));
    }

    public function testPhpMailerBodyIsLinked(): void
    {
        require_once __DIR__ . '/Fixtures/WireMailPHPMailer.php';
        $mail = new \FrontendForms\Tests\Fixtures\WireMailPHPMailer();
        $mail->set('Body', '<p>https://example.com</p>');
        $mail->body('https://example.com');

        MailAutoLinker::apply($mail, true);

        $this->assertSame('<p><a href="https://example.com">https://example.com</a></p>', $mail->get('Body'));
        $this->assertSame('https://example.com', $mail->body);
    }

    public function testPlainTextMailGetsLinksOnlyInTheHtmlVersion(): void
    {
        $form = new Form('autolink-plain');
        $config = new \ReflectionProperty(Form::class, 'frontendforms');
        $config->setValue($form, array_merge($config->getValue($form), ['input_autolink' => 1]));
        (new \ReflectionProperty(Form::class, 'mailTemplateRenderer'))->getValue($form)->init('template_1.html');
        MailTemplateRenderer::markSubmitted($form);

        $mail = new WireMail();
        $mail->to('test@example.com');
        $mail->subject('Test');
        $mail->body('Visit www.example.com & write to info@example.com');
        $mail->send();

        $this->assertStringContainsString('<a href="https://www.example.com">www.example.com</a> & write to <a href="mailto:info@example.com">info@example.com</a>', (string) end($this->sentBodies));
        $this->assertSame('Visit www.example.com & write to info@example.com', (string) end($this->sentTexts));
    }

    public function testConfigFieldIsACheckboxNextToTheEmailTemplate(): void
    {
        $module = wire('modules')->get('FrontendForms');
        foreach (['password_field' => wire('fields')->get('pass'), 'password_object' => new \ProcessWire\InputfieldPassword()] as $name => $value) {
            (new \ReflectionProperty(FrontendForms::class, $name))->setValue($module, $value);
        }
        $wrapper = new \ProcessWire\InputfieldWrapper();
        $module->getModuleConfigInputfields($wrapper);
        $field = $wrapper->getChildByName('input_autolink');

        $this->assertNotNull($field);
        $this->assertSame('InputfieldCheckbox', $field->className());
        $this->assertSame($wrapper->getChildByName('input_emailTemplate')->getParent(), $field->getParent());
        $this->assertStringContainsString('autoLink()', (string) $field->notes);
    }
}
