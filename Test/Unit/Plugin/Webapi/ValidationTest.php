<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Plugin\Webapi;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Webapi\Exception as WebapiException;
use Magento\Framework\Webapi\Request;
use Magento\Framework\Webapi\Rest\Request as RestRequest;
use Magento\Webapi\Controller\Rest\RequestValidator;
use Magento\Webapi\Controller\Rest\Router;
use Magento\Webapi\Controller\Rest\Router\Route;
use Magento\Webapi\Controller\Soap\Request\Handler;
use Magento\Webapi\Model\Soap\Config as SoapConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Form\FormConfig;
use PixelLabs\UniversalCaptcha\Model\Webapi\EndpointGuard;
use PixelLabs\UniversalCaptcha\Plugin\Webapi\RestValidation;
use PixelLabs\UniversalCaptcha\Plugin\Webapi\SoapValidation;

class ValidationTest extends TestCase
{
    private EndpointGuard&MockObject $guard;

    protected function setUp(): void
    {
        $this->guard = $this->createMock(EndpointGuard::class);
    }

    private function rest(): RestValidation
    {
        $route = $this->createMock(Route::class);
        $route->method('getRoutePath')->willReturn('/V1/integration/customer/token');
        $router = $this->createMock(Router::class);
        $router->method('match')->willReturn($route);
        $request = $this->createMock(RestRequest::class);
        $request->method('getHttpMethod')->willReturn('POST');

        return new RestValidation($this->guard, $request, $router);
    }

    public function testRestChecksTheMatchedRouteAfterMagentosOwnValidation(): void
    {
        $calls = new class () {
            /** @var string[] */
            public array $list = [];
        };
        $this->guard->expects(self::once())->method('getFormForRest')
            ->with('POST', '/V1/integration/customer/token')
            ->willReturnCallback(static function () use ($calls) {
                $calls->list[] = 'captcha';

                return null;
            });

        $this->rest()->aroundValidate($this->createMock(RequestValidator::class), static function () use ($calls): void {
            $calls->list[] = 'magento';
        });

        self::assertSame(['magento', 'captcha'], $calls->list, 'Magento validates the request first.');
    }

    public function testRestTurnsARejectedTokenIntoAWebapiError(): void
    {
        $this->guard->method('getFormForRest')->willReturn(new FormConfig('customer_login', 'frontend', true));
        $this->guard->method('assertValid')->willThrowException(new LocalizedException(__('Validation failed.')));

        $this->expectException(WebapiException::class);
        $this->expectExceptionMessage('Validation failed.');
        $this->rest()->aroundValidate($this->createMock(RequestValidator::class), static function (): void {
        });
    }

    private function soap(): SoapValidation
    {
        $soapConfig = $this->createMock(SoapConfig::class);
        $soapConfig->method('getServiceMethodInfo')->willReturn(['class' => 'Acme\\Api\\TokenServiceInterface', 'method' => 'createToken']);
        $request = $this->createMock(Request::class);
        $request->method('getRequestedServices')->willReturn(['acmeTokenServiceV1']);

        return new SoapValidation($this->guard, $request, $soapConfig);
    }

    public function testSoapRefusesAProtectedOperationToAnyoneButAnIntegration(): void
    {
        $this->guard->method('getFormForService')->with('Acme\\Api\\TokenServiceInterface', 'createToken')
            ->willReturn(new FormConfig('customer_login', 'frontend', true));
        $this->guard->method('isIntegration')->willReturn(false);

        $this->expectException(WebapiException::class);
        $this->expectExceptionMessage('Operation is available only to integrations');
        $this->soap()->before__call($this->createMock(Handler::class), 'acmeTokenServiceV1CreateToken', []);
    }

    public function testSoapLetsIntegrationsAndUnprotectedOperationsThrough(): void
    {
        $this->guard->method('getFormForService')->willReturnOnConsecutiveCalls(
            new FormConfig('customer_login', 'frontend', true),
            null
        );
        $this->guard->method('isIntegration')->willReturn(true);

        $this->soap()->before__call($this->createMock(Handler::class), 'acmeTokenServiceV1CreateToken', []);
        $this->soap()->before__call($this->createMock(Handler::class), 'acmeOtherServiceV1Get', []);
        $this->addToAssertionCount(1);
    }
}
