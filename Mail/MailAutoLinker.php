<?php
declare(strict_types=1);

namespace FrontendForms;

/*
 * Makes web addresses and email addresses in HTML mails clickable
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: MailAutoLinker.php
 * Created: 30.12.2026
 *
 * - http://, https:// and www. (target: https://) become links, email addresses become mailto links
 * - only visible text inside the body is changed: never existing links, attributes, comments,
 *   style or script blocks, the head or form controls
 * - punctuation and closing brackets at the end do not belong to the link, brackets inside the
 *   address stay (fe https://en.wikipedia.org/wiki/Foo_(bar))
 * - HTML entities like &amp; are handled correctly: the link text keeps the original markup,
 *   the href attribute is built from the decoded address - nothing is escaped twice
 * - no other protocols (ftp:, javascript:, ...) are linked
 *
 * The HTML is not parsed into a DOM (that would reformat the mail template), but split into
 * tags, comments and text - everything except the changed text stays byte-identical.
 */

use ProcessWire\WireMail;

class MailAutoLinker
{

    public const MODES = ['inherit', 'on', 'off'];

    // property of the WireMail object, set via $mail->autoLink()
    public const MAIL_PROPERTY = 'ff_autolink';

    // elements whose content is never changed
    protected const SKIP_ELEMENTS = ['a', 'style', 'script', 'head', 'title', 'textarea', 'button', 'select', 'option', 'noscript', 'template', 'svg', 'math'];

    // decoded characters that end an address
    protected const STOP_CHARS = ['<', '>', '"', '`'];

    // decoded characters that do not belong to the end of an address
    protected const TRAILING_PUNCTUATION = ['.', ',', ';', ':', '!', '?', "'"];

    protected const BRACKETS = [')' => '(', ']' => '[', '}' => '{'];

    /**
     * Convert the value of $mail->autoLink() into a valid mode - invalid values count as 'inherit'
     * @param mixed $mode
     * @return string
     */
    public static function normalizeMode(mixed $mode): string
    {
        if (is_bool($mode)) {
            return $mode ? 'on' : 'off';
        }
        $mode = is_string($mode) ? strtolower(trim($mode)) : '';
        return in_array($mode, self::MODES, true) ? $mode : 'inherit';
    }

    /**
     * Should the addresses of this mail be linked?
     * @param WireMail $mail
     * @param bool $globalSetting - the setting of the module configuration
     * @return bool
     */
    public static function isEnabled(WireMail $mail, bool $globalSetting): bool
    {
        return match (self::normalizeMode($mail->get(self::MAIL_PROPERTY))) {
            'on' => true,
            'off' => false,
            default => $globalSetting,
        };
    }

    /**
     * Link the addresses in the HTML version of a mail (bodyHTML, or Body for WireMailPHPMailer)
     * The text version stays unchanged.
     * @param WireMail $mail
     * @param bool $globalSetting
     * @return void
     */
    public static function apply(WireMail $mail, bool $globalSetting): void
    {
        if (!self::isEnabled($mail, $globalSetting)) {
            return;
        }
        if ($mail->className() === 'WireMailPHPMailer') {
            $html = (string)$mail->get('Body');
            if ($html !== '') {
                $mail->set('Body', self::linkHtml($html));
            }
            return;
        }
        $html = (string)$mail->get('bodyHTML');
        if ($html !== '') {
            $mail->bodyHTML(self::linkHtml($html));
        }
    }

    /**
     * Link all addresses inside the visible text of an HTML string
     *
     * $options (all optional) - used for the website output (FrontendForms::linkifyText()):
     * - 'url' => callable(string $href, string $rawText): string - markup of a web link
     * - 'email' => callable(string $address, string $rawText): string - markup of an email link
     * - 'mailto' => callable(string $openTag, string $innerHtml): string - replacement for an existing
     *   <a href="mailto:..."> link (without this option existing links stay unchanged)
     * $address and $href are decoded, $rawText is the original (encoded) text of the address.
     *
     * @param string $html
     * @param array $options
     * @return string
     */
    public static function linkHtml(string $html, array $options = []): string
    {
        $parts = preg_split('/(<!--.*?-->|<![^>]*>|<\?.*?\?>|<\/?[a-zA-Z](?:[^>"\']|"[^"]*"|\'[^\']*\')*>)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $html;
        }

        // with a body element only its content is changed
        $inBody = !preg_match('/<body\b/i', $html);
        $skipUntil = null; // name of the element whose closing tag ends the skipped area
        $mailto = null; // existing mailto link, which is collected for the 'mailto' callback

        $out = '';
        foreach ($parts as $i => $part) {
            if ($mailto !== null) { // inside an existing mailto link
                if ($i % 2 === 1 && preg_match('/^<\/a\s*>/i', $part)) {
                    $out .= $options['mailto']($mailto[0], $mailto[1]);
                    $mailto = null;
                } else {
                    $mailto[1] .= $part;
                }
                continue;
            }
            if ($i % 2 === 1 && $inBody && $skipUntil === null && isset($options['mailto'])
                && preg_match('/^<a\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*\bhref\s*=\s*(["\']?)\s*mailto:/i', $part)) {
                $mailto = [$part, ''];
                continue;
            }
            if ($i % 2 === 1) { // tag or comment
                $out .= $part;
                if (!preg_match('/^<(\/?)([a-zA-Z][a-zA-Z0-9-]*)/', $part, $m)) {
                    continue; // comment, doctype, processing instruction
                }
                $closing = $m[1] === '/';
                $name = strtolower($m[2]);
                if ($skipUntil !== null) {
                    if ($closing && $name === $skipUntil) {
                        $skipUntil = null;
                    }
                    continue;
                }
                if ($name === 'body') {
                    $inBody = !$closing;
                } elseif (!$closing && in_array($name, self::SKIP_ELEMENTS, true) && !str_ends_with(rtrim($part, '> '), '/')) {
                    $skipUntil = $name;
                }
                continue;
            }
            $out .= ($inBody && $skipUntil === null && $part !== '') ? self::linkText($part, $options) : $part;
        }
        if ($mailto !== null) { // mailto link without closing tag: keep it as it was
            $out .= $mailto[0] . $mailto[1];
        }
        return $out;
    }

    /**
     * Link the addresses inside a piece of HTML text (no tags; may contain entities)
     * @param string $text
     * @param array $options - 'url' and 'email' callbacks, see linkHtml()
     * @return string
     */
    public static function linkText(string $text, array $options = []): string
    {
        // quick check: nothing to do
        if (stripos($text, 'http') === false && stripos($text, 'www.') === false && !str_contains($text, '@')) {
            return $text;
        }

        // letters of all languages are allowed (fe info@bäckerei-müller.at)
        $label = '[\p{L}\p{N}](?:[\p{L}\p{N}-]*[\p{L}\p{N}])?';
        $pattern = '~(?<![\w@./\-+%&])(?:'
            . '(?<url>(?:https?://|www\.)[^\s<>"]+)'
            . '|(?<email>[\p{L}\p{N}._%+\-]+@' . $label . '(?:\.' . $label . ')*\.\p{L}{2,})(?![\w\-@])'
            . ')~iu';

        return (string)preg_replace_callback($pattern, function (array $m) use ($options): string {
            if (($m['email'] ?? '') !== '') {
                $email = $m['email'];
                if (str_starts_with($email, '.') || str_contains($email, '..')) {
                    return $email;
                }
                $address = html_entity_decode($email, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (isset($options['email'])) {
                    return $options['email']($address, $email);
                }
                return '<a href="' . htmlspecialchars('mailto:' . $address, ENT_QUOTES, 'UTF-8') . '">' . $email . '</a>';
            }
            [$raw, $rest] = self::splitUrl($m['url']);
            $decoded = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $href = preg_match('~^https?://~i', $decoded) ? $decoded : 'https://' . $decoded;
            $host = parse_url($href, PHP_URL_HOST);
            if (!is_string($host) || $host === '' || (stripos($decoded, 'www.') === 0 && !str_contains(substr($host, 4), '.'))) {
                return $m['url']; // no valid address
            }
            if (isset($options['url'])) {
                return $options['url']($href, $raw) . $rest;
            }
            return '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '">' . $raw . '</a>' . $rest;
        }, $text);
    }

    /**
     * Split a raw URL candidate into the part that belongs to the link and the rest
     * (trailing punctuation, unbalanced closing brackets, entities for quotes, spaces,...)
     * Works on units (single characters or entities), so entities are never cut in half.
     * @param string $candidate
     * @return array [link part, rest] - both still in the original (encoded) form
     */
    protected static function splitUrl(string $candidate): array
    {
        preg_match_all('/&(?:#[0-9]+|#x[0-9a-f]+|[a-z][a-z0-9]*);|./isu', $candidate, $m);
        $units = [];
        foreach ($m[0] as $raw) {
            $units[] = [$raw, html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8')];
        }

        // an entity for a space, quote or angle bracket ends the address
        foreach ($units as $i => [$raw, $char]) {
            if (in_array($char, self::STOP_CHARS, true) || preg_match('/^\s$/u', $char)) {
                $units = array_slice($units, 0, $i);
                break;
            }
        }

        // remove punctuation and unbalanced closing brackets at the end
        while ($units) {
            $char = end($units)[1];
            if (in_array($char, self::TRAILING_PUNCTUATION, true)) {
                array_pop($units);
                continue;
            }
            if (isset(self::BRACKETS[$char])) {
                $chars = array_column($units, 1);
                $open = count(array_keys($chars, self::BRACKETS[$char], true));
                $close = count(array_keys($chars, $char, true));
                if ($close > $open) {
                    array_pop($units);
                    continue;
                }
            }
            break;
        }

        $link = implode('', array_column($units, 0));
        return [$link, (string)substr($candidate, strlen($link))];
    }

}
