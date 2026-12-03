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
 * A captcha provider is the single source of truth for one service: it verifies a token
 * server-side, describes to the client (declaratively) how to render/tokenise, and lists the hosts
 * it needs allowed under a strict CSP. The client runtime stays provider-agnostic — it only
 * interprets the descriptor returned here.
 */
interface ProviderInterface
{
    /**
     * Name shown in the admin provider selector.
     */
    public function getLabel(): Phrase;

    /**
     * Verify a submitted token. On failure, populate the error list (see getErrorMessages()).
     *
     * $remoteIp is forwarded to the provider for risk scoring ('' when unknown); $hostname is the
     * host the form was submitted to, so tokens solved on another site are rejected.
     */
    public function verify(?string $token, string $remoteIp, string $hostname): bool;

    /**
     * Human-readable reasons the last verify() failed.
     *
     * @return \Magento\Framework\Phrase[]
     */
    public function getErrorMessages(): array;

    /**
     * Raw error codes of the last failed verify().
     *
     * @return string[]
     */
    public function getErrorCodes(): array;

    /**
     * True when the last verify() failed because of the provider service or its configuration
     * (outage, wrong secret) rather than the visitor's token.
     */
    public function hasServiceError(): bool;

    /**
     * Declarative description the client runtime interprets. Shape:
     *  - style:   'widget' | 'invisible' | 'field'
     *  - script:  provider JS url, or null
     *  - global:  window global name (widget/invisible), or null
     *  - render:  params for window[global].render(container, {...}) (widget)
     *  - execute: params for window[global].execute(sitekey, {action}) (invisible)
     *  - token:   static server-signed token (field)
     *
     * @return array<string, mixed>
     */
    public function getClientDescriptor(): array;

    /**
     * Hosts this provider needs allowed under a strict Content-Security-Policy.
     *
     * @return string[]
     */
    public function getCspHosts(): array;

    /**
     * True when the provider cannot operate because required credentials are missing.
     */
    public function isMisconfigured(): bool;
}
