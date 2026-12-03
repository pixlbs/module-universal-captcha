<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model\Config\Definition;

use Magento\Framework\Config\SchemaLocatorInterface;
use Magento\Framework\Module\Dir;
use Magento\Framework\Module\Dir\Reader as ModuleDirReader;

/**
 * etc/universal_captcha.xsd, for the merged and the per-file validation.
 */
class SchemaLocator implements SchemaLocatorInterface
{
    private string $schema;

    public function __construct(ModuleDirReader $moduleReader)
    {
        $this->schema = $moduleReader->getModuleDir(Dir::MODULE_ETC_DIR, 'PixelLabs_UniversalCaptcha')
            . '/universal_captcha.xsd';
    }

    public function getSchema(): string
    {
        return $this->schema;
    }

    public function getPerFileSchema(): string
    {
        return $this->schema;
    }
}
