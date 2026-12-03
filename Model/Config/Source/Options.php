<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * A fixed list of options, given in etc/adminhtml/di.xml (the Theme, size and badge position virtual types).
 */
class Options implements OptionSourceInterface
{
    /**
     * @param array<string, string> $options value => label
     */
    public function __construct(
        private readonly array $options = []
    ) {
    }

    /**
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        $options = [];
        foreach ($this->options as $value => $label) {
            $options[] = ['value' => (string) $value, 'label' => __($label)];
        }

        return $options;
    }
}
