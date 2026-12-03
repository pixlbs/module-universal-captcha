<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model\Provider;

abstract class AbstractProvider implements ProviderInterface
{
    private const SERVICE_ERRORS = [
        'x-unavailable',
        'x-missing-secret-key',
        'missing-input-secret',
        'invalid-input-secret',
        'sitekey-secret-mismatch',
        'bad-request',
        'internal-error',
    ];

    /** @var string[] */
    private array $errors = [];

    public function verify(?string $token, string $remoteIp, string $hostname): bool
    {
        $this->errors = $this->check($token, $remoteIp, $hostname);

        return $this->errors === [];
    }

    public function getErrorMessages(): array
    {
        $messages = [];
        foreach ($this->errors as $code) {
            $messages[] = __($this->getAllErrorMessages()[$code] ?? 'unknown error.');
        }

        return $messages;
    }

    public function getErrorCodes(): array
    {
        return $this->errors;
    }

    public function hasServiceError(): bool
    {
        return array_intersect($this->errors, self::SERVICE_ERRORS) !== [];
    }

    public function getCspHosts(): array
    {
        return [];
    }

    public function isMisconfigured(): bool
    {
        return false;
    }

    /**
     * Error codes for the submitted token; an empty list means it is valid.
     *
     * @return string[]
     */
    abstract protected function check(?string $token, string $remoteIp, string $hostname): array;

    /**
     * @return array<string, string>
     */
    protected function getAllErrorMessages(): array
    {
        return [
            'x-missing-response' => 'please validate the security field or wait a few seconds before submitting the form.',
        ];
    }
}
