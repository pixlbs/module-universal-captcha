<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Model\Form;

use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Form\FormConfig;
use PixelLabs\UniversalCaptcha\Model\Form\FormRegistry;
use PixelLabs\UniversalCaptcha\Model\Form\FormScanner;
use PixelLabs\UniversalCaptcha\Model\Form\Request;

class FormScannerTest extends TestCase
{
    public function testItListsAPagesPostFormsWithTheirRouteAndCoverage(): void
    {
        $registry = $this->createMock(FormRegistry::class);
        $registry->method('getAllForms')->willReturn([
            new FormConfig('contact', 'frontend', true, '#contact-form', null, '', null, [Request::parse('contact/index/post')]),
        ]);
        $html = <<<'HTML'
            <html><body>
                <form id="contact-form" method="post" action="https://shop.test/contact/index/post/"></form>
                <form class="acme quote" method="POST" action="/default/acme/quote/send"></form>
                <form id="search" method="get" action="/catalogsearch/result/"></form>
                <form method="post" action="https://elsewhere.test/subscribe"></form>
            </body></html>
            HTML;

        $found = (new FormScanner($registry))->scan($html, 'https://shop.test/contact/');

        self::assertCount(3, $found, 'GET forms are left out');
        self::assertSame(['#contact-form', 'contact/index/post', 'contact'], [$found[0]['selector'], $found[0]['route'], $found[0]['covered_by']]);
        self::assertSame(['form.acme.quote', 'acme/quote/send', null], [$found[1]['selector'], $found[1]['route'], $found[1]['covered_by']]);
        self::assertStringContainsString('<request match="acme/quote/send"/>', $found[1]['suggestion']);
        self::assertStringContainsString('<selector>form.acme.quote</selector>', $found[1]['suggestion']);
        self::assertNull($found[2]['route'], 'another host');
    }
}
