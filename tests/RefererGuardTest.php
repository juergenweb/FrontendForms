<?php

declare(strict_types=1);

namespace FrontendForms\Tests\Unit;

use FrontendForms\Alert;
use FrontendForms\Form;
use FrontendForms\RefererGuard;
use PHPUnit\Framework\TestCase;
use ProcessWire\WireInputData;

/**
 * Unit tests for RefererGuard.
 *
 * The site's own host (wire('config')->httpHost) is read directly from the
 * live test environment for the "matching host" test, rather than assumed
 * or hardcoded, since it can't be controlled/mocked (it's read via the
 * global wire() function, not injected).
 */
final class RefererGuardTest extends TestCase
{

    /**
     * WireInputData's constructor takes its array argument by reference,
     * so it can't be passed a literal array expression directly at the
     * call site (new WireInputData([...])) - wrapping it in a real
     * parameter variable here satisfies that requirement.
     */
    private function inputData(array $data = []): WireInputData
    {
        return new WireInputData($data);
    }
    private string $originalHttpHost = '';

    protected function setUp(): void
    {
        parent::setUp();
        unset($_SERVER['HTTP_REFERER']);
        $this->originalHttpHost = (string) \ProcessWire\wire('config')->httpHost;
    }

    protected function tearDown(): void
    {
        \ProcessWire\wire('config')->httpHost = $this->originalHttpHost;
        unset($_SERVER['HTTP_REFERER']);
        parent::tearDown();
    }

    /**
     * Simulate $config->httpHost as it is set from a $config->httpHosts entry
     */
    private function setSiteHost(string $httpHost): void
    {
        \ProcessWire\wire('config')->httpHost = $httpHost;
    }

    private function guard(): RefererGuard
    {
        return new RefererGuard($this->inputData([]), new Form('myform'), new Alert());
    }

    /**
     * 1) A missing Referer header is treated as inconclusive and allowed,
     * not rejected - many legitimate browsers/privacy tools strip it.
     */
    public function testMissingRefererIsAllowed(): void
    {
        $guard = $this->guard();

        $this->assertTrue($guard->check());
    }

    /**
     * 2) An empty Referer header (present but blank) is treated the same
     * as a missing one - allowed.
     */
    public function testEmptyRefererIsAllowed(): void
    {
        $_SERVER['HTTP_REFERER'] = '';

        $this->assertTrue($this->guard()->check());
    }

    /**
     * 3) A Referer pointing to an entirely different host is rejected.
     */
    public function testRefererFromDifferentHostIsRejected(): void
    {
        $_SERVER['HTTP_REFERER'] = 'https://this-is-definitely-not-the-site-host.example/page';

        $this->assertFalse($this->guard()->check());
    }

    /**
     * 4) A Referer pointing to this site's own host (read live from the
     * test environment's actual config, since it can't be known in
     * advance) is allowed.
     */
    public function testRefererFromSameHostIsAllowed(): void
    {
        $siteHost = \ProcessWire\wire('config')->httpHost;
        $_SERVER['HTTP_REFERER'] = 'https://' . $siteHost . '/some/page';

        $this->assertTrue($this->guard()->check());
    }

    /**
     * 5) A Referer that merely CONTAINS the site host as a substring (e.g.
     * an attacker-controlled host with the real host embedded elsewhere in
     * the URL) must still be rejected - parse_url() extraction, not a
     * naive substring check, is what matters here.
     */
    public function testRefererWithSiteHostAsSubstringOnlyIsRejected(): void
    {
        $siteHost = \ProcessWire\wire('config')->httpHost;
        $_SERVER['HTTP_REFERER'] = 'https://evil.example/' . $siteHost;

        $this->assertFalse($this->guard()->check());
    }

    /**
     * 6) REGRESSION TEST for the fixed bug: a Referer host that matches
     * the site host except for letter casing (hostnames are not
     * case-sensitive per DNS) is correctly allowed, not rejected.
     */
    public function testRefererWithDifferentCaseIsAllowed(): void
    {
        $siteHost = \ProcessWire\wire('config')->httpHost;
        $_SERVER['HTTP_REFERER'] = 'https://' . strtoupper($siteHost) . '/some/page';

        $this->assertTrue($this->guard()->check());
    }

    // --- ports (issue #36) ---

    /**
     * 7) REGRESSION TEST for issue #36: if the matching $config->httpHosts entry contains a
     * port, $config->httpHost contains it too ("example.com:8443"), while the host of the
     * Referer never does. Same-origin submissions must still be allowed.
     */
    public function testSiteHostWithPortIsAllowed(): void
    {
        $this->setSiteHost('example.com:8443');
        $_SERVER['HTTP_REFERER'] = 'https://example.com:8443/login/';

        $this->assertTrue($this->guard()->check());
    }

    /**
     * 8) Same as 7) with the default port written explicitly in $config->httpHosts
     */
    public function testSiteHostWithDefaultPortIsAllowed(): void
    {
        $this->setSiteHost('example.ddev.site:443');
        $_SERVER['HTTP_REFERER'] = 'https://example.ddev.site/login/';

        $this->assertTrue($this->guard()->check());
    }

    /**
     * 9) A Referer with a port and a site host without port (fe behind a proxy)
     */
    public function testRefererWithPortAndSiteHostWithoutPortIsAllowed(): void
    {
        $this->setSiteHost('example.com');
        $_SERVER['HTTP_REFERER'] = 'https://example.com:8443/login/';

        $this->assertTrue($this->guard()->check());
    }

    /**
     * 10) A foreign host is still rejected if the site host contains a port
     */
    public function testForeignRefererIsStillRejectedWithPort(): void
    {
        $this->setSiteHost('example.com:8443');
        $_SERVER['HTTP_REFERER'] = 'https://evil.example:8443/';

        $this->assertFalse($this->guard()->check());
    }

    /**
     * 11) A host that only starts with the site host is no match (port handling must not
     * turn the comparison into a prefix check)
     */
    public function testHostThatOnlyStartsWithSiteHostIsRejected(): void
    {
        $this->setSiteHost('example.com:8443');
        $_SERVER['HTTP_REFERER'] = 'https://example.com.evil.example/';

        $this->assertFalse($this->guard()->check());
    }

    /**
     * 12) IPv6 hosts with port
     */
    public function testIpv6HostWithPortIsAllowed(): void
    {
        $this->setSiteHost('[::1]:8080');
        $_SERVER['HTTP_REFERER'] = 'http://[::1]:8080/form/';

        $this->assertTrue($this->guard()->check());
    }

    /**
     * 13) An empty site host (fe CLI) never matches a present Referer
     */
    public function testEmptySiteHostRejectsPresentReferer(): void
    {
        $this->setSiteHost('');
        $_SERVER['HTTP_REFERER'] = 'https://example.com/';

        $this->assertFalse($this->guard()->check());
    }

    /**
     * 14) getRefererHost() returns the host without port, for log messages
     */
    public function testGetRefererHostReturnsHostWithoutPort(): void
    {
        $_SERVER['HTTP_REFERER'] = 'https://evil.example:8443/path?x=1';

        $this->assertSame('evil.example', $this->guard()->getRefererHost());
    }
}
