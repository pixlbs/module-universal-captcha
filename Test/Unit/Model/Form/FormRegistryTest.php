<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Model\Form;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;
use PixelLabs\UniversalCaptcha\Model\Form\FormConfig;
use PixelLabs\UniversalCaptcha\Model\Form\FormConfigFactory;
use PixelLabs\UniversalCaptcha\Model\Form\FormRegistry;

class FormRegistryTest extends TestCase
{
    private const FORMS = [
        'customer_login' => [
            'label' => 'Customer Login',
            'area' => 'frontend',
            'selector' => '#customer-login-form',
            'controller' => 'Acme\\Login\\Controller',
        ],
        'quote_request' => [
            'label' => 'Quote Request',
            'area' => 'frontend',
        ],
        'admin_login' => [
            'label' => 'Admin Login',
            'area' => 'adminhtml',
            'selector' => '#login-form',
            'controller' => 'Acme\\Admin\\Controller',
        ],
        'evil"]' => [
            'area' => 'frontend',
            'selector' => '#evil',
        ],
    ];

    private ConfigReader&MockObject $config;

    protected function setUp(): void
    {
        $this->config = $this->createMock(ConfigReader::class);
    }

    public function testFormsComeFromTheDiDefinitionsGroupedByArea(): void
    {
        $this->config->method('getFormStates')->willReturn([]);
        $registry = $this->registry();

        self::assertSame(['customer_login', 'quote_request'], $this->ids($registry->getForms('frontend')));
        self::assertSame(['admin_login'], $this->ids($registry->getForms('adminhtml')));

        $login = $registry->getById('customer_login');
        self::assertNotNull($login);
        self::assertSame('Customer Login', $login->getLabel());
        self::assertSame('#customer-login-form', $login->getSelector());
        self::assertSame('Acme\\Login\\Controller', $login->getController());
    }

    public function testAFormWithoutASelectorFallsBackToTheDataAttribute(): void
    {
        $this->config->method('getFormStates')->willReturn([]);

        $form = $this->registry()->getById('quote_request');
        self::assertNotNull($form);
        self::assertSame('[data-uc-form="quote_request"]', $form->getSelector());
    }

    public function testFormsAreEnabledUnlessTheAdminDisabledThem(): void
    {
        $this->config->method('getFormStates')->willReturn(['customer_login' => false]);
        $registry = $this->registry();

        self::assertSame(['quote_request'], $this->ids($registry->getEnabledForms('frontend')));
        self::assertSame([], $registry->getControllerMap('frontend'));
        self::assertSame(['Acme\\Admin\\Controller' => 'admin_login'], $registry->getControllerMap('adminhtml'));
    }

    public function testAnInvalidFormIdInDiIsSkipped(): void
    {
        $this->config->method('getFormStates')->willReturn([]);

        self::assertNull($this->registry()->getById('evil"]'));
    }

    public function testGetAllFormsListsEveryAreaInDefinitionOrder(): void
    {
        $this->config->method('getFormStates')->willReturn([]);

        self::assertSame(['customer_login', 'quote_request', 'admin_login'], $this->ids($this->registry()->getAllForms()));
    }

    private function registry(): FormRegistry
    {
        $factory = $this->createMock(FormConfigFactory::class);
        $factory->method('create')->willReturnCallback(static fn (array $d): FormConfig => new FormConfig(...$d));

        return new FormRegistry($this->config, $factory, self::FORMS);
    }

    /**
     * @param FormConfig[] $forms
     * @return string[]
     */
    private function ids(array $forms): array
    {
        return array_map(static fn (FormConfig $form): string => $form->getId(), $forms);
    }
}
