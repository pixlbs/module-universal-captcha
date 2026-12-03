<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Model\Config\Backend;

use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Config\Backend\FormStates;

class FormStatesTest extends TestCase
{
    public function testItStoresAFormIdToEnabledMap(): void
    {
        $backend = $this->backend(['customer_login' => '0', 'contact' => '1']);

        $backend->beforeSave();

        self::assertSame('{"customer_login":"0","contact":"1"}', $backend->getValue());
    }

    public function testItDropsInvalidIdsAndKeepsMalformedValuesProtected(): void
    {
        $backend = $this->backend(['contact' => 'yes', 'evil"]' => '1', 'newsletter' => ['1']]);

        $backend->beforeSave();

        self::assertSame('{"contact":"1","newsletter":"1"}', $backend->getValue());
    }

    /**
     * @param array<string, mixed> $value
     */
    private function backend(array $value): FormStates
    {
        /** @var FormStates $backend */
        $backend = (new ObjectManager($this))->getObject(FormStates::class, ['serializer' => new Json()]);
        $backend->setValue($value);

        return $backend;
    }
}
