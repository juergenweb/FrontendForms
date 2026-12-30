<?php
declare(strict_types=1);

namespace FrontendForms;

/*
 * Links web and email addresses in HTML texts for the output on the website and protects the
 * email addresses against spambots - used by FrontendForms::linkifyText()
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: EmailProtector.php
 * Created: 30.12.2026
 *
 * - the recognition of the addresses is done by MailAutoLinker (same rules as in emails)
 * - web addresses open in a new tab (target="_blank" rel="noopener")
 * - email addresses never appear in plain text: the mailto target is reversed and base64 encoded
 *   inside the attribute data-ff-mail. assets/js/frontendforms-mailprotect.js builds the
 *   mailto link and shows the address. Without JavaScript "name [at] domain.at" is shown.
 * - existing links stay unchanged, except existing mailto links, which are protected too
 *   (an own link text is kept)
 *
 * The attribute names (data-ff-mail, class ff-mail-at) differ from those of other email
 * protection scripts (fe data-mk of TextformatterMkEmail), so they do not interfere.
 */

class EmailProtector
{

    public const SCRIPT_FILE = 'assets/js/frontendforms-mailprotect.js';

    /**
     * Link and protect the addresses of an HTML text
     * @param string $html
     * @return string
     */
    public static function linkify(string $html): string
    {
        if ($html === '') {
            return '';
        }
        return MailAutoLinker::linkHtml($html, [
            'url' => fn (string $href, string $rawText): string => '<a href="' . self::attr($href) . '" target="_blank" rel="noopener">' . $rawText . '</a>',
            'email' => fn (string $address, string $rawText): string => self::protectedLink($address),
            'mailto' => fn (string $openTag, string $innerHtml): string => self::protectExistingLink($openTag, $innerHtml),
        ]);
    }

    /**
     * Markup of a protected email link
     * @param string $target - address, optionally with query (fe "info@example.com?subject=Hello")
     * @param string|null $innerHtml - own link text (null: the address is shown)
     * @param string $attributes - further attributes of the link (already escaped)
     * @return string
     */
    public static function protectedLink(string $target, ?string $innerHtml = null, string $attributes = ''): string
    {
        $address = self::addressOf($target);
        $inner = $innerHtml ?? self::placeholder($address);
        return '<a data-ff-mail="' . base64_encode(strrev($target)) . '"' . $attributes . '>' . $inner . '</a>';
    }

    /**
     * Replace an existing <a href="mailto:..."> link by a protected link
     * @param string $openTag - the opening tag of the existing link
     * @param string $innerHtml - its content
     * @return string
     */
    public static function protectExistingLink(string $openTag, string $innerHtml): string
    {
        if (!preg_match('/\bhref\s*=\s*(?:"\s*mailto:([^"]*)"|\'\s*mailto:([^\']*)\'|mailto:([^\s>]*))/i', $openTag, $m)) {
            return $openTag . $innerHtml . '</a>';
        }
        $target = trim(html_entity_decode(($m[1] ?? '') . ($m[2] ?? '') . ($m[3] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $address = self::addressOf($target);
        if (!str_contains($address, '@')) {
            return $openTag . $innerHtml . '</a>';
        }
        $address = rawurldecode($address);
        $target = $address . (str_contains($target, '?') ? substr($target, strpos($target, '?')) : '');

        // keep the other attributes - except href and every attribute containing an address
        $attributes = '';
        if (preg_match_all('/\s([a-zA-Z_:][\w:.\-]*)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+))?/', substr($openTag, 2), $attrs, PREG_SET_ORDER)) {
            foreach ($attrs as $attr) {
                $name = strtolower($attr[1]);
                $value = $attr[2] ?? '';
                if ($name === 'href' || str_starts_with($name, 'data-ff-mail')
                    || str_contains(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), '@')) {
                    continue;
                }
                $attributes .= ' ' . $attr[1] . ($value !== '' ? '=' . $value : '');
            }
        }

        // no own text (or the address itself): the address is shown - otherwise the own text stays,
        // but an address inside it is replaced as well
        $plain = trim(html_entity_decode(strip_tags($innerHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($plain === '' || strcasecmp($plain, $address) === 0) {
            return self::protectedLink($target, null, $attributes);
        }
        $inner = str_ireplace(
            [self::attr($address), $address],
            self::placeholder($address),
            $innerHtml
        );
        // addresses in the own text, which differ from the target, are protected too
        $inner = MailAutoLinker::linkHtml($inner, [
            'email' => fn (string $a, string $raw): string => self::placeholder($a),
        ]);
        return self::protectedLink($target, $inner, $attributes);
    }

    /**
     * The placeholder for the address inside a protected link: "name [at] domain.at" without
     * JavaScript, replaced by the address via JavaScript
     * @param string $address
     * @return string
     */
    public static function placeholder(string $address): string
    {
        [$name, $domain] = array_pad(explode('@', $address, 2), 2, '');
        return '<span class="ff-mail-at">' . self::attr($name) . ' [at] ' . self::attr($domain) . '</span>';
    }

    /**
     * The address of a mailto target (without query)
     * @param string $target
     * @return string
     */
    protected static function addressOf(string $target): string
    {
        return explode('?', $target, 2)[0];
    }

    /**
     * Escape a value for an attribute (no double escaping of existing entities is needed,
     * because all values are decoded)
     * @param string $value
     * @return string
     */
    protected static function attr(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Add the script to the rendered page, if it contains protected addresses - before </body>,
     * once per page, without changes to the template
     * @param string $html - the rendered page
     * @param string $scriptUrl - URL of the script
     * @return string
     */
    public static function injectScript(string $html, string $scriptUrl): string
    {
        if (!str_contains($html, 'data-ff-mail=') || str_contains($html, 'frontendforms-mailprotect.js')) {
            return $html;
        }
        $pos = strripos($html, '</body>');
        if ($pos === false) {
            return $html;
        }
        $tag = '<script src="' . self::attr($scriptUrl) . '" defer></script>';
        return substr($html, 0, $pos) . $tag . substr($html, $pos);
    }

}
