<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model\Provider;

use Magento\Framework\Phrase;

class Turnstile extends AbstractSiteVerifyProvider
{
    private const SCRIPT_URL = 'https://challenges.cloudflare.com/turnstile/v0/api.js';
    private const SITEVERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function getLabel(): Phrase
    {
        return __('Cloudflare Turnstile');
    }

    protected function getCode(): string
    {
        return 'turnstile';
    }

    protected function getSiteVerifyUrl(): string
    {
        return self::SITEVERIFY_URL;
    }

    protected function checkResult(array $result, string $hostname): array
    {
        // Cloudflare's testing secret always reports example.com; only the server's secret yields this flag.
        $isTestingKey = ($result['metadata']['result_with_testing_key'] ?? false) === true;

        return $isTestingKey || $this->matchesHostname($result, $hostname) ? [] : ['hostname-mismatch'];
    }


    public function getClientDescriptor(): array
    {
        return [
            'style' => 'widget',
            'global' => 'turnstile',
            'script' => self::SCRIPT_URL,
            'render' => array_filter([
                'sitekey' => $this->config->getSiteKey($this->getCode()),
                'size' => $this->getSetting('size') ?: 'normal',
                'theme' => $this->getSetting('theme') ?: 'light',
                'language' => $this->getSetting('lang'),
            ]),
        ];
    }

    public function getCspHosts(): array
    {
        return ['https://challenges.cloudflare.com'];
    }


    protected function getAllErrorMessages(): array
    {
        return array_merge(
            parent::getAllErrorMessages(),
            [
                'missing-input-secret' => 'the secret parameter was not passed.',
                'invalid-input-secret' => 'the secret parameter was invalid or did not exist.',
                'missing-input-response' => 'the response parameter was not passed.',
                'invalid-input-response' => 'the response parameter is invalid or has expired.',
                'bad-request' => 'the request was rejected because it was malformed.',
                'timeout-or-duplicate' => 'the response parameter has already been validated before.',
                'internal-error' => 'an internal error happened while validating the response.',
            ]
        );
    }
}
