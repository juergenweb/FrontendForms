<?php

declare(strict_types=1);

namespace FrontendForms;

/*
 * Class for creating a gender select element
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: Gender.php
 * Created: 03.07.2022
 */

use Exception;
use ProcessWire\WireException;
use ProcessWire\WirePermissionException;

/**
 * Class with pre-defined values for creating a gender select field
 */
class Gender extends Select
{

    // value of the option "Not specified" - stored and output as empty value
    public const NOT_SPECIFIED = 'not-specified';

    protected bool $defaultOptions = false; // the default options are used (no options from a PW field)

    /**
     * If you want to use options from a PW field, enter the name of the field inside the constructor
     * fe $gender = new Gender('gender')
     * @param string|null $fieldName
     * @param string $id
     * @throws WireException
     * @throws WirePermissionException|Exception
     */
    public function __construct(string $id, ?string $fieldName = null)
    {
        parent::__construct($id);
        $this->setLabel($this->_('Gender'));
        if ($fieldName) {
            $this->setOptionsFromField($fieldName);
        } else {
            $this->addEmptyOption($this->_('Please select'));
            $this->addOption($this->_('Mister'), $this->_('Mister'));
            $this->addOption($this->_('Miss'), $this->_('Miss'));
            // "Not specified": an own value, so the required rule accepts it and it differs from
            // "Please select" - it is converted into an empty value after submission
            $this->addOption($this->_('Not specified'), self::NOT_SPECIFIED);
            $this->defaultOptions = true;
        }
        $this->setRule('required')->setCustomFieldName($this->_('Gender'));
    }

    /**
     * The option "Not specified" is stored and output as empty value
     * (getValue(), getValues(), mail placeholders)
     * @param mixed $value
     * @return mixed
     */
    public function normalizeSubmittedValue(mixed $value): mixed
    {
        if ($this->defaultOptions && $value === self::NOT_SPECIFIED) {
            return '';
        }
        return $value;
    }

    /**
     * Render the gender select input field
     * @return string
     */
    public function ___renderGender(): string
    {
        return parent::renderSelect();
    }

}
