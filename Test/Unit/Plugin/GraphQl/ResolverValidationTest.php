<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Plugin\GraphQl;

use GraphQL\Language\AST\OperationDefinitionNode;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Form\FormConfig;
use PixelLabs\UniversalCaptcha\Model\Webapi\EndpointGuard;
use PixelLabs\UniversalCaptcha\Plugin\GraphQl\ResolverValidation;

class ResolverValidationTest extends TestCase
{
    private EndpointGuard&MockObject $guard;
    private ResolverValidation $plugin;
    private Field&MockObject $field;

    protected function setUp(): void
    {
        $this->guard = $this->createMock(EndpointGuard::class);
        $this->plugin = new ResolverValidation($this->guard, $this->createMock(HttpRequest::class));
        $this->field = $this->createMock(Field::class);
        $this->field->method('getName')->willReturn('generateCustomerToken');
    }

    private function info(string $operation): ResolveInfo
    {
        $info = $this->createMock(ResolveInfo::class);
        $info->operation = new OperationDefinitionNode(['operation' => $operation]);

        return $info;
    }

    public function testQueriesAreNeverAsked(): void
    {
        $this->guard->expects(self::never())->method('getFormForMutation');

        $this->plugin->beforeResolve($this->createMock(ResolverInterface::class), $this->field, null, $this->info('query'));
    }

    public function testAMutationNoFormDeclaresIsLetThrough(): void
    {
        $this->guard->method('getFormForMutation')->with('generateCustomerToken')->willReturn(null);
        $this->guard->expects(self::never())->method('assertValid');

        $this->plugin->beforeResolve($this->createMock(ResolverInterface::class), $this->field, null, $this->info('mutation'));
    }

    public function testAProtectedMutationWithoutAValidTokenFails(): void
    {
        $this->guard->method('getFormForMutation')->willReturn(new FormConfig('customer_login', 'frontend', true));
        $this->guard->method('assertValid')->willThrowException(new LocalizedException(__('Validation failed.')));

        $this->expectException(GraphQlInputException::class);
        $this->expectExceptionMessage('Validation failed.');
        $this->plugin->beforeResolve($this->createMock(ResolverInterface::class), $this->field, null, $this->info('mutation'));
    }
}
