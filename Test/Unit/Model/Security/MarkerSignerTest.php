<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Model\Security;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Exception\RuntimeException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Security\MarkerSigner;

class MarkerSignerTest extends TestCase
{
    private DeploymentConfig&MockObject $deploymentConfig;
    private MarkerSigner $signer;

    protected function setUp(): void
    {
        $this->deploymentConfig = $this->createMock(DeploymentConfig::class);
        $this->deploymentConfig->method('get')->willReturn('unit-test-crypt-key');
        $this->signer = new MarkerSigner($this->deploymentConfig);
    }

    public function testItRoundTripsAPayload(): void
    {
        $signed = $this->signer->sign('customer_login');

        self::assertNotSame('customer_login', $signed);
        self::assertSame('customer_login', $this->signer->verify($signed));
    }

    public function testItRejectsATamperedPayload(): void
    {
        $signed = $this->signer->sign('customer_login');
        $tampered = str_replace('customer_login', 'admin_login', $signed);

        self::assertNull($this->signer->verify($tampered));
    }

    public function testItRejectsAMissingOrMalformedToken(): void
    {
        self::assertNull($this->signer->verify(null));
        self::assertNull($this->signer->verify(''));
        self::assertNull($this->signer->verify('no-separator-here'));
    }

    public function testTheLastKeyIsUsedAfterRotation(): void
    {
        $this->deploymentConfig = $this->createMock(DeploymentConfig::class);
        $this->deploymentConfig->method('get')->willReturn("old-key\nnew-key");
        $signer = new MarkerSigner($this->deploymentConfig);

        self::assertSame('contact', $signer->verify($signer->sign('contact')));
    }

    /**
     * @dataProvider missingKeyProvider
     */
    public function testItRefusesToSignWithoutACryptKey(?string $cryptKey): void
    {
        $deploymentConfig = $this->createMock(DeploymentConfig::class);
        $deploymentConfig->method('get')->willReturn($cryptKey);
        $signer = new MarkerSigner($deploymentConfig);

        $this->expectException(RuntimeException::class);
        $signer->sign('contact');
    }

    public function testItRefusesToVerifyWithoutACryptKey(): void
    {
        $deploymentConfig = $this->createMock(DeploymentConfig::class);
        $deploymentConfig->method('get')->willReturn(null);
        $signer = new MarkerSigner($deploymentConfig);

        $this->expectException(RuntimeException::class);
        $signer->verify('contact.' . hash_hmac('sha256', 'contact', ''));
    }

    /**
     * @return array<string, array{?string}>
     */
    public static function missingKeyProvider(): array
    {
        return [
            'unset' => [null],
            'empty' => [''],
            'whitespace only' => ["  \n "],
        ];
    }
}
