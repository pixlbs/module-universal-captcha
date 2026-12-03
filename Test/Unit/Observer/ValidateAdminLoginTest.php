<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Observer;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Event\Observer;
use Magento\Framework\Exception\Plugin\AuthenticationException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;
use PixelLabs\UniversalCaptcha\Model\Form\FormConfig;
use PixelLabs\UniversalCaptcha\Model\Form\FormRegistry;
use PixelLabs\UniversalCaptcha\Model\TokenVerifier;
use PixelLabs\UniversalCaptcha\Observer\ValidateAdminLogin;

class ValidateAdminLoginTest extends TestCase
{
    private ConfigReader&MockObject $config;
    private FormRegistry&MockObject $registry;
    private TokenVerifier&MockObject $verifier;
    private HttpRequest&MockObject $request;

    protected function setUp(): void
    {
        $this->config = $this->createMock(ConfigReader::class);
        $this->config->method('isEnabled')->willReturn(true);
        $this->registry = $this->createMock(FormRegistry::class);
        $this->verifier = $this->createMock(TokenVerifier::class);
        $this->request = $this->createMock(HttpRequest::class);
    }

    private function observe(bool $enabled = true): void
    {
        $this->registry->method('getById')->with('admin_login')->willReturn(
            new FormConfig('admin_login', 'adminhtml', $enabled, '#login-form', null, 'Admin Login', 'admin_user_authenticate_before')
        );
        (new ValidateAdminLogin($this->config, $this->registry, $this->verifier, $this->request))->execute(new Observer());
    }

    public function testALoginWithAValidTokenGoesOn(): void
    {
        $this->request->method('isPost')->willReturn(true);
        $this->verifier->expects(self::once())->method('verify')->with($this->request, 'admin_login', 'adminhtml')->willReturn(null);

        $this->observe();
    }

    public function testALoginWithoutAValidTokenFailsLikeAWrongPassword(): void
    {
        $this->request->method('isPost')->willReturn(true);
        $this->verifier->method('verify')->willReturn([__('missing token')]);

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('Security validation error: missing token');
        $this->observe();
    }

    public function testOnlyALoginPostIsAsked(): void
    {
        $this->request->method('isPost')->willReturn(false);
        $this->verifier->expects(self::never())->method('verify');

        $this->observe();
    }

    public function testADisabledFormIsNotChecked(): void
    {
        $this->request->method('isPost')->willReturn(true);
        $this->verifier->expects(self::never())->method('verify');

        $this->observe(false);
    }
}
