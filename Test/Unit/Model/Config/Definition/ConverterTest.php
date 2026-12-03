<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Model\Config\Definition;

use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Config\Definition\Converter;

class ConverterTest extends TestCase
{
    public function testItTurnsTheXmlIntoFormDefinitions(): void
    {
        $document = new \DOMDocument();
        $document->loadXML(<<<'XML'
            <config>
                <form id="acme_quote" area="frontend" enabled="false">
                    <label> Request a Quote </label>
                    <selector>#acme-quote</selector>
                    <request match="acme/quote/post"/>
                    <request match="graphql:submitAcmeQuote"/>
                    <request match="acme/quote/legacy" disabled="true"/>
                </form>
                <form id="contact" enabled="true"/>
            </config>
            XML);

        self::assertSame([
            'acme_quote' => [
                'label' => 'Request a Quote',
                'area' => 'frontend',
                'enabled' => false,
                'selector' => '#acme-quote',
                'requests' => ['acme/quote/post', 'graphql:submitAcmeQuote'],
            ],
            'contact' => ['label' => '', 'area' => null, 'enabled' => true, 'selector' => '', 'requests' => []],
        ], (new Converter())->convert($document));
    }

    public function testTheModulesOwnDefinitionsAreValid(): void
    {
        $document = new \DOMDocument();
        $document->load(__DIR__ . '/../../../../../etc/universal_captcha.xml');

        self::assertTrue($document->schemaValidate(__DIR__ . '/../../../../../etc/universal_captcha.xsd'));
        $forms = (new Converter())->convert($document);
        self::assertSame(false, $forms['place_order']['enabled']);
        self::assertSame('adminhtml', $forms['admin_login']['area']);
    }
}
