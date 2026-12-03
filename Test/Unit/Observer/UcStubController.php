<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Observer;

use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\ResponseInterface;

/**
 * Minimal controller-action stub used to exercise the observer's controller-class matching.
 */
class UcStubController implements ActionInterface
{
    public function execute(): ResponseInterface
    {
        return new class () implements ResponseInterface {
            public function sendResponse(): void
            {
            }
        };
    }
}
