<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Model\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;

class ConfigReaderTest extends TestCase
{
    /**
     * @dataProvider scoreProvider
     */
    public function testTheScoreThresholdFallsBackToTheDefaultWhenUnusable(mixed $stored, float $expected): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($stored);

        $reader = new ConfigReader($scopeConfig, $this->createMock(EncryptorInterface::class), new Json());

        self::assertSame($expected, $reader->getRecaptchaScoreThreshold());
    }

    /**
     * @dataProvider formStatesProvider
     * @param array<string, bool> $expected
     */
    public function testItParsesStoredFormStates(mixed $stored, array $expected): void
    {
        $reader = new ConfigReader(
            $this->createMock(ScopeConfigInterface::class),
            $this->createMock(EncryptorInterface::class),
            new Json()
        );

        self::assertSame($expected, $reader->parseFormStates($stored));
    }

    /**
     * @return array<string, array{mixed, array<string, bool>}>
     */
    public static function formStatesProvider(): array
    {
        return [
            'map' => ['{"customer_login":"0","contact":"1"}', ['customer_login' => false, 'contact' => true]],
            'already unserialized' => [['contact' => '0'], ['contact' => false]],
            'legacy grid rows' => [
                '[{"form_id":"customer_login","selector":"","area":"frontend","enabled":"0"},'
                    . '{"form_id":"contact","selector":"#c","area":"frontend","enabled":"1"}]',
                ['customer_login' => false, 'contact' => true],
            ],
            'legacy rows keyed by row id' => [
                ['_1' => ['form_id' => 'newsletter', 'enabled' => '0']],
                ['newsletter' => false],
            ],
            'unset' => [null, []],
            'garbage' => ['not json', []],
        ];
    }

    /**
     * @return array<string, array{mixed, float}>
     */
    public static function scoreProvider(): array
    {
        return [
            'valid' => ['0.3', 0.3],
            'zero is a deliberate choice' => ['0', 0.0],
            'unset' => [null, 0.5],
            'empty' => ['', 0.5],
            'text' => ['abc', 0.5],
            'out of range' => ['2', 0.5],
            'negative' => ['-1', 0.5],
        ];
    }
}
