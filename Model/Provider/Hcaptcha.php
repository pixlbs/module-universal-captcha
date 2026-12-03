<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model\Provider;

use Magento\Framework\Phrase;

class Hcaptcha extends AbstractSiteVerifyProvider
{
    private const SCRIPT_URL = 'https://js.hcaptcha.com/1/api.js?render=explicit';
    private const SITEVERIFY_URL = 'https://api.hcaptcha.com/siteverify';

    public function getLabel(): Phrase
    {
        return __('hCaptcha');
    }

    protected function getCode(): string
    {
        return 'hcaptcha';
    }

    protected function getSiteVerifyUrl(): string
    {
        return self::SITEVERIFY_URL;
    }


    public function getClientDescriptor(): array
    {
        return [
            'style' => 'widget',
            'global' => 'hcaptcha',
            'script' => self::SCRIPT_URL . $this->languageParameter(),
            'render' => array_filter([
                'sitekey' => $this->config->getSiteKey($this->getCode()),
                'theme' => $this->getSetting('theme'),
                'size' => $this->getSetting('size'),
            ]),
        ];
    }

    public function getCspHosts(): array
    {
        return ['https://*.hcaptcha.com'];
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
                'invalid-or-already-seen-response' => 'the response has already been checked, or has another issue.',
                'sitekey-secret-mismatch' => 'the site key is not registered with the provided secret.',
            ]
        );
    }
}
