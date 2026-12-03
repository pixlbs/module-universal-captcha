<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model\Provider;

use Magento\Framework\Phrase;

/**
 * Google reCAPTCHA v3 (invisible, score based). v2 is intentionally not supported.
 */
class Recaptcha extends AbstractSiteVerifyProvider
{
    private const SCRIPT_URL = 'https://www.google.com/recaptcha/api.js';
    private const SITEVERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';
    private const ACTION = 'submit';

    public function getLabel(): Phrase
    {
        return __('Google reCAPTCHA');
    }

    protected function getCode(): string
    {
        return 'recaptcha';
    }

    protected function getSiteVerifyUrl(): string
    {
        return self::SITEVERIFY_URL;
    }

    protected function checkResult(array $result, string $hostname): array
    {
        if (!$this->matchesHostname($result, $hostname)) {
            return ['hostname-mismatch'];
        }

        if (($result['action'] ?? null) !== self::ACTION) {
            return ['action-mismatch'];
        }

        if (isset($result['score']) && (float) $result['score'] < $this->config->getRecaptchaScoreThreshold()) {
            return ['low-score'];
        }

        return [];
    }


    public function getClientDescriptor(): array
    {
        $siteKey = $this->config->getSiteKey($this->getCode());

        return [
            'style' => 'invisible',
            'global' => 'grecaptcha',
            'script' => self::SCRIPT_URL . '?render=' . urlencode($siteKey) . $this->languageParameter(),
            'execute' => [
                'sitekey' => $siteKey,
                'action' => self::ACTION,
            ],
        ];
    }

    public function getCspHosts(): array
    {
        return ['https://www.google.com', 'https://www.gstatic.com'];
    }


    protected function getAllErrorMessages(): array
    {
        return array_merge(
            parent::getAllErrorMessages(),
            [
                'missing-input-secret' => 'the secret parameter is missing.',
                'invalid-input-secret' => 'the secret parameter is invalid or malformed.',
                'missing-input-response' => 'the response parameter is missing.',
                'invalid-input-response' => 'the response parameter is invalid or has expired.',
                'bad-request' => 'the request is invalid or malformed.',
                'timeout-or-duplicate' => 'the response is no longer valid: too old or used previously.',
                'low-score' => 'the request was flagged as likely automated. Please try again.',
                'action-mismatch' => 'the security check was issued for a different action.',
            ]
        );
    }
}
