<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Model;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;
use PixelLabs\UniversalCaptcha\Model\Logger;
use Psr\Log\LoggerInterface;

class LoggerTest extends TestCase
{
    private LoggerInterface&MockObject $namedLogger;
    private ConfigReader&MockObject $config;
    private Logger $logger;

    protected function setUp(): void
    {
        $this->namedLogger = $this->createMock(LoggerInterface::class);
        $this->config = $this->createMock(ConfigReader::class);
        $this->logger = new Logger($this->namedLogger, $this->config);
    }

    public function testDebugEntriesAreWrittenWhenDebugIsEnabled(): void
    {
        $this->config->method('isDebugEnabled')->willReturn(true);

        $this->namedLogger->expects(self::once())->method('debug')->with('passed', ['form' => 'contact']);

        $this->logger->debug('passed', ['form' => 'contact']);
    }

    public function testDebugEntriesAreDroppedWhenDebugIsDisabled(): void
    {
        $this->config->method('isDebugEnabled')->willReturn(false);

        $this->namedLogger->expects(self::never())->method('debug');

        $this->logger->debug('passed');
    }

    public function testWarningsAreAlwaysWritten(): void
    {
        $this->config->method('isDebugEnabled')->willReturn(false);

        $this->namedLogger->expects(self::once())->method('warning')->with('rejected', ['form' => 'contact']);

        $this->logger->warning('rejected', ['form' => 'contact']);
    }

    public function testErrorsAreAlwaysWritten(): void
    {
        $this->config->method('isDebugEnabled')->willReturn(false);

        $this->namedLogger->expects(self::once())->method('error')->with('siteverify failed', ['status' => 503]);

        $this->logger->error('siteverify failed', ['status' => 503]);
    }
}
