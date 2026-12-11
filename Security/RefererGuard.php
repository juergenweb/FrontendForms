<?php

declare(strict_types=1);

namespace FrontendForms;

/**
 * Guard that provides a lightweight, defense-in-depth check on top of CSRF
 * protection: verifies that the Referer header (if present) points to the
 * site's own host.
 *
 * This is intentionally NOT a hard requirement: many browsers, privacy
 * extensions, VPNs, and corporate proxies legitimately strip the Referer
 * header entirely. A missing Referer header is therefore treated as
 * inconclusive (allowed), while a Referer pointing to a different host is
 * treated as a strong signal of a cross-site request and rejected.
 */
class RefererGuard extends BaseGuard
{
    /**
     * Check whether the current request's Referer header (if present)
     * points to this site's own host.
     *
     * @return bool True if the Referer is missing or matches this site's host,
     *              false if it points to a different host.
     */
    public function check(): bool
    {
        $referer = $_SERVER['HTTP_REFERER'] ?? '';

        if ($referer === '') {
            // Referer header missing entirely - do not block on absence,
            // only on an explicit mismatch (see class docblock).
            return true;
        }

        $refererHost = self::hostWithoutPort($referer);
        $siteHost = self::hostWithoutPort('//' . $this->wire('config')->httpHost);

        // compare the host names only: $config->httpHost contains a port (fe "example.com:8443")
        // if the matching entry in $config->httpHosts contains one, whereas the host of the
        // Referer never does - comparing them directly rejected every submission (issue #36)
        return $refererHost !== null
            && $siteHost !== null
            && strcasecmp($refererHost, $siteHost) === 0;
    }

    /**
     * Return the host name of a URL without port, or null if there is none.
     * IPv6 hosts keep their brackets (fe "[::1]"), so both sides are compared the same way.
     *
     * @param string $url - full URL or a protocol-relative "//host:port"
     * @return string|null
     */
    public static function hostWithoutPort(string $url): ?string
    {
        $host = parse_url($url, PHP_URL_HOST);

        return (is_string($host) && $host !== '') ? $host : null;
    }

    /**
     * Host name of the current Referer header (without port), for log messages
     *
     * @return string|null
     */
    public function getRefererHost(): ?string
    {
        $referer = $_SERVER['HTTP_REFERER'] ?? '';

        return $referer === '' ? null : self::hostWithoutPort($referer);
    }
}