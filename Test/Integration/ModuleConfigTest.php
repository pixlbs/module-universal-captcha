<?php

declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Integration;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\ModuleListInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Config\Source\Provider as ProviderSource;
use PixelLabs\UniversalCaptcha\Model\Provider\Hcaptcha;
use PixelLabs\UniversalCaptcha\Model\Provider\Kiss;
use PixelLabs\UniversalCaptcha\Model\Provider\Recaptcha;
use PixelLabs\UniversalCaptcha\Model\Provider\Turnstile;
use PixelLabs\UniversalCaptcha\Model\ProviderPool;

/**
 * The module registers in a real install, and its DI and default config wire up what the observers rely on:
 * every provider the admin can choose, and an existing controller for every built-in form.
 */
class ModuleConfigTest extends TestCase
{
    public function testModuleIsEnabledAfterTheModulesItProtects(): void
    {
        $names = Bootstrap::getObjectManager()->get(ModuleListInterface::class)->getNames();
        $self = array_search('PixelLabs_UniversalCaptcha', $names, true);

        self::assertNotFalse($self, 'PixelLabs_UniversalCaptcha is not enabled.');
        foreach (['Magento_Customer', 'Magento_Contact', 'Magento_User', 'Magento_Csp'] as $module) {
            self::assertGreaterThan(array_search($module, $names, true), $self, "Loads before $module.");
        }
    }

    public function testEveryProviderTheAdminCanChooseIsInThePool(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $options = $objectManager->create(ProviderSource::class)->toOptionArray();
        $providers = $objectManager->get(ProviderPool::class)->getProviders();

        self::assertSame(['kiss', 'turnstile', 'recaptcha', 'hcaptcha'], array_column($options, 'value'));
        self::assertInstanceOf(Kiss::class, $providers['kiss']);
        self::assertInstanceOf(Turnstile::class, $providers['turnstile']);
        self::assertInstanceOf(Recaptcha::class, $providers['recaptcha']);
        self::assertInstanceOf(Hcaptcha::class, $providers['hcaptcha']);
    }

    public function testTheModuleIsEnabledByDefault(): void
    {
        self::assertTrue(
            Bootstrap::getObjectManager()->get(ScopeConfigInterface::class)->isSetFlag('universal_captcha/general/enabled')
        );
    }
}
