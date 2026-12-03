<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Model\Webapi;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\PhpEnvironment\Request;
use Magento\Webapi\Model\Config as WebapiConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;
use PixelLabs\UniversalCaptcha\Model\Form\FormConfig;
use PixelLabs\UniversalCaptcha\Model\Form\FormRegistry;
use PixelLabs\UniversalCaptcha\Model\TokenVerifier;
use PixelLabs\UniversalCaptcha\Model\Webapi\EndpointGuard;

class EndpointGuardTest extends TestCase
{
    private ConfigReader&MockObject $config;
    private FormRegistry&MockObject $registry;
    private TokenVerifier&MockObject $verifier;
    private UserContextInterface&MockObject $userContext;
    private EndpointGuard $guard;
    private FormConfig $form;

    protected function setUp(): void
    {
        $this->config = $this->createMock(ConfigReader::class);
        $this->config->method('getValidationFailureMessage')->willReturn('Validation failed.');
        $this->config->method('getTechnicalFailureMessage')->willReturn('Technical failure.');
        $this->registry = $this->createMock(FormRegistry::class);
        $this->verifier = $this->createMock(TokenVerifier::class);
        $this->userContext = $this->createMock(UserContextInterface::class);
        $webapiConfig = $this->createMock(WebapiConfig::class);
        $webapiConfig->method('getServices')->willReturn(['routes' => [
            '/V1/integration/customer/token' => ['POST' => [
                'service' => ['class' => 'Acme\\Api\\TokenServiceInterface', 'method' => 'createToken'],
            ]],
        ]]);
        $this->form = new FormConfig('customer_login', 'frontend', true);

        $this->guard = new EndpointGuard($this->config, $this->registry, $this->verifier, $this->userContext, $webapiConfig);
    }

    public function testNothingIsProtectedWhileTheModuleIsOff(): void
    {
        $this->config->method('isEnabled')->willReturn(false);
        $this->registry->expects(self::never())->method('getFormForRest');

        self::assertNull($this->guard->getFormForRest('POST', '/V1/customers'));
        self::assertNull($this->guard->getFormForMutation('createCustomerV2'));
    }

    public function testASoapOperationIsProtectedThroughItsServicesRestRoute(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->registry->method('getFormForRest')->with('POST', '/V1/integration/customer/token')->willReturn($this->form);

        self::assertSame($this->form, $this->guard->getFormForService('\\Acme\\Api\\TokenServiceInterface', 'createToken'));
        self::assertNull($this->guard->getFormForService('Acme\\Api\\TokenServiceInterface', 'revokeToken'));
    }

    public function testIntegrationsAreNeverAsked(): void
    {
        $this->userContext->method('getUserType')->willReturn(UserContextInterface::USER_TYPE_INTEGRATION);
        $this->verifier->expects(self::never())->method('verify');

        $this->guard->assertValid($this->createMock(Request::class), $this->form);
    }

    public function testAValidTokenPasses(): void
    {
        $request = $this->createMock(Request::class);
        $this->verifier->expects(self::once())->method('verify')->with($request, 'customer_login', 'frontend')->willReturn(null);

        $this->guard->assertValid($request, $this->form);
    }

    public function testARejectedTokenFailsWithTheValidationMessage(): void
    {
        $this->verifier->method('verify')->willReturn([__('bad token')]);
        $this->verifier->method('wasServiceError')->willReturn(false);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Validation failed.');
        $this->guard->assertValid($this->createMock(Request::class), $this->form);
    }

    public function testAProviderThatCantBeAskedFailsWithTheTechnicalMessage(): void
    {
        $this->verifier->method('verify')->willReturn([__('unavailable')]);
        $this->verifier->method('wasServiceError')->willReturn(true);

        $this->expectExceptionMessage('Technical failure.');
        $this->guard->assertValid($this->createMock(Request::class), $this->form);
    }
}
