<?php

declare(strict_types=1);

namespace FrontendForms\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ProcessWire\Field;
use ProcessWire\FrontendForms;
use ProcessWire\Page;

/**
 * Unit tests for FrontendForms::getCommentFieldAssets() - decides which CSS/JS files of
 * FrontendComments are embedded for a comment field on a page (used by addAssets()).
 *
 * The method only reads the field settings and page properties, so plain Field and Page
 * objects are enough: the FrontendComments module does not need to be installed.
 */
final class CommentFieldAssetsTest extends TestCase
{
    private function field(array $settings = []): Field
    {
        $field = new Field();
        $field->name = 'ff_test_comments'; // a name no real field uses
        foreach ($settings as $key => $value) {
            $field->set($key, $value);
        }
        return $field;
    }

    private function page(array $properties = []): Page
    {
        $page = new Page();
        foreach ($properties as $key => $value) {
            $page->set($key, $value);
        }
        return $page;
    }

    // --- field settings ---

    public function testSettingsNeverSavedEmbedsJsAndCssButNoStars(): void
    {
        $assets = FrontendForms::getCommentFieldAssets($this->field(), $this->page());

        $this->assertSame(['js' => true, 'css' => true, 'stars' => false], $assets);
    }

    /**
     * The bug: after saving the field settings in the backend, both settings exist with the
     * value 0 (= do not remove) - the files must still be embedded.
     */
    public function testSettingsSavedWithZeroStillEmbedJsAndCss(): void
    {
        $field = $this->field([
            'input_removeFrontendCommentsJS' => 0,
            'input_removeFrontendCommentsCSS' => 0,
        ]);

        $assets = FrontendForms::getCommentFieldAssets($field, $this->page());

        $this->assertTrue($assets['js']);
        $this->assertTrue($assets['css']);
    }

    public function testRemoveSettingsDisableJsAndCss(): void
    {
        $field = $this->field([
            'input_removeFrontendCommentsJS' => 1,
            'input_removeFrontendCommentsCSS' => 1,
        ]);

        $assets = FrontendForms::getCommentFieldAssets($field, $this->page());

        $this->assertFalse($assets['js']);
        $this->assertFalse($assets['css']);
    }

    public function testJsAndCssSettingsAreIndependent(): void
    {
        $field = $this->field([
            'input_removeFrontendCommentsJS' => 1,
            'input_removeFrontendCommentsCSS' => 0,
        ]);

        $assets = FrontendForms::getCommentFieldAssets($field, $this->page());

        $this->assertFalse($assets['js']);
        $this->assertTrue($assets['css']);
    }

    public static function starsProvider(): array
    {
        return [
            'enabled' => [1, true],
            'disabled' => [0, false],
        ];
    }

    #[DataProvider('starsProvider')]
    public function testStarsFollowTheFieldSetting(int $setting, bool $expected): void
    {
        $assets = FrontendForms::getCommentFieldAssets($this->field(['input_fc_stars' => $setting]), $this->page());

        $this->assertSame($expected, $assets['stars']);
    }

    // --- overwrites in the template ($comments->removeJS()/removeCSS()) ---

    /**
     * $comments->removeJS(false) / removeCSS(false) set the page properties to true
     */
    public function testTemplateCanEnableAssetsRemovedInTheFieldSettings(): void
    {
        $field = $this->field([
            'input_removeFrontendCommentsJS' => 1,
            'input_removeFrontendCommentsCSS' => 1,
        ]);
        $page = $this->page([
            'useCommentJSff_test_comments' => true,
            'useCommentCSSff_test_comments' => true,
        ]);

        $assets = FrontendForms::getCommentFieldAssets($field, $page);

        $this->assertTrue($assets['js']);
        $this->assertTrue($assets['css']);
    }

    /**
     * $comments->removeJS(true) / removeCSS(true) set the page properties to false
     */
    public function testTemplateCanRemoveAssetsEnabledInTheFieldSettings(): void
    {
        $page = $this->page([
            'useCommentJSff_test_comments' => false,
            'useCommentCSSff_test_comments' => false,
        ]);

        $assets = FrontendForms::getCommentFieldAssets($this->field(), $page);

        $this->assertFalse($assets['js']);
        $this->assertFalse($assets['css']);
    }

    public function testTemplateCanOverwriteTheStarsSetting(): void
    {
        $page = $this->page(['useCommentStarsff_test_comments' => 1]);

        $assets = FrontendForms::getCommentFieldAssets($this->field(['input_fc_stars' => 0]), $page);

        $this->assertTrue($assets['stars']);
    }

    public function testOverwritesOnlyAffectTheirOwnField(): void
    {
        // page property for another comment field
        $page = $this->page(['useCommentJSgaestebuch' => false]);

        $assets = FrontendForms::getCommentFieldAssets($this->field(), $page);

        $this->assertTrue($assets['js']);
    }
}
