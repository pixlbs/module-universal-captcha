<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model\Config\Backend;

use Magento\Config\Model\Config\Backend\Serialized;
use PixelLabs\UniversalCaptcha\Model\Form\FormConfig;

/**
 * Stores the per-form enabled toggles as a `{form_id: "0"|"1"}` map. Only an explicit "0" turns
 * protection off; anything malformed keeps the form protected.
 */
class FormStates extends Serialized
{
    public function beforeSave()
    {
        $value = $this->getValue();
        if (\is_array($value)) {
            $states = [];
            foreach ($value as $formId => $enabled) {
                if (FormConfig::isValidId((string) $formId)) {
                    $states[(string) $formId] = $enabled === '0' ? '0' : '1';
                }
            }
            $this->setValue($states);
        }

        return parent::beforeSave();
    }
}
