<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Model;

use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;
use PixelLabs\UniversalCaptcha\Model\Provider\ProviderInterface;
use PixelLabs\UniversalCaptcha\Model\ProviderPool;

class ProviderPoolTest extends TestCase
{
    public function testItResolvesTheProviderForTheAreaCode(): void
    {
        $turnstile = $this->createMock(ProviderInterface::class);

        $config = $this->createMock(ConfigReader::class);
        $config->method('getProvider')->with('frontend')->willReturn('turnstile');

        $pool = new ProviderPool($config, ['turnstile' => $turnstile]);

        self::assertSame($turnstile, $pool->getForArea('frontend'));
        self::assertSame(['turnstile' => $turnstile], $pool->getProviders());
    }

    public function testItThrowsWhenNoProviderIsConfiguredForTheCode(): void
    {
        $config = $this->createMock(ConfigReader::class);
        $config->method('getProvider')->willReturn('missing');

        $pool = new ProviderPool($config, []);

        $this->expectException(LocalizedException::class);
        $pool->getForArea('frontend');
    }
}
