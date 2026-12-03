<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model\Config;

use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Store\Model\ScopeInterface;

/**
 * Typed reader for every `universal_captcha/*` configuration value.
 */
class ConfigReader
{
    private const XML_PATH_ENABLED = 'universal_captcha/general/enabled';
    private const XML_PATH_FRONTEND_PROVIDER = 'universal_captcha/general/frontend_provider';
    private const XML_PATH_BACKEND_PROVIDER = 'universal_captcha/general/backend_provider';
    private const XML_PATH_FORMS = 'universal_captcha/general/forms';
    private const XML_PATH_DEBUG = 'universal_captcha/general/debug';
    private const XML_PATH_VALIDATION_FAILURE_MESSAGE = 'universal_captcha/general/validation_failure_message';
    private const XML_PATH_TECHNICAL_FAILURE_MESSAGE = 'universal_captcha/general/technical_failure_message';

    private const XML_PATH_RECAPTCHA_SCORE = 'universal_captcha/recaptcha/score_threshold';
    private const DEFAULT_RECAPTCHA_SCORE = 0.5;

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly EncryptorInterface $encryptor,
        private readonly Json $json
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ENABLED, ScopeInterface::SCOPE_STORE);
    }

    public function isDebugEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_DEBUG);
    }

    /**
     * Active provider code for the given area (frontend/adminhtml).
     */
    public function getProvider(string $area): string
    {
        $path = $area === Area::AREA_ADMINHTML
            ? self::XML_PATH_BACKEND_PROVIDER
            : self::XML_PATH_FRONTEND_PROVIDER;

        return (string) $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE);
    }

    public function getSiteKey(string $provider): string
    {
        return (string) $this->scopeConfig->getValue(
            "universal_captcha/{$provider}/site_key",
            ScopeInterface::SCOPE_STORE
        );
    }

    public function getSecretKey(string $provider): string
    {
        $encrypted = (string) $this->scopeConfig->getValue(
            "universal_captcha/{$provider}/secret_key",
            ScopeInterface::SCOPE_STORE
        );

        return $encrypted ? $this->encryptor->decrypt($encrypted) : '';
    }

    /**
     * Answered to web API clients whose token is missing or rejected.
     */
    public function getValidationFailureMessage(): string
    {
        return (string) $this->scopeConfig->getValue(self::XML_PATH_VALIDATION_FAILURE_MESSAGE, ScopeInterface::SCOPE_STORE)
            ?: (string) __('Captcha validation failed, please try again.');
    }

    /**
     * Answered to web API clients when the provider can't be asked (outage, wrong secret).
     */
    public function getTechnicalFailureMessage(): string
    {
        return (string) $this->scopeConfig->getValue(self::XML_PATH_TECHNICAL_FAILURE_MESSAGE, ScopeInterface::SCOPE_STORE)
            ?: (string) __('Something went wrong with the captcha. Please contact the store owner.');
    }

    /**
     * A provider's display setting (theme, lang, size, position); '' when not set.
     */
    public function getProviderSetting(string $provider, string $setting): string
    {
        return (string) $this->scopeConfig->getValue("universal_captcha/{$provider}/{$setting}", ScopeInterface::SCOPE_STORE);
    }

    public function getRecaptchaScoreThreshold(): float
    {
        $value = $this->scopeConfig->getValue(self::XML_PATH_RECAPTCHA_SCORE, ScopeInterface::SCOPE_STORE);
        if (!is_numeric($value) || (float) $value < 0 || (float) $value > 1) {
            return self::DEFAULT_RECAPTCHA_SCORE;
        }

        return (float) $value;
    }

    /**
     * Enabled state per form id as set in the admin; forms without an entry are enabled.
     *
     * @return array<string, bool>
     */
    public function getFormStates(): array
    {
        return $this->parseFormStates(
            $this->scopeConfig->getValue(self::XML_PATH_FORMS, ScopeInterface::SCOPE_STORE)
        );
    }

    /**
     * Accepts the stored `{form_id: "0"|"1"}` map (raw JSON or unserialized) as well as the rows of
     * the former dynamic-rows grid (`[{form_id, enabled, ...}]`), so earlier settings carry over.
     *
     * @param mixed $raw
     * @return array<string, bool>
     */
    public function parseFormStates(mixed $raw): array
    {
        if (\is_string($raw) && $raw !== '') {
            try {
                $raw = $this->json->unserialize($raw);
            } catch (\InvalidArgumentException) {
                return [];
            }
        }
        if (!\is_array($raw)) {
            return [];
        }

        $states = [];
        foreach ($raw as $key => $value) {
            if (\is_array($value) && isset($value['form_id'])) {
                $states[(string) $value['form_id']] = (bool) (int) ($value['enabled'] ?? 1);
            } elseif (\is_scalar($value)) {
                $states[(string) $key] = (bool) (int) $value;
            }
        }

        return $states;
    }
}
