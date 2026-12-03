<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Model\Form;

use Magento\Framework\Config\Data;
use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;
use PixelLabs\UniversalCaptcha\Model\Form\FormConfig;
use PixelLabs\UniversalCaptcha\Model\Form\FormConfigFactory;
use PixelLabs\UniversalCaptcha\Model\Form\FormRegistry;
use PixelLabs\UniversalCaptcha\Model\Logger;

/**
 * Forms from etc/universal_captcha.xml, with di.xml definitions over them and the admin's states over both.
 */
class FormRegistryDefinitionsTest extends TestCase
{
    /**
     * @param array<string, bool> $states
     * @param array<string, array<string, mixed>> $diForms
     */
    private function registry(array $states = [], array $diForms = [], ?Logger $logger = null): FormRegistry
    {
        $config = $this->createMock(ConfigReader::class);
        $config->method('getFormStates')->willReturn($states);
        $factory = $this->createMock(FormConfigFactory::class);
        $factory->method('create')->willReturnCallback(static fn (array $d): FormConfig => new FormConfig(...$d));
        $definitions = $this->createMock(Data::class);
        $definitions->method('get')->willReturn([
            'contact' => [
                'label' => 'Contact Us',
                'area' => null,
                'enabled' => null,
                'selector' => '#contact',
                'requests' => ['contact/index/post', 'graphql:contactUs'],
            ],
            'place_order' => [
                'label' => 'Place Order',
                'area' => 'frontend',
                'enabled' => false,
                'selector' => '',
                'requests' => ['POST /V1/carts/mine/payment-information'],
            ],
            'admin_login' => [
                'label' => 'Admin Login',
                'area' => 'adminhtml',
                'enabled' => null,
                'selector' => '#login-form',
                'requests' => ['event:admin_user_authenticate_before', 'not a request'],
            ],
        ]);

        return new FormRegistry($config, $factory, $diForms, $definitions, $logger);
    }

    public function testFormsComeFromTheXmlWithTheirDefaults(): void
    {
        $registry = $this->registry();

        $contact = $registry->getById('contact');
        $placeOrder = $registry->getById('place_order');
        $adminLogin = $registry->getById('admin_login');
        self::assertNotNull($contact);
        self::assertNotNull($placeOrder);
        self::assertNotNull($adminLogin);
        self::assertTrue($contact->isEnabled());
        self::assertSame('frontend', $contact->getArea());
        self::assertFalse($placeOrder->isEnabled());
        self::assertSame('admin_user_authenticate_before', $adminLogin->getEvent());
    }

    public function testTheAdminsStateWinsOverTheDefault(): void
    {
        $registry = $this->registry(['place_order' => true, 'contact' => false]);

        self::assertSame('place_order', $registry->getFormForRest('POST', '/V1/carts/mine/payment-information')?->getId());
        self::assertNull($registry->getFormForRoute('frontend', 'contact/index/post'));
    }

    public function testItFindsTheFormOfEachKindOfRequest(): void
    {
        $registry = $this->registry();

        self::assertSame('contact', $registry->getFormForRoute('frontend', 'contact/index/post')?->getId());
        self::assertNull($registry->getFormForRoute('adminhtml', 'contact/index/post'));
        self::assertSame('contact', $registry->getFormForMutation('contactUs')?->getId());
        self::assertNull($registry->getFormForRest('POST', '/V1/carts/mine/payment-information'), 'disabled by default');
        self::assertSame('admin_login', $registry->getFormForEvent('adminhtml', 'admin_user_authenticate_before')?->getId());
    }

    public function testDiXmlFormsAddToAndOverrideTheXmlOnes(): void
    {
        $registry = $this->registry([], [
            'contact' => ['selector' => '#my-contact', 'controller' => 'Acme\\Contact\\Controller\\Post'],
            'acme_quote' => ['label' => 'Quote', 'controller' => 'Acme\\Quote\\Controller\\Post'],
        ]);

        $contact = $registry->getById('contact');
        self::assertNotNull($contact);
        self::assertSame('#my-contact', $contact->getSelector());
        self::assertSame(
            ['contact/index/post', 'graphql:contactUs', 'controller:Acme\\Contact\\Controller\\Post'],
            array_map('strval', $contact->getRequests())
        );
        self::assertSame(
            ['Acme\\Contact\\Controller\\Post' => 'contact', 'Acme\\Quote\\Controller\\Post' => 'acme_quote'],
            $registry->getControllerMap('frontend')
        );
    }

    public function testAnInvalidRequestIsLoggedAndLeftOut(): void
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects(self::once())->method('warning')->with(
            'Captcha form request ignored',
            self::callback(static fn (array $context): bool => $context['form'] === 'admin_login')
        );

        self::assertCount(1, $this->registry([], [], $logger)->getById('admin_login')?->getRequests() ?? []);
    }
}
