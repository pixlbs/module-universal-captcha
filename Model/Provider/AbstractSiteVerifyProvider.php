<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model\Provider;

use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\Serialize\Serializer\Json;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;
use PixelLabs\UniversalCaptcha\Model\Logger;

/**
 * Shared flow for services verified server-side through a siteverify endpoint (Turnstile,
 * reCAPTCHA, hCaptcha): token and secret present, the service confirms success, then any
 * provider-specific checks on the response.
 */
abstract class AbstractSiteVerifyProvider extends AbstractProvider
{
    private const VERIFY_TIMEOUT = 5;

    public function __construct(
        protected readonly Curl $curl,
        protected readonly Json $json,
        protected readonly ConfigReader $config,
        protected readonly Logger $logger
    ) {
    }

    public function isMisconfigured(): bool
    {
        return $this->config->getSiteKey($this->getCode()) === '';
    }

    /**
     * Config group code under universal_captcha/ (site_key, secret_key).
     */
    abstract protected function getCode(): string;

    abstract protected function getSiteVerifyUrl(): string;

    /**
     * A display setting of this provider (theme, lang, size, position) from the admin; '' when not set.
     */
    protected function getSetting(string $setting): string
    {
        return $this->config->getProviderSetting($this->getCode(), $setting);
    }

    /**
     * "&hl=<code>" for the provider's script when a language is set, so the widget follows it.
     */
    protected function languageParameter(): string
    {
        $code = $this->getSetting('lang');

        return $code !== '' ? '&hl=' . rawurlencode($code) : '';
    }

    /**
     * Provider-specific checks on a response the service already reported as successful.
     *
     * @param array<string, mixed> $result
     * @return string[]
     */
    protected function checkResult(array $result, string $hostname): array
    {
        return [];
    }

    protected function check(?string $token, string $remoteIp, string $hostname): array
    {
        if (!$token) {
            return ['x-missing-response'];
        }

        $secretKey = $this->config->getSecretKey($this->getCode());
        if (!$secretKey) {
            return ['x-missing-secret-key'];
        }

        $result = $this->siteVerify($secretKey, $token, $remoteIp);
        if (!$result) {
            return ['x-unavailable'];
        }

        if (!($result['success'] ?? false)) {
            $codes = $result['error-codes'] ?? [];

            return \is_array($codes) && $codes !== [] ? array_map('strval', $codes) : ['x-unavailable'];
        }

        return $this->checkResult($result, $hostname);
    }

    /**
     * @param array<string, mixed> $result
     */
    protected function matchesHostname(array $result, string $hostname): bool
    {
        return $hostname !== ''
            && \is_string($result['hostname'] ?? null)
            && strcasecmp($result['hostname'], $hostname) === 0;
    }

    protected function getAllErrorMessages(): array
    {
        return array_merge(parent::getAllErrorMessages(), [
            'x-missing-secret-key' => 'unable to validate the form, the secret key is missing.',
            'x-unavailable' => 'unable to contact the Captcha provider to validate the form.',
            'hostname-mismatch' => 'the security check was completed on a different website.',
        ]);
    }

    /**
     * POST a verification request to the siteverify endpoint and return the decoded body.
     *
     * @return array<string, mixed>
     */
    private function siteVerify(string $secret, string $token, string $remoteIp): array
    {
        $url = $this->getSiteVerifyUrl();
        $data = ['secret' => $secret, 'response' => $token];
        if ($remoteIp !== '') {
            $data['remoteip'] = $remoteIp;
        }

        try {
            $this->curl->setTimeout(self::VERIFY_TIMEOUT);
            $this->curl->post($url, $data);
            $result = $this->json->unserialize($this->curl->getBody());
        } catch (\Throwable $exception) {
            $this->logger->error('Captcha siteverify request failed', [
                'url' => $url,
                'status' => $this->curl->getStatus(),
                'exception' => $exception,
            ]);

            return [];
        }

        if (!\is_array($result)) {
            $this->logger->error('Captcha siteverify returned an unexpected response', [
                'url' => $url,
                'status' => $this->curl->getStatus(),
            ]);

            return [];
        }

        $this->logger->debug('Captcha siteverify response', [
            'url' => $url,
            'status' => $this->curl->getStatus(),
            'response' => $result,
        ]);

        return $result;
    }
}
