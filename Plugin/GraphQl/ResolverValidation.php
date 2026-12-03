<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Plugin\GraphQl;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use PixelLabs\UniversalCaptcha\Model\Webapi\EndpointGuard;

/**
 * Requires a token, in the X-Captcha-Token header, on the GraphQL mutations of enabled forms, by field name.
 * Queries are never asked.
 */
class ResolverValidation
{
    public function __construct(
        private readonly EndpointGuard $guard,
        private readonly HttpRequest $request
    ) {
    }

    /**
     * @param ResolverInterface $subject
     * @param Field $field
     * @param mixed $context
     * @param ResolveInfo $info
     * @throws GraphQlInputException
     */
    public function beforeResolve(ResolverInterface $subject, Field $field, $context, ResolveInfo $info): void
    {
        if ($info->operation->operation !== 'mutation') {
            return;
        }

        $form = $this->guard->getFormForMutation($field->getName());
        if ($form === null) {
            return;
        }

        try {
            $this->guard->assertValid($this->request, $form);
        } catch (LocalizedException $exception) {
            throw new GraphQlInputException(__($exception->getMessage()));
        }
    }
}
