<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Model\Config\Backend;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Config\Backend\ScoreThreshold;

class ScoreThresholdTest extends TestCase
{
    /**
     * @dataProvider validProvider
     */
    public function testItAcceptsAScoreBetweenZeroAndOne(string $value, string $stored): void
    {
        $backend = $this->backend($value);

        $backend->beforeSave();

        self::assertSame($stored, $backend->getValue());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function validProvider(): array
    {
        return [
            'lower bound' => ['0', '0'],
            'middle' => ['0.5', '0.5'],
            'upper bound' => ['1', '1'],
            'padded' => [' 0.7 ', '0.7'],
            'empty uses the default' => ['', ''],
        ];
    }

    /**
     * @dataProvider invalidProvider
     */
    public function testItRejectsAnythingElse(string $value): void
    {
        $this->expectException(LocalizedException::class);

        $this->backend($value)->beforeSave();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidProvider(): array
    {
        return [
            'text' => ['abc'],
            'negative' => ['-0.1'],
            'above one' => ['1.5'],
            'comma decimal' => ['0,5'],
        ];
    }

    private function backend(string $value): ScoreThreshold
    {
        /** @var ScoreThreshold $backend */
        $backend = (new ObjectManager($this))->getObject(ScoreThreshold::class);
        $backend->setValue($value);

        return $backend;
    }
}
