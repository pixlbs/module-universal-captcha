<?php

declare(strict_types=1);

use Magento\Framework\Code\Generator\Io;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\TestFramework\Unit\Autoloader\FactoryGenerator;
use Magento\Framework\TestFramework\Unit\Autoloader\GeneratedClassesAutoloader;

/**
 * Outside a Magento install there is no generated/ code: generate the *Factory classes the tests mock on demand,
 * as Magento's own dev/tests/unit bootstrap does.
 */
require __DIR__ . '/../../vendor/autoload.php';

$generatedClasses = new GeneratedClassesAutoloader(
    [new FactoryGenerator()],
    new Io(new File(), sys_get_temp_dir() . '/pixellabs-universal-captcha-generated')
);
spl_autoload_register(static function (string $className) use ($generatedClasses): void {
    $generatedClasses->load($className);
});
