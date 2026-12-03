<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model\Webapi;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\App\Area;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\PhpEnvironment\Request;
use Magento\Webapi\Model\Config as WebapiConfig;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;
use PixelLabs\UniversalCaptcha\Model\Form\FormConfig;
use PixelLabs\UniversalCaptcha\Model\Form\FormRegistry;
use PixelLabs\UniversalCaptcha\Model\TokenVerifier;

/**
 * Which web API operations need a token, and checking it, for the REST, SOAP and GraphQL hooks.
 *
 * An operation needs one when an enabled storefront form declares it (its REST route or GraphQL mutation in
 * etc/universal_captcha.xml). Integrations are never asked: they are trusted server-to-server clients.
 */
class EndpointGuard
{
    /** @var array<string, list<array{string, string}>>|null `class::method` => its REST [method, route] pairs */
    private ?array $routesByService = null;

    public function __construct(
        private readonly ConfigReader $config,
        private readonly FormRegistry $formRegistry,
        private readonly TokenVerifier $tokenVerifier,
        private readonly UserContextInterface $userContext,
        private readonly WebapiConfig $webapiConfig
    ) {
    }

    public function getFormForRest(string $method, string $routePath): ?FormConfig
    {
        return $this->config->isEnabled() ? $this->formRegistry->getFormForRest($method, $routePath) : null;
    }

    public function getFormForMutation(string $name): ?FormConfig
    {
        return $this->config->isEnabled() ? $this->formRegistry->getFormForMutation($name) : null;
    }

    /**
     * The form protecting a service method through one of its REST routes (for SOAP, which has no routes).
     */
    public function getFormForService(string $class, string $method): ?FormConfig
    {
        foreach ($this->getRoutesByService()[ltrim($class, '\\') . '::' . $method] ?? [] as [$httpMethod, $route]) {
            $form = $this->getFormForRest($httpMethod, $route);
            if ($form !== null) {
                return $form;
            }
        }

        return null;
    }

    public function isIntegration(): bool
    {
        return (int) $this->userContext->getUserType() === UserContextInterface::USER_TYPE_INTEGRATION;
    }

    /**
     * @throws LocalizedException With the validation (or technical) failure message, when the token isn't valid
     */
    public function assertValid(Request $request, FormConfig $form): void
    {
        if ($this->isIntegration()
            || $this->tokenVerifier->verify($request, $form->getId(), Area::AREA_FRONTEND) === null
        ) {
            return;
        }

        throw new LocalizedException(__(
            $this->tokenVerifier->wasServiceError()
                ? $this->config->getTechnicalFailureMessage()
                : $this->config->getValidationFailureMessage()
        ));
    }

    /**
     * @return array<string, list<array{string, string}>>
     */
    private function getRoutesByService(): array
    {
        if ($this->routesByService === null) {
            $this->routesByService = [];
            foreach ($this->webapiConfig->getServices()['routes'] ?? [] as $route => $methods) {
                foreach ((array) $methods as $httpMethod => $definition) {
                    $service = $definition['service'] ?? [];
                    if (isset($service['class'], $service['method'])) {
                        $key = ltrim((string) $service['class'], '\\') . '::' . $service['method'];
                        $this->routesByService[$key][] = [(string) $httpMethod, (string) $route];
                    }
                }
            }
        }

        return $this->routesByService;
    }
}
