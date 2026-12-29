<?php

declare(strict_types=1);

namespace FrontendForms\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ProcessWire\FrontendForms;
use ProcessWire\InputfieldPassword;
use ProcessWire\InputfieldWrapper;

use function ProcessWire\wire;

/**
 * Tests for FrontendForms::getPrivacyContact() and the three configuration fields
 * input_operator, input_privacyofficer and input_authority ("Data privacy settings"),
 * which other modules (FrontendPrizeDraw, FrontendNewsletter) read.
 */
final class PrivacyContactTest extends TestCase
{
    private FrontendForms $module;
    private array $backup = [];
    private mixed $userLanguage = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->module = wire('modules')->get('FrontendForms');
        foreach ($this->keys() as $key) {
            $this->backup[$key] = $this->module->get($key);
        }
        $this->userLanguage = wire('user')->language;
    }

    protected function tearDown(): void
    {
        foreach ($this->backup as $key => $value) {
            $this->module->set($key, $value);
        }
        if ($this->userLanguage) {
            wire('user')->language = $this->userLanguage;
        }
        parent::tearDown();
    }

    /**
     * All configuration keys of the three fields, including the language variants
     */
    private function keys(): array
    {
        $keys = [];
        foreach (FrontendForms::PRIVACY_CONTACTS as $name) {
            $keys[] = 'input_' . $name;
            foreach (wire('languages') ?? [] as $language) {
                $keys[] = 'input_' . $name . '__' . $language->id;
            }
        }
        return $keys;
    }

    private function german(): \ProcessWire\Language
    {
        $german = wire('languages')->get('de');
        if (!$german->id) {
            $this->markTestSkipped('The test site has no language "de".');
        }
        return $german;
    }

    // --- getPrivacyContact() ---

    public function testReturnsTheEnteredValueAsPlainTrimmedText(): void
    {
        wire('user')->language = wire('languages')->getDefault();
        $this->module->set('input_operator', "  Example Ltd\r\nMain Street 1\r\n<b>1010</b> Vienna\n  ");

        $this->assertSame("Example Ltd\nMain Street 1\n1010 Vienna", $this->module->getPrivacyContact('operator'));
    }

    /**
     * Not escaped: escaping is done by the calling module
     */
    public function testValueIsNotEscaped(): void
    {
        wire('user')->language = wire('languages')->getDefault();
        $this->module->set('input_authority', 'Müller & Söhne "Datenschutz"');

        $this->assertSame('Müller & Söhne "Datenschutz"', $this->module->getPrivacyContact('authority'));
    }

    public function testEmptyValueReturnsEmptyString(): void
    {
        wire('user')->language = wire('languages')->getDefault();
        $this->module->set('input_privacyofficer', '   ');

        $this->assertSame('', $this->module->getPrivacyContact('privacyofficer'));
    }

    public function testReturnsTheValueInTheLanguageOfTheUser(): void
    {
        $german = $this->german();
        $this->module->set('input_authority', 'Data Protection Authority');
        $this->module->set('input_authority__' . $german->id, 'Datenschutzbehörde');

        wire('user')->language = $german;
        $this->assertSame('Datenschutzbehörde', $this->module->getPrivacyContact('authority'));

        wire('user')->language = wire('languages')->getDefault();
        $this->assertSame('Data Protection Authority', $this->module->getPrivacyContact('authority'));
    }

    public function testFallsBackToTheDefaultLanguage(): void
    {
        $german = $this->german();
        $this->module->set('input_operator', 'Example Ltd');
        $this->module->set('input_operator__' . $german->id, '');
        wire('user')->language = $german;

        $this->assertSame('Example Ltd', $this->module->getPrivacyContact('operator'));
    }

    /**
     * Existing installations: the keys do not exist in the stored configuration yet
     */
    public function testMissingConfigurationReturnsEmptyStringWithoutWarning(): void
    {
        $german = $this->german();
        foreach ($this->keys() as $key) {
            $this->module->set($key, null);
        }
        wire('user')->language = $german;

        $warnings = [];
        set_error_handler(function (int $no, string $str) use (&$warnings) {
            $warnings[] = $str;
            return true;
        });
        try {
            foreach (FrontendForms::PRIVACY_CONTACTS as $name) {
                $this->assertSame('', $this->module->getPrivacyContact($name));
            }
        } finally {
            restore_error_handler();
        }
        $this->assertSame([], $warnings);
    }

    public function testUnknownNameReturnsEmptyString(): void
    {
        $this->module->set('input_operator', 'Example Ltd');

        $this->assertSame('', $this->module->getPrivacyContact('privacy'));
        $this->assertSame('', $this->module->getPrivacyContact('input_operator'));
        $this->assertSame('', $this->module->getPrivacyContact('Operator'));
        $this->assertSame('', $this->module->getPrivacyContact(''));
    }

    /**
     * Single-language site: no $languages API variable
     */
    public function testSingleLanguageSite(): void
    {
        $this->module->set('input_operator', 'Example Ltd');
        $languages = wire('languages');
        wire()->fuel()->remove('languages');
        try {
            $this->assertNull(wire('languages'));
            $this->assertSame('Example Ltd', $this->module->getPrivacyContact('operator'));
            $this->assertSame('', $this->module->getPrivacyContact('privacyofficer'));
        } finally {
            wire()->wire('languages', $languages);
        }
    }

    // --- configuration fields ---

    /**
     * Build the configuration fields and return the three privacy contact fields
     */
    private function configFields(): array
    {
        // the parts of init() the configuration page needs (init() itself also adds hooks)
        foreach (['password_field' => wire('fields')->get('pass'), 'password_object' => new InputfieldPassword()] as $name => $value) {
            (new \ReflectionProperty(FrontendForms::class, $name))->setValue($this->module, $value);
        }
        $wrapper = new InputfieldWrapper();
        $this->module->getModuleConfigInputfields($wrapper);
        $fields = [];
        foreach (FrontendForms::PRIVACY_CONTACTS as $name) {
            $fields[$name] = $wrapper->getChildByName('input_' . $name);
        }
        return $fields;
    }

    public function testConfigFieldsAreMultiLanguageTextareasInTheDataPrivacyFieldset(): void
    {
        $german = $this->german();
        $this->module->set('input_privacyofficer', 'Jane Doe');
        $this->module->set('input_privacyofficer__' . $german->id, 'Erika Mustermann');

        $fields = $this->configFields();

        foreach ($fields as $name => $field) {
            $this->assertNotNull($field, $name);
            $this->assertSame('InputfieldTextarea', $field->className(), $name);
            $this->assertTrue((bool)$field->useLanguages, $name);
            $this->assertEmpty($field->required, $name);
            $this->assertStringContainsString('FrontendPrizeDraw', (string)$field->notes, $name);
            $this->assertSame('Data privacy settings', $field->getParent()->label, $name);
        }
        $this->assertSame('Jane Doe', $fields['privacyofficer']->attr('value'));
        $this->assertSame('Erika Mustermann', $fields['privacyofficer']->get('value' . $german->id));
    }

    public function testConfigFieldsFollowThePrivacyPageSelection(): void
    {
        $wrapper = new InputfieldWrapper();
        foreach (['password_field' => wire('fields')->get('pass'), 'password_object' => new InputfieldPassword()] as $name => $value) {
            (new \ReflectionProperty(FrontendForms::class, $name))->setValue($this->module, $value);
        }
        $this->module->getModuleConfigInputfields($wrapper);

        $names = array_map(fn ($f) => $f->attr('name'), $wrapper->getChildByName('input_privacy')->getParent()->children()->getArray());
        $this->assertSame(
            ['input_privacypageselect', 'input_privacypageurl', 'input_privacy', 'input_operator', 'input_privacyofficer', 'input_authority'],
            array_values($names)
        );
    }

    public function testConfigFieldsWorkOnSingleLanguageSite(): void
    {
        $this->module->set('input_authority', 'Data Protection Authority');
        $this->module->set('input_operator', '');
        $languages = wire('languages');
        wire()->fuel()->remove('languages');
        try {
            $fields = $this->configFields();
        } finally {
            wire()->wire('languages', $languages);
        }

        $this->assertSame('Data Protection Authority', $fields['authority']->attr('value'));
        $this->assertSame('', $fields['operator']->attr('value'));
        $this->assertEmpty($fields['authority']->useLanguages);
    }

    public function testDefaultDataContainsTheFields(): void
    {
        $defaults = FrontendForms::getDefaultData();

        foreach (FrontendForms::PRIVACY_CONTACTS as $name) {
            $this->assertArrayHasKey('input_' . $name, $defaults);
            $this->assertSame('', $defaults['input_' . $name]);
        }
    }
}
