<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model\Csp;

use Magento\Csp\Api\Data\PolicyInterface;
use Magento\Csp\Api\PolicyCollectorInterface;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;
use PixelLabs\UniversalCaptcha\Model\ProviderPool;

/**
 * Dynamically whitelists CSP fetch sources for the captcha provider that is actually active in the
 * current area. Each provider declares its own hosts on its renderer, so a strict CSP is never
 * loosened for a captcha service the store does not use.
 */
class ProviderPolicyCollector implements PolicyCollectorInterface
{
    /** Fetch directives the active provider's hosts are added to. */
    private const DIRECTIVES = ['script-src', 'frame-src', 'style-src', 'connect-src'];

    public function __construct(
        private readonly ConfigReader $config,
        private readonly ProviderPool $providerPool,
        private readonly State $state
    ) {
    }

    /**
     * @param PolicyInterface[] $defaultPolicies
     * @return PolicyInterface[]
     */
    public function collect(array $defaultPolicies = []): array
    {
        if (!$this->config->isEnabled()) {
            return $defaultPolicies;
        }

        try {
            $hosts = $this->providerPool->getForArea($this->resolveArea())->getCspHosts();
        } catch (\Throwable) {
            return $defaultPolicies;
        }

        if ($hosts === []) {
            return $defaultPolicies;
        }

        $policies = $defaultPolicies;
        foreach (self::DIRECTIVES as $directive) {
            $policies[] = new FetchPolicy($directive, false, $hosts);
        }

        return $policies;
    }

    private function resolveArea(): string
    {
        try {
            $area = $this->state->getAreaCode();
        } catch (\Throwable) {
            $area = Area::AREA_FRONTEND;
        }

        return $area === Area::AREA_ADMINHTML ? Area::AREA_ADMINHTML : Area::AREA_FRONTEND;
    }
}
