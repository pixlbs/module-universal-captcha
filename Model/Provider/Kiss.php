<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model\Provider;

use Magento\Framework\Phrase;
use PixelLabs\UniversalCaptcha\Model\Security\MarkerSigner;

/**
 * Lightweight, service-less provider: the runtime copies a server-signed value into the token
 * field, proving JavaScript executed. Not a strong CAPTCHA — a sensible zero-config fallback.
 */
class Kiss extends AbstractProvider
{
    private const PAYLOAD = 'kiss';

    public function __construct(
        private readonly MarkerSigner $signer
    ) {
    }

    public function getLabel(): Phrase
    {
        return __('KISS (lightweight JS check)');
    }

    protected function check(?string $token, string $remoteIp, string $hostname): array
    {
        if (!$token) {
            return ['x-missing-response'];
        }

        return $this->signer->verify($token) === self::PAYLOAD ? [] : ['invalid-response'];
    }

    public function getClientDescriptor(): array
    {
        return [
            'style' => 'field',
            'token' => $this->signer->sign(self::PAYLOAD),
        ];
    }

    protected function getAllErrorMessages(): array
    {
        return array_merge(
            parent::getAllErrorMessages(),
            [
                'invalid-response' => 'the security check could not be verified. Please enable JavaScript and try again.',
            ]
        );
    }
}
