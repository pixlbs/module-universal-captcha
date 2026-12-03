<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Model\Provider;

use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;
use PixelLabs\UniversalCaptcha\Model\Logger;
use PixelLabs\UniversalCaptcha\Model\Provider\Hcaptcha;

class HcaptchaTest extends TestCase
{
    private Curl&MockObject $curl;
    private Json&MockObject $json;
    private ConfigReader&MockObject $config;
    private Hcaptcha $provider;

    protected function setUp(): void
    {
        $this->curl = $this->createMock(Curl::class);
        $this->json = $this->createMock(Json::class);
        $this->config = $this->createMock(ConfigReader::class);
        $this->provider = new Hcaptcha(
            $this->curl,
            $this->json,
            $this->config,
            $this->createMock(Logger::class)
        );
    }

    public function testItVerifiesWhenTheProviderReportsSuccess(): void
    {
        $this->config->method('getSecretKey')->with('hcaptcha')->willReturn('secret');
        $this->json->method('unserialize')->willReturn(['success' => true]);

        self::assertTrue($this->provider->verify('token', '203.0.113.7', 'shop.test'));
    }

    public function testItForwardsTheRemoteIp(): void
    {
        $this->config->method('getSecretKey')->willReturn('secret');
        $this->json->method('unserialize')->willReturn(['success' => true]);

        $this->curl->expects(self::once())->method('post')->with(
            self::anything(),
            ['secret' => 'secret', 'response' => 'token', 'remoteip' => '203.0.113.7']
        );

        self::assertTrue($this->provider->verify('token', '203.0.113.7', 'shop.test'));
    }

    public function testItRejectsWhenTheProviderReportsFailure(): void
    {
        $this->config->method('getSecretKey')->with('hcaptcha')->willReturn('secret');
        $this->json->method('unserialize')->willReturn([
            'success' => false,
            'error-codes' => ['invalid-input-response'],
        ]);

        self::assertFalse($this->provider->verify('token', '203.0.113.7', 'shop.test'));
    }

    public function testDescriptorDescribesAWidget(): void
    {
        $this->config->method('getSiteKey')->with('hcaptcha')->willReturn('SITE');

        $descriptor = $this->provider->getClientDescriptor();

        self::assertSame('widget', $descriptor['style']);
        self::assertSame('hcaptcha', $descriptor['global']);
        self::assertSame('SITE', $descriptor['render']['sitekey']);
    }
}
