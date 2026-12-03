<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model\Security;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Exception\RuntimeException;

/**
 * Stateless HMAC signer used to bind a captcha widget to a form identifier.
 *
 * The signature lets the server trust the `form id` claimed by a submitted form without
 * server-side session state, and detect a stripped/forged marker. It is keyed on the
 * Magento crypt key, so it is unique per install and cannot be forged by a client.
 */
class MarkerSigner
{
    private const SEPARATOR = '.';

    private ?string $key = null;

    public function __construct(
        private readonly DeploymentConfig $deploymentConfig
    ) {
    }

    /**
     * Sign a payload, returning "<payload>.<hmac>".
     *
     * @throws RuntimeException
     */
    public function sign(string $payload): string
    {
        return $payload . self::SEPARATOR . $this->mac($payload);
    }

    /**
     * Verify a signed token and return its payload, or null when the signature is invalid.
     *
     * @throws RuntimeException
     */
    public function verify(?string $signed): ?string
    {
        if (!$signed) {
            return null;
        }

        $position = strrpos($signed, self::SEPARATOR);
        if ($position === false) {
            return null;
        }

        $payload = substr($signed, 0, $position);
        $mac = substr($signed, $position + 1);

        return hash_equals($this->mac($payload), $mac) ? $payload : null;
    }

    private function mac(string $payload): string
    {
        return hash_hmac('sha256', $payload, $this->getKey());
    }

    /**
     * @throws RuntimeException
     */
    private function getKey(): string
    {
        if ($this->key === null) {
            // crypt/key may hold several newline-separated keys after key rotation; the last is current.
            $raw = (string) $this->deploymentConfig->get('crypt/key');
            $keys = preg_split('/\s+/', trim($raw)) ?: [];
            $key = (string) end($keys);
            if ($key === '') {
                throw new RuntimeException(__('Universal captcha cannot sign form markers: crypt/key is not set.'));
            }
            $this->key = $key;
        }

        return $this->key;
    }
}
