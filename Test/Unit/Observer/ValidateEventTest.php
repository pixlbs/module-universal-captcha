<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Observer;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\State;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;
use PixelLabs\UniversalCaptcha\Model\Form\FormConfig;
use PixelLabs\UniversalCaptcha\Model\Form\FormRegistry;
use PixelLabs\UniversalCaptcha\Model\TokenVerifier;
use PixelLabs\UniversalCaptcha\Observer\ValidateEvent;

class ValidateEventTest extends TestCase
{
    private FormRegistry&MockObject $registry;
    private TokenVerifier&MockObject $verifier;
    private HttpRequest&MockObject $request;
    private ValidateEvent $observer;

    protected function setUp(): void
    {
        $config = $this->createMock(ConfigReader::class);
        $config->method('isEnabled')->willReturn(true);
        $this->registry = $this->createMock(FormRegistry::class);
        $this->verifier = $this->createMock(TokenVerifier::class);
        $this->request = $this->createMock(HttpRequest::class);
        $state = $this->createMock(State::class);
        $state->method('getAreaCode')->willReturn('frontend');

        $this->observer = new ValidateEvent($config, $this->registry, $this->verifier, $this->request, $state);
    }

    private function event(string $name): Observer
    {
        $event = new Event();
        $event->setName($name);

        return new Observer(['event' => $event]);
    }

    public function testAnEventNoFormDeclaresIsIgnored(): void
    {
        $this->registry->method('getFormForEvent')->with('frontend', 'acme_other')->willReturn(null);
        $this->verifier->expects(self::never())->method('verify');

        $this->observer->execute($this->event('acme_other'));
    }

    public function testADeclaredEventPassesWithAValidToken(): void
    {
        $this->registry->method('getFormForEvent')->with('frontend', 'acme_quote_submit_before')
            ->willReturn(new FormConfig('acme_quote', 'frontend', true));
        $this->verifier->expects(self::once())->method('verify')->with($this->request, 'acme_quote', 'frontend')->willReturn(null);

        $this->observer->execute($this->event('acme_quote_submit_before'));
    }

    public function testADeclaredEventThrowsWithoutAValidToken(): void
    {
        $this->registry->method('getFormForEvent')->willReturn(new FormConfig('acme_quote', 'frontend', true));
        $this->verifier->method('verify')->willReturn([__('missing token')]);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Security validation error: missing token');
        $this->observer->execute($this->event('acme_quote_submit_before'));
    }
}
