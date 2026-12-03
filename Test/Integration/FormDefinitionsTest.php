<?php

declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Integration;

use Magento\Framework\App\Area;
use Magento\Framework\App\Route\ConfigInterface as RouteConfig;
use Magento\Framework\App\Router\ActionList;
use Magento\Framework\GraphQl\Schema\SchemaGeneratorInterface;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\Webapi\Model\Config as WebapiConfig;
use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Form\FormRegistry;
use PixelLabs\UniversalCaptcha\Model\Form\Request;

/**
 * The built-in forms in etc/universal_captcha.xml load in a real install, and every request they declare exists:
 * a controller for each path, a webapi.xml route for each REST route, a mutation for each GraphQL name.
 */
class FormDefinitionsTest extends TestCase
{
    private const BUILT_IN = [
        'customer_login', 'customer_create', 'customer_forgot_password', 'customer_edit', 'resend_confirmation_email',
        'contact', 'product_review', 'newsletter', 'send_friend', 'wishlist', 'coupon_code', 'place_order',
        'admin_login', 'admin_forgot_password',
    ];

    /**
     * @return array<string, list<Request>>
     */
    private function requestsByType(): array
    {
        $registry = Bootstrap::getObjectManager()->create(FormRegistry::class);
        $byType = [];
        foreach ($registry->getAllForms() as $form) {
            foreach ($form->getRequests() as $request) {
                $byType[$request->getType()][] = $request;
            }
        }

        return $byType;
    }

    public function testTheBuiltInFormsLoadFromTheXml(): void
    {
        $registry = Bootstrap::getObjectManager()->create(FormRegistry::class);
        $ids = array_map(static fn ($form): string => $form->getId(), $registry->getAllForms());

        self::assertEqualsCanonicalizing(self::BUILT_IN, $ids);
        self::assertSame(Area::AREA_ADMINHTML, $registry->getById('admin_login')?->getArea());
    }

    public function testEveryPathResolvesToAController(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $routes = $objectManager->get(RouteConfig::class);
        $actions = $objectManager->get(ActionList::class);
        $registry = $objectManager->create(FormRegistry::class);

        foreach ($registry->getAllForms() as $form) {
            $area = $form->getArea() === Area::AREA_ADMINHTML ? 'adminhtml' : 'frontend';
            foreach ($form->getRequests() as $request) {
                if ($request->getType() !== Request::TYPE_PATH) {
                    continue;
                }
                [$frontName, $controller, $action] = explode('/', $request->getValue());
                $found = false;
                foreach ($routes->getModulesByFrontName($frontName, $area) as $module) {
                    // ActionList takes the area for admin controllers, null for storefront ones.
                    $actionArea = $area === Area::AREA_ADMINHTML ? Area::AREA_ADMINHTML : null;
                    $found = $found || $actions->get($module, $actionArea, $controller, $action) !== null;
                }
                self::assertTrue($found, "{$form->getId()}: no controller for {$request}.");
            }
        }
    }

    public function testEveryRestRouteExists(): void
    {
        $routes = Bootstrap::getObjectManager()->get(WebapiConfig::class)->getServices()['routes'] ?? [];

        foreach ($this->requestsByType()[Request::TYPE_REST] ?? [] as $request) {
            self::assertArrayHasKey($request->getMethod(), $routes[$request->getValue()] ?? [], "No route for {$request}.");
        }
    }

    /**
     * @magentoAppArea graphql
     */
    public function testEveryMutationExists(): void
    {
        $schema = Bootstrap::getObjectManager()->get(SchemaGeneratorInterface::class)->generate();
        $mutations = $schema->getMutationType()?->getFieldNames() ?? [];

        foreach ($this->requestsByType()[Request::TYPE_GRAPHQL] ?? [] as $request) {
            self::assertContains($request->getValue(), $mutations, "No mutation {$request->getValue()}.");
        }
    }
}
