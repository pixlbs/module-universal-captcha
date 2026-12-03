<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model\Resolver;

use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use PixelLabs\UniversalCaptcha\Model\GraphQl\ConfigBuilder;

/**
 * Query.universalCaptchaFormConfig(formId): whether one form needs a token, and the provider's configuration if so.
 */
class FormConfig implements ResolverInterface
{
    public function __construct(
        private readonly ConfigBuilder $configBuilder
    ) {
    }

    /**
     * @param Field $field
     * @param mixed $context
     * @param ResolveInfo $info
     * @param array<string, mixed>|null $value
     * @param array<string, mixed>|null $args
     * @return array{is_enabled: bool, configurations: array<string, mixed>|null}
     */
    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        $config = $this->configBuilder->getProviderConfig();
        $form = $this->configBuilder->getEnabledForm((string) ($args['formId'] ?? ''));

        return $form !== null && $config['is_enabled']
            ? ['is_enabled' => true, 'configurations' => $config]
            : ['is_enabled' => false, 'configurations' => null];
    }
}
