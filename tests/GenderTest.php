<?php

declare(strict_types=1);

namespace FrontendForms\Tests\Unit;

use FrontendForms\Form;
use FrontendForms\Gender;
use PHPUnit\Framework\TestCase;

use function ProcessWire\wire;

/**
 * Unit tests for Gender.
 */
final class GenderTest extends TestCase
{
    /**
     * 1) The default label is set.
     */
    public function testConstructorSetsDefaultLabel(): void
    {
        $field = new Gender('gender');

        $this->assertSame('Gender', $field->getLabel()->getText());
    }

    /**
     * 2) Without a PW field name, the three default gender options are
     * added, alongside the empty "please select" option.
     */
    public function testConstructorAddsDefaultOptionsWithoutFieldName(): void
    {
        $field = new Gender('gender');

        $options = $field->getOptions();

        $this->assertCount(4, $options);
    }

    /**
     * 3) The "required" validation rule is automatically applied.
     */
    public function testConstructorAppliesRequiredRule(): void
    {
        $field = new Gender('gender');

        $this->assertArrayHasKey('required', $field->getRules());
    }

    /**
     * 4) REGRESSION-STYLE TEST: rendering works through the hookable
     * ___renderGender() method (fixed to match the parent Select class's
     * own hookable ___renderSelect() pattern - it was previously a plain,
     * non-hookable renderGender()).
     */
    public function testRenderProducesCorrectSelectTag(): void
    {
        $field = new Gender('gender');

        $out = $field->renderGender();

        $this->assertStringStartsWith('<select', $out);
        $this->assertStringContainsString('name="gender"', $out);
    }

    // --- "Not specified" instead of "Diverse" ---

    /**
     * Option values of the rendered select, in order
     */
    private function optionValues(Gender $field): array
    {
        preg_match_all('/<option[^>]*value="([^"]*)"[^>]*>([^<]*)</', $field->renderGender(), $m, PREG_SET_ORDER);
        return array_map(fn ($o) => [$o[1], $o[2]], $m);
    }

    public function testDefaultOptionsEndWithNotSpecifiedInsteadOfDiverse(): void
    {
        $options = $this->optionValues(new Gender('gender'));

        $this->assertSame(['', 'Mister', 'Miss', Gender::NOT_SPECIFIED], array_column($options, 0));
        $this->assertSame('Not specified', $options[3][1]);
        $this->assertStringNotContainsString('Diverse', (new Gender('gender'))->renderGender());
    }

    /**
     * "Not specified" has its own value, so it differs from "Please select" -
     * and is converted into an empty value
     */
    public function testNotSpecifiedIsNormalizedToEmptyValue(): void
    {
        $field = new Gender('gender');

        $this->assertNotSame('', Gender::NOT_SPECIFIED);
        $this->assertSame('', $field->normalizeSubmittedValue(Gender::NOT_SPECIFIED));
        $this->assertSame('Miss', $field->normalizeSubmittedValue('Miss'));
        $this->assertSame('', $field->normalizeSubmittedValue(''));
    }

    /**
     * The submitted value of a form: "Not specified" is stored as empty value,
     * also in the mail placeholder
     */
    public function testSubmittedNotSpecifiedIsStoredAsEmptyValue(): void
    {
        $form = new Form('genderform');
        $form->add(new Gender('gender'));

        $post = wire('input')->post;
        $post->set('genderform-gender', Gender::NOT_SPECIFIED);
        try {
            $store = (new \ReflectionProperty(Form::class, 'valueStore'))->getValue($form);
            $store->setValues();
        } finally {
            $post->remove('genderform-gender');
        }

        $this->assertSame('', $form->getValue('gender'));
        $this->assertSame(['genderform-gender' => ''], $form->getValues());
    }

    public function testSubmittedOtherValueStaysUnchanged(): void
    {
        $form = new Form('genderform2');
        $form->add(new Gender('gender'));

        $post = wire('input')->post;
        $post->set('genderform2-gender', 'Miss');
        try {
            $store = (new \ReflectionProperty(Form::class, 'valueStore'))->getValue($form);
            $store->setValues();
        } finally {
            $post->remove('genderform2-gender');
        }

        $this->assertSame('Miss', $form->getValue('gender'));
    }
}
