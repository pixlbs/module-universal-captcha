<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model;

use Magento\Framework\Exception\LocalizedException;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;
use PixelLabs\UniversalCaptcha\Model\Provider\ProviderInterface;

/**
 * Pool of captcha providers keyed by code; resolves the active one for an area from config.
 */
class ProviderPool
{
    /**
     * @param array<string, ProviderInterface> $providers
     */
    public function __construct(
        private readonly ConfigReader $config,
        private readonly array $providers
    ) {
    }

    /**
     * @return array<string, ProviderInterface>
     */
    public function getProviders(): array
    {
        return $this->providers;
    }


    /**
     * @throws LocalizedException
     */
    public function getForArea(string $area): ProviderInterface
    {
        $code = $this->config->getProvider($area);
        if (!isset($this->providers[$code])) {
            throw new LocalizedException(__('No captcha provider configured for "%1".', $code));
        }

        return $this->providers[$code];
    }
}
