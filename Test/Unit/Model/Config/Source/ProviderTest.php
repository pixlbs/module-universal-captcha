<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Model\Config\Source;

use Magento\Framework\Phrase;
use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Config\Source\Provider;
use PixelLabs\UniversalCaptcha\Model\Provider\ProviderInterface;
use PixelLabs\UniversalCaptcha\Model\ProviderPool;

class ProviderTest extends TestCase
{
    public function testItBuildsOptionsFromTheProviderPool(): void
    {
        $kiss = $this->createMock(ProviderInterface::class);
        $kiss->method('getLabel')->willReturn(new Phrase('KISS'));
        $turnstile = $this->createMock(ProviderInterface::class);
        $turnstile->method('getLabel')->willReturn(new Phrase('Cloudflare Turnstile'));

        $providerPool = $this->createMock(ProviderPool::class);
        $providerPool->method('getProviders')->willReturn(['kiss' => $kiss, 'turnstile' => $turnstile]);

        $options = (new Provider($providerPool))->toOptionArray();

        self::assertSame(['kiss', 'turnstile'], array_column($options, 'value'));
        self::assertSame(
            ['KISS', 'Cloudflare Turnstile'],
            array_map('strval', array_column($options, 'label'))
        );
    }
}
