<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Block;

use Magento\Framework\App\Area;
use Magento\Framework\Serialize\Serializer\JsonHexTag;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;
use PixelLabs\UniversalCaptcha\Model\Form\FormConfig;
use PixelLabs\UniversalCaptcha\Model\Form\FormRegistry;
use PixelLabs\UniversalCaptcha\Model\Form\Request;
use PixelLabs\UniversalCaptcha\Model\Logger;
use PixelLabs\UniversalCaptcha\Model\Provider\ProviderInterface;
use PixelLabs\UniversalCaptcha\Model\ProviderPool;
use PixelLabs\UniversalCaptcha\Model\Security\MarkerSigner;
use PixelLabs\UniversalCaptcha\Model\TokenVerifier;
use PixelLabs\UniversalCaptcha\Observer\ValidateCaptcha;

/**
 * Single per-page block that hands the client runtime everything it needs to auto-attach the
 * active provider to the configured forms. Emits no widget markup itself — the client interprets
 * the provider's declarative descriptor.
 */
class Runtime extends Template
{
    private ?ProviderInterface $provider = null;

    private ?string $configJson = null;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly ConfigReader $config,
        private readonly ProviderPool $providerPool,
        private readonly FormRegistry $formRegistry,
        private readonly MarkerSigner $signer,
        private readonly JsonHexTag $json,
        private readonly Logger $logger,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getArea(): string
    {
        $area = (string) $this->getData('area');

        return $area === Area::AREA_ADMINHTML ? Area::AREA_ADMINHTML : Area::AREA_FRONTEND;
    }

    /**
     * Whether the runtime should render on this page at all.
     */
    public function isActive(): bool
    {
        try {
            return $this->config->isEnabled()
                && $this->config->getProvider($this->getArea()) !== ''
                && $this->getForms() !== []
                && !$this->getProvider()->isMisconfigured()
                && $this->getConfigJson() !== '';
        } catch (\Throwable $exception) {
            $this->logger->error('Universal captcha runtime failed to initialise', ['exception' => $exception]);

            return false;
        }
    }

    public function getJsUrl(): string
    {
        return $this->getViewFileUrl('PixelLabs_UniversalCaptcha::js/universal-captcha.js');
    }

    /**
     * JSON blob consumed by the client runtime.
     */
    public function getConfigJson(): string
    {
        if ($this->configJson !== null) {
            return $this->configJson;
        }

        $forms = [];
        foreach ($this->getForms() as $form) {
            $forms[] = [
                'id' => $form->getId(),
                'selector' => $form->getSelector(),
                'marker' => $this->signer->sign($form->getId()),
                // How the page recognises the form's fetch/XHR requests, to add the token header to them.
                'requests' => array_values(array_filter(array_map(
                    static fn (Request $request): ?array => $request->toClientPattern(),
                    $form->getRequests()
                ))),
            ];
        }

        // JSON_HEX_TAG keeps a "</script>" inside any value from closing the inline JSON element.
        $this->configJson = $this->json->serialize([
            'markerField' => ValidateCaptcha::MARKER_FIELD,
            'tokenField' => ValidateCaptcha::TOKEN_FIELD,
            'headerName' => TokenVerifier::TOKEN_HEADER,
            'descriptor' => $this->getProvider()->getClientDescriptor(),
            'forms' => $forms,
            'messages' => [
                'required' => (string) __('Please complete the security check before continuing.'),
                'failed' => (string) __('Security check failed, please try again.'),
                'cancel' => (string) __('Cancel'),
            ],
        ]);

        return $this->configJson;
    }

    /**
     * @return FormConfig[]
     */
    private function getForms(): array
    {
        $forms = $this->formRegistry->getEnabledForms($this->getArea());

        $filter = $this->getData('form_ids');
        if (\is_array($filter) && $filter !== []) {
            $forms = array_values(array_filter(
                $forms,
                static fn (FormConfig $form): bool => \in_array($form->getId(), $filter, true)
            ));
        }

        return $forms;
    }

    /**
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    private function getProvider(): ProviderInterface
    {
        if ($this->provider === null) {
            $this->provider = $this->providerPool->getForArea($this->getArea());
        }

        return $this->provider;
    }
}
