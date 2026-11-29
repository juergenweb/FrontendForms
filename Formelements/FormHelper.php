<?php

declare(strict_types=1);

namespace FrontendForms;

/*
 * Collection of small, self-contained utility methods extracted from Form.php.
 * None of these depend on a Form instance's own state - each is a pure
 * function of its own parameters (or uses only global ProcessWire API
 * functions), so they were moved here as static methods to keep Form.php
 * smaller and to make them independently testable.
 *
 * Created by Claude AI as part of a Form.php size-reduction refactor.
 */

use Exception;
use ProcessWire\Field;
use ProcessWire\Password;

class FormHelper
{
    /**
     * Check whether a given path/filename string contains a real directory
     * path (not just a bare filename in the current directory)
     * @param string $pathfilename
     * @return bool
     */
    public static function checkForPath(string $pathfilename): bool
    {
        if ($pathfilename === '') {
            return false; // pathinfo('') has no "dirname" key - an empty name is never a path
        }
        $pathInfo = pathinfo($pathfilename);
        if (($pathInfo['dirname'] ?? '.') !== '.') {
            return true;
        }
        return false;
    }

    /**
     * Check if the SeoMaestro module is installed and, if so, return its
     * SEO field
     * @return Field|null
     */
    public static function getSeoMaestro(): ?Field
    {
        if (\ProcessWire\wire('modules')->isInstalled("SeoMaestro")) {
            // grab seo maestro input field
            $seoField = \ProcessWire\wire('fields')->find('type=FieldtypeSeoMaestro');
            if ($seoField) {
                return $seoField->first();
            }
        }
        return null;
    }

    /**
     * Sanitize a string, integer or boolean value to an integer value of 1 or 0
     * This is necessary, because configuration values of checkboxes are stored as integers in the db
     * @param string|int|bool $value
     * @return int
     */
    public static function sanitizeValueToInt(string|int|bool $value): int
    {
        if (is_string($value)) {
            if ($value !== '') {
                return 1;
            }
            return 0;
        } else {
            if (is_int($value)) {
                if ($value >= 1) {
                    return 1;
                }
                return 0;
            } else {
                return (int) $value;
            }
        }
    }

    /**
     * Convert the complicated $_FILES array (for a multi-file upload field)
     * into a simpler, per-file-indexed array
     * @param array $files
     * @return array
     */
    public static function simplifyMultiFileArray(array $files = []): array
    {
        $sFiles = [];
        // an empty array (no upload field submitted) has no 'error' key
        if (isset($files['error']) && $files['error'] != '4') {
            foreach ($files as $key => $file) {
                foreach ($file as $index => $attr) {
                    $sFiles[$index][$key] = $attr;
                }
            }
        }
        return $sFiles;
    }

    /**
     * Put the "required" (or "fileRequired") rule always in the first
     * place of a field's validation rules array
     * Checking if a value is present is always logically the first step
     * before checking for other things
     *
     * @deprecated No longer called from Form::isValid() - superseded by
     * sortRulesByPriority(), which also guarantees required/fileRequired
     * run first (both have priority 0 in RULE_PRIORITIES) as part of its
     * general rule-ordering mechanism. It's also strictly more correct
     * than this method for the edge case where a field has BOTH
     * "required" and "fileRequired" set at once (a file upload field
     * with the required rule): this method only moves "fileRequired" to
     * the front, leaving "required" wherever it originally was, while
     * sortRulesByPriority() moves both to the front. Kept here, unused
     * internally, only in case external code still calls it directly.
     * @param array $rules
     * @return array
     */
    public static function putRequiredOnTop(array $rules): array
    {
        if (count($rules) > 1) {
            if (array_key_exists('required', $rules)) {
                if (array_key_exists('fileRequired', $rules)) {
                    $rules = ['fileRequired' => $rules['fileRequired']] + $rules;
                } else {
                    $rules = ['required' => $rules['required']] + $rules;
                }
            }
        }
        return $rules;
    }

    /**
     * Priority values used by sortRulesByPriority() to order a field's
     * validation rules before they're registered with the Valitron
     * validator, which runs rules in registration order. Lower values
     * run first - the same convention ProcessWire's own hook priority
     * system uses (default priority is 100). Any rule not listed here
     * keeps that default and, since the sort is stable, retains its
     * original relative order among other default-priority rules.
     *
     * MIME-type checks are prioritized ahead of extension checks: the
     * MIME type reflects the file's actual content, while the extension
     * is only a claim made by the filename - running the content-based
     * check first means a spoofed/mismatched file is already rejected
     * by the time the (weaker) extension check would run.
     *
     * required/fileRequired are also listed here (matching
     * putRequiredOnTop()'s own guarantee) so the two mechanisms stay
     * consistent with each other rather than only one of them deciding
     * what "first" means.
     *
     * To give another rule priority over others in the future, add it
     * here - no other code needs to change. Lower numbers run earlier;
     * leave gaps between values (as below) so new rules can be inserted
     * between existing ones without renumbering everything.
     */
    public const RULE_PRIORITIES = [
        'required' => 0,
        'fileRequired' => 0,
        'allowedMimeTypes' => 10,
        'forbiddenMimeTypes' => 10,
        'allowedFileExt' => 20,
        'forbiddenFileExt' => 20,
    ];

    /**
     * Sort a field's validation rules by priority - see RULE_PRIORITIES
     * for the current priority values and how to extend them. Rules
     * without an explicit entry default to priority 100 and keep their
     * original relative order (the sort is stable).
     * @param array $rules
     * @return array
     */
    public static function sortRulesByPriority(array $rules): array
    {
        if (count($rules) < 2) {
            return $rules;
        }

        $priorities = self::RULE_PRIORITIES;
        $names = array_keys($rules);
        usort($names, static fn (string $a, string $b): int
        => ($priorities[$a] ?? 100) <=> ($priorities[$b] ?? 100));

        $sorted = [];
        foreach ($names as $name) {
            $sorted[$name] = $rules[$name];
        }
        return $sorted;
    }

    /**
     * Keep allowedFileExt/forbiddenFileExt consistent with
     * allowedMimeTypes/forbiddenMimeTypes on the same field.
     *
     * If the extension rule (allowedFileExt/forbiddenFileExt) isn't set
     * on the field at all yet, it's created from scratch, populated
     * with every extension the configured MIME type(s) imply - a
     * MIME-type rule alone shouldn't leave the matching extension rule
     * unset/unsynchronized just because the developer never explicitly
     * added it.
     *
     * If the extension rule IS already present, the two pairs are
     * synchronized in opposite directions, deliberately:
     *
     * - allowedFileExt is NARROWED: any extension in it that isn't
     *   actually possible for one of the allowed MIME types (per
     *   MimeHelper::getAllValidExtensions()) is removed. An "allow"
     *   list should never end up wider than what's actually possible -
     *   e.g. allowedMimeTypes => ['image/png'] together with
     *   allowedFileExt => ['png', 'exe'] would otherwise leave "exe"
     *   sitting in the allow-list, implying (incorrectly) that it's
     *   accepted, even though it could never actually occur for a file
     *   whose MIME type is image/png.
     *
     * - forbiddenFileExt is WIDENED: any extension that's possible for
     *   one of the forbidden MIME types but isn't yet in
     *   forbiddenFileExt is added to it. A "forbid" list should never
     *   end up narrower than what it's meant to block - e.g.
     *   forbiddenMimeTypes => ['application/x-msdownload'] should also
     *   forbid "exe" and any other extension that MIME type maps to,
     *   even if the developer only explicitly listed some of them (or
     *   none at all) in forbiddenFileExt, so a forbidden file type
     *   can't slip through under an extension nobody thought to list.
     *
     * If a field's allowedFileExt ends up empty after narrowing, that
     * reflects a genuine configuration conflict (none of the configured
     * extensions are possible for any of the configured MIME types) and
     * is left as an empty array rather than silently falling back to
     * the original, contradictory list.
     *
     * Takes the field itself (not just its rules array) and, whenever
     * the resulting list actually differs from the current one, calls
     * $element->setRule() again with it - a plain array transformation
     * wouldn't be enough here, since addHTML5allowedFileExt()/
     * addHTML5forbiddenFileExt() (called from within setRule() itself)
     * is what sets the field's rendered HTML5 pattern/accept attribute;
     * only re-calling setRule() refreshes that attribute to match the
     * updated list too. Must therefore be called early enough (see
     * Form::___isValid()) to run before the field is actually rendered,
     * not just before/during server-side validation of a submission.
     * @param Inputfields $element
     * @param MimeHelper $mimeHelper
     * @return void
     */
    public static function alignExtensionRulesWithMimeTypeRules(Inputfields $element, MimeHelper $mimeHelper): void
    {
        $rules = $element->getRules();

        $pairs = [
            'allowedMimeTypes' => ['allowedFileExt', 'narrow'],
            'forbiddenMimeTypes' => ['forbiddenFileExt', 'widen'],
        ];

        foreach ($pairs as $mimeRuleName => [$extRuleName, $mode]) {
            if (!array_key_exists($mimeRuleName, $rules)) {
                continue;
            }

            $mimeTypes = $rules[$mimeRuleName]['options'][0] ?? [];
            if (!is_array($mimeTypes)) {
                $mimeTypes = [$mimeTypes];
            }

            // extensions possible for the configured MIME type(s),
            // keyed by their normalized (lowercase, no leading dot)
            // form for robust lookups, with the original casing (as
            // returned by getAllValidExtensions()) as the value - used
            // by "widen" mode when adding a missing extension
            $possibleExtensions = [];
            foreach ($mimeTypes as $mimeType) {
                foreach ($mimeHelper->getAllValidExtensions((string) $mimeType) as $ext) {
                    $possibleExtensions[strtolower(ltrim($ext, '.'))] = $ext;
                }
            }

            if (!array_key_exists($extRuleName, $rules)) {
                // the extension rule doesn't exist on this field at all
                // yet - create it from scratch, populated with every
                // extension the configured MIME type(s) imply, rather
                // than leaving the two rules unsynchronized just
                // because only one of them was set
                if ($possibleExtensions) {
                    $element->setRule($extRuleName, array_values($possibleExtensions));
                }
                continue;
            }

            $currentExtensions = $rules[$extRuleName]['options'][0] ?? [];
            if (!is_array($currentExtensions)) {
                $currentExtensions = [$currentExtensions];
            }
            $currentExtensions = array_values($currentExtensions);

            if ($mode === 'narrow') {
                $newExtensions = array_values(array_filter(
                    $currentExtensions,
                    static fn ($ext) => isset($possibleExtensions[strtolower(ltrim((string) $ext, '.'))])
                ));
            } else {
                // widen: keep every currently configured extension, and
                // add any extension implied by the forbidden MIME
                // type(s) that isn't already present (compared in its
                // normalized form, so e.g. ".EXE" already present isn't
                // duplicated as a separate "exe" entry)
                $currentNormalized = [];
                foreach ($currentExtensions as $ext) {
                    $currentNormalized[strtolower(ltrim((string) $ext, '.'))] = true;
                }

                $missingExtensions = [];
                foreach ($possibleExtensions as $normalized => $originalCasing) {
                    if (!isset($currentNormalized[$normalized])) {
                        $missingExtensions[] = $originalCasing;
                    }
                }

                $newExtensions = array_merge($currentExtensions, $missingExtensions);
            }

            // only re-set the rule if the resulting list actually
            // differs - avoids needlessly re-triggering setRule()'s
            // other side effects (rebuilding the note text, etc.) on
            // every single isValid() call when nothing would change
            if ($newExtensions !== $currentExtensions) {
                $element->setRule($extRuleName, $newExtensions);
            }
        }
    }

    /**
     * Move an array item from one position to another position
     * @param array $array
     * @param $key
     * @param int $order
     * @return void
     * @throws Exception
     */
    public static function repositionArrayElement(array &$array, $key, int $order): void
    {
        if (($a = array_search($key, array_keys($array))) === false) {
            throw new Exception("The $key cannot be found in the given array.");
        }
        $p1 = array_splice($array, $a, 1);
        $p2 = array_splice($array, 0, $order);
        $array = array_merge($p2, $p1, $array);
    }

    /**
     * Static method to encrypt/decrypt a string according to the encryption settings
     * @param string $string
     * @param string $method
     * @return string
     */
    public static function encryptDecrypt(string $string, string $method = 'encrypt'): string
    {
        // encryption settings
        $encrypt_method = 'AES-256-CBC';
        $secret_key = 'd0a7e7997b6d5fcd55f4b5c32611b87cd923e88837b63bf2941ef819dc8ca282';
        $secret_iv = '5fgf5HJ5g27';
        $algo = 'sha256';
        // user define secret key
        $key = hash($algo, $secret_key);
        $iv = substr(hash($algo, $secret_iv), 0, 16);
        $methods = ['encrypt', 'decrypt'];
        if (in_array($method, $methods)) {
            if ($method === 'encrypt') {
                $output = openssl_encrypt($string, $encrypt_method, $key, 0, $iv);
                return base64_encode($output);
            } else {
                return openssl_decrypt(base64_decode($string), $encrypt_method, $key, 0, $iv);
            }
        }
        return $string;
    }

    /**
     * Create a random string with a certain length for usage in URL query strings
     * @param int $charLength - the length of the random string - default is 100
     * @return string - returns a slug version of the generated random string that can be used inside an url
     */
    public static function createQueryCode(int $charLength = 100): string
    {
        $pass = new Password();
        if ($charLength <= 0) {
            $charLength = 10;
        }
        // instantiate a password object to use the methods
        $string = $pass->randomBase64String($charLength);
        return self::generateSlug($string);
    }

    /**
     * Generate a slug out of a string for usage in urls (fe query strings)
     * This is only a helper function
     * @param $string - the string
     * @return string
     */
    public static function generateSlug(string $string): string
    {
        return preg_replace('/[^A-Za-z\d-]+/', '-', $string);
    }

    /**
     * Convert a string that looks like a PHP array literal (e.g.
     * "['16:9', '4:3']" or "[4, 3]") into a plain, comma-separated
     * string (e.g. "16:9, 4:3" or "4, 3") - strips the surrounding
     * brackets and any single/double quotes around individual elements,
     * and normalizes comma spacing. A string that has no surrounding
     * brackets to begin with is returned unchanged (aside from
     * whitespace trimming).
     * @param string $input
     * @return string
     */
    public static function arrayLikeStringToCommaSeparated(string $input): string
    {
        $trimmed = trim($input);

        // strip a single pair of surrounding brackets, if present
        if (str_starts_with($trimmed, '[') && str_ends_with($trimmed, ']')) {
            $trimmed = substr($trimmed, 1, -1);
        }

        // remove quotes (single or double) around/within elements
        $trimmed = str_replace(["'", '"'], '', $trimmed);

        // normalize whitespace around commas to a single ", "
        $trimmed = preg_replace('/\s*,\s*/', ', ', $trimmed);

        return trim($trimmed);
    }

    /**
     * Replace every array-like substring in a text (e.g. "['16:9','4:3']"
     * or "[4,3]") with its plain, comma-separated form (e.g. "16:9, 4:3"
     * or "4, 3"), leaving the rest of the text untouched. Uses
     * arrayLikeStringToCommaSeparated() to convert each match found.
     * @param string $text
     * @return string
     */
    public static function replaceArrayLikeStringsInText(string $text): string
    {
        return preg_replace_callback(
            '/\[[^\]]*\]/',
            static fn (array $matches): string => self::arrayLikeStringToCommaSeparated($matches[0]),
            $text
        );
    }
}
