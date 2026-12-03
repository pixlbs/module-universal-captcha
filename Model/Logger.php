<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model;

use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;
use Psr\Log\LoggerInterface;

/**
 * Writes to var/log/universal_captcha.log. Rejections and service errors are always logged;
 * passes and provider request/response traces only when debug logging is enabled in the admin.
 */
class Logger
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly ConfigReader $config
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function debug(string $message, array $context = []): void
    {
        if ($this->config->isDebugEnabled()) {
            $this->logger->debug($message, $context);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    public function warning(string $message, array $context = []): void
    {
        $this->logger->warning($message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function error(string $message, array $context = []): void
    {
        $this->logger->error($message, $context);
    }
}
