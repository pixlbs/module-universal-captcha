<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Model\Form;

use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Form\Request;

class RequestTest extends TestCase
{
    /**
     * @return array<string, array{string, string, string}>
     */
    public static function lines(): array
    {
        return [
            'path' => ['contact/index/post', Request::TYPE_PATH, 'contact/index/post'],
            'path, slashes and case' => ['/Customer/Account/LoginPost/', Request::TYPE_PATH, 'customer/account/loginpost'],
            'rest' => ['POST /V1/customers', Request::TYPE_REST, 'POST /V1/customers'],
            'graphql' => ['graphql:generateCustomerToken', Request::TYPE_GRAPHQL, 'graphql:generateCustomerToken'],
            'event' => ['event:admin_user_authenticate_before', Request::TYPE_EVENT, 'event:admin_user_authenticate_before'],
            'controller' => ['controller:\\Acme\\Quote\\Controller\\Post', Request::TYPE_CONTROLLER, 'controller:Acme\\Quote\\Controller\\Post'],
        ];
    }

    /**
     * @dataProvider lines
     */
    public function testItParsesEachKind(string $line, string $type, string $canonical): void
    {
        $request = Request::parse($line);

        self::assertSame($type, $request->getType());
        self::assertSame($canonical, (string) $request);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalid(): array
    {
        return [
            'two segments' => ['contact/post'],
            'free text' => ['the contact form'],
            'rest without version' => ['POST /customers'],
            'lower case method' => ['post /V1/customers'],
            'graphql with spaces' => ['graphql:generate token'],
            'controller not a class' => ['controller:Post'],
        ];
    }

    /**
     * @dataProvider invalid
     */
    public function testItRejectsAnythingElse(string $line): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Request::parse($line);
    }

    public function testAPathMatchesTheDispatchedRouteWithWildcardsWithinAPart(): void
    {
        $request = Request::parse('customer/account/*post');

        self::assertTrue($request->matchesPath('customer/account/loginpost'));
        self::assertTrue($request->matchesPath('CUSTOMER/account/createpost'));
        self::assertFalse($request->matchesPath('customer/account/login'));
        self::assertFalse($request->matchesPath('customer/account/x/post'));
    }

    public function testARestRouteMatchesItsMethodAndWebapiPath(): void
    {
        $request = Request::parse('POST /V1/guest-carts/:cartId/payment-information');

        self::assertTrue($request->matchesRest('post', '/V1/guest-carts/:cartId/payment-information'));
        self::assertTrue($request->matchesRest('POST', 'V1/guest-carts/:cartId/payment-information'), 'as Route::getRoutePath() gives it');
        self::assertFalse($request->matchesRest('GET', '/V1/guest-carts/:cartId/payment-information'));
        self::assertFalse($request->matchesPath('v1/guest-carts/payment-information'));
    }

    public function testTheOtherKindsMatchByName(): void
    {
        self::assertTrue(Request::parse('graphql:placeOrder')->matchesMutation('placeOrder'));
        self::assertFalse(Request::parse('graphql:placeOrder')->matchesMutation('placeorder'));
        self::assertTrue(Request::parse('event:a_b')->matchesEvent('a_b'));
        self::assertTrue(Request::parse('controller:PHPUnit\\Framework\\TestCase')->matchesController($this));
    }

    public function testTheBrowserPatternsRecogniseTheRequestsUrls(): void
    {
        $rest = Request::parse('POST /V1/guest-carts/:cartId/payment-information')->toClientPattern();
        $path = Request::parse('contact/index/post')->toClientPattern();

        self::assertSame('POST', $rest['method'] ?? null);
        self::assertMatchesRegularExpression('#' . ($rest['pattern'] ?? '') . '#', '/rest/default/V1/guest-carts/abc/payment-information');
        self::assertMatchesRegularExpression('#' . ($rest['pattern'] ?? '') . '#', '/rest/V1/guest-carts/abc/payment-information');
        self::assertDoesNotMatchRegularExpression('#' . ($rest['pattern'] ?? '') . '#', '/rest/V1/guest-carts/abc/items');
        self::assertMatchesRegularExpression('#' . ($path['pattern'] ?? '') . '#', '/en/contact/index/post/');
        self::assertSame(['type' => 'graphql', 'mutation' => 'placeOrder'], Request::parse('graphql:placeOrder')->toClientPattern());
        self::assertNull(Request::parse('event:a_b')->toClientPattern());
    }
}
