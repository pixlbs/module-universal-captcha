<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\Phrase;
use PixelLabs\UniversalCaptcha\Model\ProviderPool;

class Provider implements OptionSourceInterface
{
    public function __construct(
        private readonly ProviderPool $providerPool
    ) {
    }

    /**
     * @return array<int, array{value: string, label: Phrase}>
     */
    public function toOptionArray(): array
    {
        $options = [];
        foreach ($this->providerPool->getProviders() as $code => $provider) {
            $options[] = [
                'value' => $code,
                'label' => $provider->getLabel(),
            ];
        }

        return $options;
    }
}
