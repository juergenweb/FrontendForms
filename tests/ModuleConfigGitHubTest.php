<?php

declare(strict_types=1);

namespace FrontendForms\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ProcessWire\FrontendForms;
use ProcessWire\InputfieldPassword;
use ProcessWire\InputfieldWrapper;

use function ProcessWire\wire;

/**
 * Subclass that simulates an unreachable GitHub (or a reached rate limit) and records
 * every requested URL
 */
class FrontendFormsWithoutGitHub extends FrontendForms
{
    /** @var string[] */
    public array $requestedUrls = [];

    protected function getDataFromGitHub(string $url): mixed
    {
        $this->requestedUrls[] = $url;
        return false;
    }
}

/**
 * The module configuration page must not depend on the GitHub API:
 * "Warning: Attempt to read property "html_url" on false" if GitHub was unreachable
 * or the rate limit was reached.
 */
final class ModuleConfigGitHubTest extends TestCase
{
    public function testConfigPageRendersWithoutGitHubAndWithoutWarning(): void
    {
        $module = new FrontendFormsWithoutGitHub();
        $module->setArray(wire('modules')->getConfig('FrontendForms'));
        // the parts of init() the configuration page needs (init() itself also adds hooks)
        foreach (['password_field' => wire('fields')->get('pass'), 'password_object' => new InputfieldPassword()] as $name => $value) {
            (new \ReflectionProperty(FrontendForms::class, $name))->setValue($module, $value);
        }

        $warnings = [];
        set_error_handler(function (int $errno, string $errstr) use (&$warnings) {
            $warnings[] = $errstr;
            return true;
        }, E_WARNING | E_USER_WARNING);
        try {
            $module->getModuleConfigInputfields(new InputfieldWrapper());
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], array_values(array_filter($warnings, fn ($w) => str_contains($w, 'html_url'))));
        $this->assertNotContains(FrontendForms::TOP_PASSWORDS, $module->requestedUrls);
    }

    public function testPasswordPageLinkPointsToTheDownloadedFile(): void
    {
        $apiPath = substr(FrontendForms::TOP_PASSWORDS, strlen('https://api.github.com/repos/danielmiessler/SecLists/contents/'));

        $this->assertStringStartsWith('https://github.com/danielmiessler/SecLists/blob/', FrontendForms::TOP_PASSWORDS_PAGE);
        $this->assertStringEndsWith('/' . $apiPath, FrontendForms::TOP_PASSWORDS_PAGE);
    }
}
