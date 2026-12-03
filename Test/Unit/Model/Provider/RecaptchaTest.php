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
use PixelLabs\UniversalCaptcha\Model\Provider\Recaptcha;

class RecaptchaTest extends TestCase
{
    private const VALID = ['hostname' => 'shop.test', 'action' => 'submit'];

    private Curl&MockObject $curl;
    private Json&MockObject $json;
    private ConfigReader&MockObject $config;

    protected function setUp(): void
    {
        $this->curl = $this->createMock(Curl::class);
        $this->json = $this->createMock(Json::class);
        $this->config = $this->createMock(ConfigReader::class);
        $this->config->method('getSecretKey')->with('recaptcha')->willReturn('secret');
    }

    public function testItRejectsAScoreBelowTheThreshold(): void
    {
        $this->config->method('getRecaptchaScoreThreshold')->willReturn(0.5);
        $this->json->method('unserialize')->willReturn(['success' => true, 'score' => 0.3] + self::VALID);

        self::assertFalse($this->provider()->verify('token', '203.0.113.7', 'shop.test'));
    }

    public function testItAcceptsAScoreAtOrAboveTheThreshold(): void
    {
        $this->config->method('getRecaptchaScoreThreshold')->willReturn(0.5);
        $this->json->method('unserialize')->willReturn(['success' => true, 'score' => 0.9] + self::VALID);

        self::assertTrue($this->provider()->verify('token', '203.0.113.7', 'shop.test'));
    }

    public function testItAcceptsSuccessWhenNoScoreIsReturned(): void
    {
        $this->json->method('unserialize')->willReturn(['success' => true] + self::VALID);

        self::assertTrue($this->provider()->verify('token', '203.0.113.7', 'shop.test'));
    }

    public function testItRejectsATokenSolvedOnAnotherHostname(): void
    {
        $this->config->method('getRecaptchaScoreThreshold')->willReturn(0.5);
        $this->json->method('unserialize')->willReturn(
            ['success' => true, 'score' => 0.9, 'hostname' => 'evil.example', 'action' => 'submit']
        );

        $provider = $this->provider();
        self::assertFalse($provider->verify('token', '203.0.113.7', 'shop.test'));
        self::assertSame(['hostname-mismatch'], $provider->getErrorCodes());
    }

    public function testItRejectsATokenIssuedForAnotherAction(): void
    {
        $this->config->method('getRecaptchaScoreThreshold')->willReturn(0.5);
        $this->json->method('unserialize')->willReturn(
            ['success' => true, 'score' => 0.9, 'hostname' => 'shop.test', 'action' => 'homepage']
        );

        $provider = $this->provider();
        self::assertFalse($provider->verify('token', '203.0.113.7', 'shop.test'));
        self::assertSame(['action-mismatch'], $provider->getErrorCodes());
        self::assertFalse($provider->hasServiceError());
    }

    public function testItForwardsTheRemoteIp(): void
    {
        $this->config->method('getRecaptchaScoreThreshold')->willReturn(0.5);
        $this->json->method('unserialize')->willReturn(['success' => true, 'score' => 0.9] + self::VALID);

        $this->curl->expects(self::once())->method('post')->with(
            self::anything(),
            ['secret' => 'secret', 'response' => 'token', 'remoteip' => '203.0.113.7']
        );

        self::assertTrue($this->provider()->verify('token', '203.0.113.7', 'shop.test'));
    }

    public function testDescriptorDescribesAnInvisibleV3Flow(): void
    {
        $this->config->method('getSiteKey')->with('recaptcha')->willReturn('SITE');

        $descriptor = $this->provider()->getClientDescriptor();

        self::assertSame('invisible', $descriptor['style']);
        self::assertSame('grecaptcha', $descriptor['global']);
        self::assertStringContainsString('render=SITE', $descriptor['script']);
        self::assertSame('SITE', $descriptor['execute']['sitekey']);
        self::assertSame('submit', $descriptor['execute']['action']);
    }

    private function provider(): Recaptcha
    {
        return new Recaptcha($this->curl, $this->json, $this->config, $this->createMock(Logger::class));
    }
}
