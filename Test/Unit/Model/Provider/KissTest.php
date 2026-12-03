<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Model\Provider;

use Magento\Framework\App\DeploymentConfig;
use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Provider\Kiss;
use PixelLabs\UniversalCaptcha\Model\Security\MarkerSigner;

class KissTest extends TestCase
{
    private MarkerSigner $signer;
    private Kiss $provider;

    protected function setUp(): void
    {
        $deploymentConfig = $this->createMock(DeploymentConfig::class);
        $deploymentConfig->method('get')->willReturn('unit-test-crypt-key');
        $this->signer = new MarkerSigner($deploymentConfig);

        $this->provider = new Kiss($this->signer);
    }

    public function testItAcceptsTheDescriptorTokenItIssued(): void
    {
        $token = $this->provider->getClientDescriptor()['token'];

        self::assertTrue($this->provider->verify($token, '203.0.113.7', 'shop.test'));
    }

    public function testItRejectsAForgedToken(): void
    {
        self::assertFalse($this->provider->verify('the cat', '203.0.113.7', 'shop.test'));
        self::assertNotEmpty($this->provider->getErrorMessages());
    }

    public function testErrorsFromAPreviousVerifyDoNotLeakIntoTheNext(): void
    {
        self::assertFalse($this->provider->verify('forged', '203.0.113.7', 'shop.test'));
        self::assertSame(['invalid-response'], $this->provider->getErrorCodes());

        $token = $this->provider->getClientDescriptor()['token'];
        self::assertTrue($this->provider->verify($token, '203.0.113.7', 'shop.test'));
        self::assertSame([], $this->provider->getErrorCodes());
        self::assertSame([], $this->provider->getErrorMessages());
    }

    public function testItRejectsAMissingToken(): void
    {
        self::assertFalse($this->provider->verify(null, '203.0.113.7', 'shop.test'));
    }

    public function testDescriptorIsAFieldStyleSignedToken(): void
    {
        $descriptor = $this->provider->getClientDescriptor();

        self::assertSame('field', $descriptor['style']);
        self::assertSame('kiss', $this->signer->verify($descriptor['token']));
        self::assertSame([], $this->provider->getCspHosts());
    }
}
