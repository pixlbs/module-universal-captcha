<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Observer;

use Magento\Framework\App\Area;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\State;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\PhpEnvironment\Request as HttpRequest;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;
use PixelLabs\UniversalCaptcha\Model\Form\FormRegistry;
use PixelLabs\UniversalCaptcha\Model\TokenVerifier;

/**
 * Checks the current request's token on any event a form declares (`event:<name>` in etc/universal_captcha.xml):
 * for what is neither a route nor an API call, such as a service a controller and a Magewire component both use.
 * The module dispatching the event points it here in its own events.xml; a missing or rejected token throws, which
 * the code dispatching the event answers as any failure of its own.
 */
class ValidateEvent implements ObserverInterface
{
    public function __construct(
        private readonly ConfigReader $config,
        private readonly FormRegistry $formRegistry,
        private readonly TokenVerifier $tokenVerifier,
        private readonly RequestInterface $request,
        private readonly State $state
    ) {
    }

    /**
     * @throws LocalizedException
     */
    public function execute(Observer $observer): void
    {
        if (!$this->config->isEnabled() || !$this->request instanceof HttpRequest) {
            return;
        }

        try {
            $area = $this->state->getAreaCode() === Area::AREA_ADMINHTML ? Area::AREA_ADMINHTML : Area::AREA_FRONTEND;
        } catch (LocalizedException) {
            return;
        }
        $form = $this->formRegistry->getFormForEvent($area, (string) $observer->getEvent()->getName());
        if ($form === null) {
            return;
        }

        $reasons = $this->tokenVerifier->verify($this->request, $form->getId(), $area);
        if ($reasons !== null) {
            throw new LocalizedException(__('Security validation error: %1', implode(', ', $reasons)));
        }
    }
}
