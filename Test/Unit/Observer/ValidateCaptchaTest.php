<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Observer;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;
use PixelLabs\UniversalCaptcha\Model\Form\FormConfig;
use PixelLabs\UniversalCaptcha\Model\Form\FormRegistry;
use PixelLabs\UniversalCaptcha\Model\Logger;
use PixelLabs\UniversalCaptcha\Model\Provider\ProviderInterface;
use PixelLabs\UniversalCaptcha\Model\ProviderPool;
use PixelLabs\UniversalCaptcha\Model\RejectionResponder;
use PixelLabs\UniversalCaptcha\Model\Security\MarkerSigner;
use PixelLabs\UniversalCaptcha\Model\TokenVerifier;
use PixelLabs\UniversalCaptcha\Observer\ValidateCaptcha;

class ValidateCaptchaTest extends TestCase
{
    private ConfigReader&MockObject $config;
    private ProviderPool&MockObject $providerPool;
    private FormRegistry&MockObject $formRegistry;
    private MarkerSigner $signer;
    private RejectionResponder&MockObject $responder;
    private ProviderInterface&MockObject $provider;
    private Logger&MockObject $logger;
    private RemoteAddress&MockObject $remoteAddress;
    private ValidateCaptcha $observer;

    protected function setUp(): void
    {
        $deploymentConfig = $this->createMock(DeploymentConfig::class);
        $deploymentConfig->method('get')->willReturn('unit-test-crypt-key');
        $this->signer = new MarkerSigner($deploymentConfig);

        $this->config = $this->createMock(ConfigReader::class);
        $this->providerPool = $this->createMock(ProviderPool::class);
        $this->formRegistry = $this->createMock(FormRegistry::class);
        $this->responder = $this->createMock(RejectionResponder::class);
        $this->provider = $this->createMock(ProviderInterface::class);
        $this->logger = $this->createMock(Logger::class);
        $this->remoteAddress = $this->createMock(RemoteAddress::class);
        $this->remoteAddress->method('getRemoteAddress')->willReturn('203.0.113.7');

        $this->providerPool->method('getForArea')->willReturn($this->provider);
        $this->config->method('getProvider')->willReturn('turnstile');

        $this->observer = $this->makeValidator($this->signer);
    }

    public function testItBlocksAKnownFormWhenTheTokenIsInvalid(): void
    {
        $action = new UcStubController();
        $this->config->method('isEnabled')->willReturn(true);
        $this->formRegistry->method('getControllerMap')
            ->willReturn([UcStubController::class => 'customer_login']);
        $this->provider->method('verify')->willReturn(false);
        $this->provider->method('getErrorMessages')->willReturn(['bad token']);

        $this->responder->expects(self::once())->method('reject');

        $this->observer->execute($this->makeObserver($action, [ValidateCaptcha::TOKEN_FIELD => 'x']));
    }

    public function testTheProvidersReasonsAreHandedToTheResponderAsIs(): void
    {
        $reason = __('the response parameter is invalid or has expired.');
        $this->config->method('isEnabled')->willReturn(true);
        $this->formRegistry->method('getControllerMap')
            ->willReturn([UcStubController::class => 'customer_login']);
        $this->provider->method('verify')->willReturn(false);
        $this->provider->method('getErrorMessages')->willReturn([$reason]);

        $this->responder->expects(self::once())->method('reject')->with(self::isInstanceOf(HttpRequest::class), [$reason]);

        $this->observer->execute($this->makeObserver(new UcStubController(), [ValidateCaptcha::TOKEN_FIELD => 'x']));
    }

    public function testItIgnoresAPostInAnotherArea(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->formRegistry->expects(self::once())->method('getControllerMap')->with('frontend')->willReturn([]);

        $this->responder->expects(self::never())->method('reject');

        $this->observer->execute($this->makeObserver(new UcStubController(), []));
    }

    public function testItAllowsAKnownFormWhenTheTokenIsValid(): void
    {
        $action = new UcStubController();
        $this->config->method('isEnabled')->willReturn(true);
        $this->formRegistry->method('getControllerMap')
            ->willReturn([UcStubController::class => 'customer_login']);
        $this->provider->method('verify')->willReturn(true);

        $this->responder->expects(self::never())->method('reject');

        $this->observer->execute($this->makeObserver($action, [ValidateCaptcha::TOKEN_FIELD => 'good']));
    }

    public function testItEnforcesACustomFormViaTheSignedMarker(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->formRegistry->method('getControllerMap')->willReturn([]);
        $this->formRegistry->method('getById')->with('custom_form')->willReturn(
            new FormConfig('custom_form', 'frontend', true, '#custom', null, 'Custom Form')
        );
        $this->provider->method('verify')->willReturn(false);
        $this->provider->method('getErrorMessages')->willReturn(['bad token']);

        $this->responder->expects(self::once())->method('reject');

        $marker = $this->signer->sign('custom_form');
        $this->observer->execute($this->makeObserver(new UcStubController(), [
            ValidateCaptcha::MARKER_FIELD => $marker,
        ]));
    }

    public function testItBlocksAFormDeclaredByItsRoute(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->formRegistry->method('getControllerMap')->willReturn([]);
        $this->formRegistry->method('getFormForRoute')->with('frontend', 'acme/quote/post')->willReturn(
            new FormConfig('acme_quote', 'frontend', true, '#acme-quote')
        );
        $this->provider->method('verify')->willReturn(false);
        $this->provider->method('getErrorMessages')->willReturn(['bad token']);

        $this->responder->expects(self::once())->method('reject');

        $observer = $this->makeObserver(new UcStubController(), []);
        $request = $observer->getEvent()->getData('request');
        $request->method('getModuleName')->willReturn('Acme');
        $request->method('getControllerName')->willReturn('Quote');
        $request->method('getActionName')->willReturn('post');
        $this->observer->execute($observer);
    }

    public function testAFormCheckedOnAnEventIsNotCheckedAgainOnItsMarker(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->formRegistry->method('getControllerMap')->willReturn([]);
        $this->formRegistry->method('getById')->with('admin_login')->willReturn(
            new FormConfig('admin_login', 'frontend', true, '#login-form', null, 'Admin Login', 'admin_user_authenticate_before')
        );

        $this->provider->expects(self::never())->method('verify');
        $this->responder->expects(self::never())->method('reject');

        $this->observer->execute($this->makeObserver(new UcStubController(), [
            ValidateCaptcha::MARKER_FIELD => $this->signer->sign('admin_login'),
        ]));
    }

    public function testItLogsAVisitorRejectionWithFormProviderErrorsAndIp(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->formRegistry->method('getControllerMap')
            ->willReturn([UcStubController::class => 'customer_login']);
        $this->provider->method('verify')->willReturn(false);
        $this->provider->method('getErrorCodes')->willReturn(['invalid-input-response']);
        $this->provider->method('hasServiceError')->willReturn(false);

        $this->logger->expects(self::never())->method('error');
        $this->logger->expects(self::once())->method('warning')->with('Captcha rejected', self::callback(
            static fn (array $context): bool => $context['form'] === 'customer_login'
                && $context['provider'] === 'turnstile'
                && $context['errors'] === ['invalid-input-response']
                && $context['ip'] === '203.0.113.7'
        ));

        $this->observer->execute($this->makeObserver(new UcStubController(), [ValidateCaptcha::TOKEN_FIELD => 'x']));
    }

    public function testItLogsAServiceErrorRejectionAsAnError(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->formRegistry->method('getControllerMap')
            ->willReturn([UcStubController::class => 'customer_login']);
        $this->provider->method('verify')->willReturn(false);
        $this->provider->method('getErrorCodes')->willReturn(['invalid-input-secret']);
        $this->provider->method('hasServiceError')->willReturn(true);

        $this->logger->expects(self::never())->method('warning');
        $this->logger->expects(self::once())->method('error')->with(
            'Captcha rejected: provider service or configuration error',
            self::callback(static fn (array $context): bool => $context['errors'] === ['invalid-input-secret']
                && $context['ip'] === '203.0.113.7')
        );

        $this->observer->execute($this->makeObserver(new UcStubController(), [ValidateCaptcha::TOKEN_FIELD => 'x']));
    }

    public function testItHandsTheRemoteIpAndRequestHostToTheProvider(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->formRegistry->method('getControllerMap')
            ->willReturn([UcStubController::class => 'customer_login']);

        $this->provider->expects(self::once())
            ->method('verify')
            ->with('tok', '203.0.113.7', 'shop.test')
            ->willReturn(true);

        $this->observer->execute($this->makeObserver(new UcStubController(), [ValidateCaptcha::TOKEN_FIELD => 'tok']));
    }

    public function testAPassIsOnlyTracedAtDebugLevel(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->formRegistry->method('getControllerMap')
            ->willReturn([UcStubController::class => 'customer_login']);
        $this->provider->method('verify')->willReturn(true);

        $this->logger->expects(self::once())->method('debug')->with('Captcha passed', self::callback(
            static fn (array $context): bool => $context['form'] === 'customer_login'
        ));
        $this->logger->expects(self::never())->method('warning');
        $this->logger->expects(self::never())->method('error');

        $this->observer->execute($this->makeObserver(new UcStubController(), [ValidateCaptcha::TOKEN_FIELD => 'ok']));
    }

    public function testItFailsClosedAndLogsWhenVerificationThrows(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->formRegistry->method('getControllerMap')
            ->willReturn([UcStubController::class => 'customer_login']);
        $this->provider->method('verify')->willThrowException(new \RuntimeException('decrypt failed'));

        $this->logger->expects(self::once())->method('error');
        $this->responder->expects(self::once())->method('reject');

        $this->observer->execute($this->makeObserver(new UcStubController(), [ValidateCaptcha::TOKEN_FIELD => 'x']));
    }

    public function testItEnforcesValidationWhenAMarkerCannotBeVerified(): void
    {
        $deploymentConfig = $this->createMock(DeploymentConfig::class);
        $deploymentConfig->method('get')->willReturn(null);
        $observer = $this->makeValidator(new MarkerSigner($deploymentConfig));

        $this->config->method('isEnabled')->willReturn(true);
        $this->formRegistry->method('getControllerMap')->willReturn([]);
        $this->provider->method('verify')->willReturn(false);
        $this->provider->method('getErrorMessages')->willReturn(['bad token']);

        $this->logger->expects(self::once())->method('error');
        $this->responder->expects(self::once())->method('reject');

        $observer->execute($this->makeObserver(new UcStubController(), [
            ValidateCaptcha::MARKER_FIELD => 'custom_form.forged',
        ]));
    }

    public function testAnArrayMarkerIsIgnoredWithoutAWarning(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->formRegistry->method('getControllerMap')->willReturn([]);

        $this->formRegistry->expects(self::never())->method('getById');
        $this->providerPool->expects(self::never())->method('getForArea');

        $this->observer->execute($this->makeObserver(new UcStubController(), [
            ValidateCaptcha::MARKER_FIELD => ['x'],
        ]));
    }

    public function testAnOversizedMarkerIsIgnoredEvenWhenItsSignatureIsValid(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->formRegistry->method('getControllerMap')->willReturn([]);

        $this->formRegistry->expects(self::never())->method('getById');

        $this->observer->execute($this->makeObserver(new UcStubController(), [
            ValidateCaptcha::MARKER_FIELD => $this->signer->sign(str_repeat('f', 300)),
        ]));
    }

    /**
     * @dataProvider unusableTokenProvider
     */
    public function testAnUnusableTokenReachesTheProviderAsMissing(mixed $token): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->formRegistry->method('getControllerMap')
            ->willReturn([UcStubController::class => 'customer_login']);

        $this->provider->expects(self::once())
            ->method('verify')
            ->with(null, self::anything(), self::anything())
            ->willReturn(false);

        $this->observer->execute($this->makeObserver(new UcStubController(), [
            ValidateCaptcha::TOKEN_FIELD => $token,
        ]));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function unusableTokenProvider(): array
    {
        return [
            'array' => [['x']],
            'oversized' => [str_repeat('t', 8193)],
            'empty' => [''],
        ];
    }

    public function testATokenAtTheLengthCapIsAccepted(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->formRegistry->method('getControllerMap')
            ->willReturn([UcStubController::class => 'customer_login']);
        $token = str_repeat('t', 8192);

        $this->provider->expects(self::once())
            ->method('verify')
            ->with($token, self::anything(), self::anything())
            ->willReturn(true);

        $this->observer->execute($this->makeObserver(new UcStubController(), [
            ValidateCaptcha::TOKEN_FIELD => $token,
        ]));
    }

    public function testItIgnoresUnprotectedRequests(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->formRegistry->method('getControllerMap')->willReturn([]);
        $this->formRegistry->method('getById')->willReturn(null);

        $this->providerPool->expects(self::never())->method('getForArea');
        $this->responder->expects(self::never())->method('reject');

        $this->observer->execute($this->makeObserver(new UcStubController(), []));
    }

    public function testItSkipsWhenDisabled(): void
    {
        $this->config->method('isEnabled')->willReturn(false);
        $this->formRegistry->expects(self::never())->method('getControllerMap');

        $this->observer->execute($this->makeObserver(new UcStubController(), []));
    }

    private function makeValidator(MarkerSigner $signer): ValidateCaptcha
    {
        return new ValidateCaptcha(
            $this->config,
            $this->formRegistry,
            $signer,
            $this->responder,
            new TokenVerifier($this->config, $this->providerPool, $this->logger, $this->remoteAddress),
            $this->logger,
            'frontend'
        );
    }

    /**
     * @param array<string, mixed> $params
     */
    private function makeObserver(object $action, array $params): Observer
    {
        $request = $this->createMock(HttpRequest::class);
        $request->method('isPost')->willReturn(true);
        $request->method('getHttpHost')->willReturn('shop.test');
        $request->method('getParam')->willReturnCallback(
            static fn (string $key) => $params[$key] ?? null
        );

        $event = $this->createMock(Event::class);
        $event->method('getData')->willReturnCallback(
            static function (string $key = '') use ($request, $action) {
                return match ($key) {
                    'request' => $request,
                    'controller_action' => $action,
                    default => null,
                };
            }
        );

        $observer = $this->createMock(Observer::class);
        $observer->method('getEvent')->willReturn($event);

        return $observer;
    }
}
