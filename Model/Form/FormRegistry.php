<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model\Form;

use Magento\Framework\App\Area;
use Magento\Framework\Config\Data;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;
use PixelLabs\UniversalCaptcha\Model\Logger;

/**
 * The protected forms: declared in any module's etc/universal_captcha.xml (merged by form id), plus the `forms`
 * argument of this class in di.xml (the earlier format, still read), each enabled or not as the admin set it, else
 * as its definition says, else enabled.
 *
 * @phpstan-type Definition array{
 *     label?: string,
 *     area?: string|null,
 *     enabled?: bool|null,
 *     selector?: string,
 *     controller?: string,
 *     event?: string,
 *     requests?: list<string>
 * }
 */
class FormRegistry
{
    /** @var array<string, list<FormConfig>>|null */
    private ?array $cache = null;

    /**
     * @param array<string, Definition> $forms Definitions from di.xml
     * @param Data|null $definitions The merged etc/universal_captcha.xml files
     */
    public function __construct(
        private readonly ConfigReader $config,
        private readonly FormConfigFactory $formConfigFactory,
        private readonly array $forms = [],
        private readonly ?Data $definitions = null,
        private readonly ?Logger $logger = null
    ) {
    }

    /**
     * @return list<FormConfig>
     */
    public function getAllForms(): array
    {
        return array_merge(...array_values($this->load()));
    }

    /**
     * @return list<FormConfig>
     */
    public function getForms(string $area): array
    {
        return $this->load()[$area] ?? [];
    }

    /**
     * @return list<FormConfig>
     */
    public function getEnabledForms(string $area): array
    {
        return array_values(array_filter(
            $this->getForms($area),
            static fn (FormConfig $form): bool => $form->isEnabled()
        ));
    }

    public function getById(string $id): ?FormConfig
    {
        foreach ($this->load() as $forms) {
            foreach ($forms as $form) {
                if ($form->getId() === $id) {
                    return $form;
                }
            }
        }

        return null;
    }

    /**
     * Enabled `controller class => form id` map for the area, used for strict predispatch gating.
     *
     * @return array<string, string>
     */
    public function getControllerMap(string $area): array
    {
        $map = [];
        foreach ($this->getEnabledForms($area) as $form) {
            foreach ($form->getRequests() as $request) {
                if ($request->getType() === Request::TYPE_CONTROLLER) {
                    $map[$request->getValue()] = $form->getId();
                }
            }
        }

        return $map;
    }

    /**
     * The enabled form of the area a dispatched route (`frontName/controller/action`) belongs to.
     */
    public function getFormForRoute(string $area, string $route): ?FormConfig
    {
        return $this->findEnabled($area, static fn (Request $request): bool => $request->matchesPath($route));
    }

    /**
     * The enabled storefront form a REST route (its webapi.xml path) belongs to.
     */
    public function getFormForRest(string $method, string $routePath): ?FormConfig
    {
        return $this->findEnabled(
            Area::AREA_FRONTEND,
            static fn (Request $request): bool => $request->matchesRest($method, $routePath)
        );
    }

    /**
     * The enabled storefront form a GraphQL mutation belongs to.
     */
    public function getFormForMutation(string $name): ?FormConfig
    {
        return $this->findEnabled(Area::AREA_FRONTEND, static fn (Request $request): bool => $request->matchesMutation($name));
    }

    /**
     * The enabled form of the area an event belongs to.
     */
    public function getFormForEvent(string $area, string $name): ?FormConfig
    {
        return $this->findEnabled($area, static fn (Request $request): bool => $request->matchesEvent($name));
    }

    /**
     * @param callable(Request): bool $matches
     */
    private function findEnabled(string $area, callable $matches): ?FormConfig
    {
        foreach ($this->getEnabledForms($area) as $form) {
            foreach ($form->getRequests() as $request) {
                if ($matches($request)) {
                    return $form;
                }
            }
        }

        return null;
    }

    /**
     * @return array<string, list<FormConfig>>
     */
    private function load(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $states = $this->config->getFormStates();
        $byArea = [];
        foreach ($this->getDefinitions() as $id => $definition) {
            $id = (string) $id;
            if (!FormConfig::isValidId($id)) {
                continue;
            }

            $area = (string) ($definition['area'] ?? '') ?: Area::AREA_FRONTEND;
            $byArea[$area][] = $this->formConfigFactory->create([
                'id' => $id,
                'area' => $area,
                'enabled' => $states[$id] ?? $definition['enabled'] ?? true,
                'selector' => (string) ($definition['selector'] ?? ''),
                'controller' => $definition['controller'] ?? null,
                'label' => (string) ($definition['label'] ?? ''),
                'event' => $definition['event'] ?? null,
                'requests' => $this->parseRequests($id, $definition['requests'] ?? []),
            ]);
        }

        return $this->cache = $byArea;
    }

    /**
     * The XML definitions, with the di.xml ones over them by form id (and their requests added).
     *
     * @return array<string, Definition>
     */
    private function getDefinitions(): array
    {
        /** @var array<string, Definition> $definitions */
        // Without a path, all the data.
        $definitions = $this->definitions?->get() ?? [];
        foreach ($this->forms as $id => $definition) {
            $id = (string) $id;
            $requests = array_merge($definitions[$id]['requests'] ?? [], $definition['requests'] ?? []);
            $definitions[$id] = array_merge($definitions[$id] ?? [], $definition, ['requests' => $requests]);
        }

        return $definitions;
    }

    /**
     * @param list<string> $lines
     * @return Request[]
     */
    private function parseRequests(string $formId, array $lines): array
    {
        $requests = [];
        foreach ($lines as $line) {
            try {
                $requests[] = Request::parse($line);
            } catch (\InvalidArgumentException $exception) {
                $this->logger?->warning('Captcha form request ignored', [
                    'form' => $formId,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return $requests;
    }
}
