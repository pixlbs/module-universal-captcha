<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model\Config\Backend;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

/**
 * Rejects a reCAPTCHA minimum score outside 0.0–1.0; a non-numeric value would otherwise read as 0
 * and silently accept every score. Empty falls back to the default threshold.
 */
class ScoreThreshold extends Value
{
    /**
     * @throws LocalizedException
     */
    public function beforeSave()
    {
        $value = trim((string) $this->getValue());

        if ($value !== '' && (!is_numeric($value) || (float) $value < 0 || (float) $value > 1)) {
            throw new LocalizedException(__('The reCAPTCHA minimum score must be a number between 0.0 and 1.0.'));
        }

        $this->setValue($value);

        return parent::beforeSave();
    }
}
