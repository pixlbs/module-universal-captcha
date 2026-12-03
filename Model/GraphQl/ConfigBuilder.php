<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model\GraphQl;

use Magento\Framework\App\Area;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;
use PixelLabs\UniversalCaptcha\Model\Form\FormConfig;
use PixelLabs\UniversalCaptcha\Model\Form\FormRegistry;
use PixelLabs\UniversalCaptcha\Model\Form\Request;
use PixelLabs\UniversalCaptcha\Model\ProviderPool;
use PixelLabs\UniversalCaptcha\Model\TokenVerifier;

/**
 * What a headless storefront needs to render the storefront provider and send its token: the source of the
 * universalCaptchaConfig and universalCaptchaFormConfig queries.
 *
 * @phpstan-type ProviderConfig array{
 *     is_enabled: bool,
 *     provider: string,
 *     style: string|null,
 *     script_url: string|null,
 *     site_key: string|null,
 *     token: string|null,
 *     header_name: string,
 *     theme: string|null,
 *     language_code: string|null,
 *     size: string|null,
 *     badge_position: string|null,
 *     minimum_score: float|null,
 *     validation_failure_message: string,
 *     technical_failure_message: string,
 *     forms: list<array{id: string, mutations: list<string>}>
 * }
 */
class ConfigBuilder
{
    public function __construct(
        private readonly ConfigReader $config,
        private readonly ProviderPool $providerPool,
        private readonly FormRegistry $formRegistry
    ) {
    }

    /**
     * The storefront provider's configuration. is_enabled is false when the module is off, the provider can't be
     * resolved or lacks its keys, or no storefront form is enabled.
     *
     * @return ProviderConfig
     */
    public function getProviderConfig(): array
    {
        $code = $this->config->getProvider(Area::AREA_FRONTEND);
        $descriptor = [];
        $usable = false;
        try {
            $provider = $this->providerPool->getForArea(Area::AREA_FRONTEND);
            $descriptor = $provider->getClientDescriptor();
            $usable = !$provider->isMisconfigured();
        } catch (\Throwable) {
            $code = '';
        }
        $forms = $this->getEnabledForms();
        $setting = fn (string $name): ?string => $code !== '' ? ($this->config->getProviderSetting($code, $name) ?: null) : null;

        return [
            'is_enabled' => $this->config->isEnabled() && $usable && $forms !== [],
            'provider' => $code,
            'style' => isset($descriptor['style']) ? (string) $descriptor['style'] : null,
            'script_url' => isset($descriptor['script']) ? (string) $descriptor['script'] : null,
            'site_key' => $code !== '' && $code !== 'kiss' ? $this->config->getSiteKey($code) : null,
            'token' => isset($descriptor['token']) ? (string) $descriptor['token'] : null,
            'header_name' => TokenVerifier::TOKEN_HEADER,
            'theme' => $setting('theme'),
            'language_code' => $setting('lang'),
            'size' => $setting('size'),
            'badge_position' => $code === 'recaptcha' ? $setting('position') : null,
            'minimum_score' => $code === 'recaptcha' ? $this->config->getRecaptchaScoreThreshold() : null,
            'validation_failure_message' => $this->config->getValidationFailureMessage(),
            'technical_failure_message' => $this->config->getTechnicalFailureMessage(),
            'forms' => array_map(
                static fn (FormConfig $form): array => [
                    'id' => $form->getId(),
                    'mutations' => array_values(array_map(
                        static fn (Request $request): string => $request->getValue(),
                        array_filter(
                            $form->getRequests(),
                            static fn (Request $request): bool => $request->getType() === Request::TYPE_GRAPHQL
                        )
                    )),
                ],
                $forms
            ),
        ];
    }

    public function getEnabledForm(string $id): ?FormConfig
    {
        foreach ($this->getEnabledForms() as $form) {
            if ($form->getId() === $id) {
                return $form;
            }
        }

        return null;
    }

    /**
     * @return list<FormConfig>
     */
    private function getEnabledForms(): array
    {
        return $this->config->isEnabled() ? $this->formRegistry->getEnabledForms(Area::AREA_FRONTEND) : [];
    }
}
