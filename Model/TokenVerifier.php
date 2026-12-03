<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Framework\HTTP\PhpEnvironment\Request as HttpRequest;
use Magento\Framework\Phrase;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;

/**
 * Checks a request's captcha token with the area's provider, and logs the outcome: the shared part of every place
 * a form is enforced (the predispatch observer, the admin login, the web API).
 *
 * The token comes from the form's hidden field, or from the X-Captcha-Token header that AJAX and API clients send.
 */
class TokenVerifier
{
    /** Canonical field every provider writes its token to. */
    public const TOKEN_FIELD = 'uc_token';

    /** Header carrying the token for requests without a form body (JSON AJAX, fetch, web API). */
    public const TOKEN_HEADER = 'X-Captcha-Token';

    private const MAX_TOKEN_LENGTH = 8192;

    private bool $serviceError = false;

    public function __construct(
        private readonly ConfigReader $config,
        private readonly ProviderPool $providerPool,
        private readonly Logger $logger,
        private readonly RemoteAddress $remoteAddress
    ) {
    }

    /**
     * Null when the request's token passes, otherwise the reasons to show the visitor. A provider that cannot be
     * resolved is logged and not enforced; a verification that throws fails closed.
     *
     * @return Phrase[]|null
     */
    public function verify(HttpRequest $request, string $formId, string $area): ?array
    {
        $this->serviceError = false;
        $context = [
            'form' => $formId,
            'area' => $area,
            'provider' => $this->config->getProvider($area),
            'ip' => $this->remoteAddress->getRemoteAddress() ?: null,
            'path' => $request->getPathInfo(),
        ];

        try {
            $provider = $this->providerPool->getForArea($area);
        } catch (LocalizedException $exception) {
            $this->logger->error('Captcha provider misconfigured, skipping validation', $context + [
                'exception' => $exception,
            ]);
            return null;
        }

        try {
            $verified = $provider->verify(
                $this->readToken($request),
                (string) $context['ip'],
                (string) $request->getHttpHost()
            );
            if ($verified) {
                $this->logger->debug('Captcha passed', $context);
                return null;
            }
            $context['errors'] = $provider->getErrorCodes();
            if ($provider->hasServiceError()) {
                $this->serviceError = true;
                $this->logger->error('Captcha rejected: provider service or configuration error', $context);
            } else {
                $this->logger->warning('Captcha rejected', $context);
            }

            return $provider->getErrorMessages();
        } catch (\Throwable $exception) {
            $this->serviceError = true;
            $this->logger->error('Captcha rejected: verification threw an exception', $context + [
                'errors' => ['x-exception'],
                'exception' => $exception,
            ]);

            return [__('unable to validate the form, please try again later.')];
        }
    }

    /**
     * Whether the last rejection came from the provider service or its configuration (outage, wrong secret, an
     * exception) rather than from the visitor's token.
     */
    public function wasServiceError(): bool
    {
        return $this->serviceError;
    }

    /**
     * The token from the form field or, failing that, the header; null for anything unusable (missing, array,
     * oversized).
     */
    public function readToken(HttpRequest $request): ?string
    {
        foreach ([$request->getParam(self::TOKEN_FIELD), $request->getHeader(self::TOKEN_HEADER)] as $value) {
            if (\is_string($value) && $value !== '' && \strlen($value) <= self::MAX_TOKEN_LENGTH) {
                return $value;
            }
        }

        return null;
    }
}
