<?php

declare(strict_types=1);

namespace FrontendForms;

/*
 * Class for creating a language select element
 * Contains all languages installed on the site
 * Outputs the language names always in the current user language
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: Language.php
 * Created: 06.03.2023
 * Optimized via Claude AI 06.05.26
 */

use ProcessWire\LanguagesPageFieldValue;
use ProcessWire\WireException;
use ProcessWire\WirePermissionException;

class Language extends Select
{
    protected int|null $fixed_lang_id = null; // set fixed language as default independent of site language
    protected int $user_lang_id = 1010; // the current site language

    /**
     * @param string $id
     * @throws WireException
     * @throws WirePermissionException
     */
    public function __construct(string $id)
    {
        parent::__construct($id);

        // without the LanguageSupport module there is neither $languages nor $user->language
        $languages = $this->wire('languages');
        if ($languages && $this->user->language) {
            $this->user_lang_id = (int) $this->user->language->id;
        }
        $this->setLabel($this->_('Language'));

        $languageIDs = [];
        foreach ($languages ?? [] as $lang) {
            $languageIDs[] = $lang->id;
            $title = $lang->title instanceof LanguagesPageFieldValue
                ? $lang->title->getLanguageValue($this->user_lang_id)
                : $lang->title;
            $this->addOption($title, (string)$lang->id);
        }

        $this->setRule('required')->setCustomFieldName($this->_('Language'));
        $this->setRule('integer');
        $this->setRule('In', $languageIDs);
    }

    /**
     * Set a fixed language to be selected
     * @param int $id
     * @return $this
     */
    public function setFixedLanguageID(int $id): self
    {
        $this->fixed_lang_id = $id;
        return $this;
    }

    /**
     * Render the language select input field
     * Render it only if it is a multi-language site, otherwise output only an empty string
     * (also if the LanguageSupport module is not installed at all)
     * @return string
     * @throws WireException
     */
    public function ___renderLanguage(): string
    {
        $languages = $this->wire('languages');
        if ($languages && count($languages) > 1) {
            $this->setDefaultValue($this->fixed_lang_id ?? $this->user_lang_id);
            return parent::renderSelect();
        }
        return '';
    }
}