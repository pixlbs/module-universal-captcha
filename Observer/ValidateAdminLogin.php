<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Observer;

use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\Plugin\AuthenticationException;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;
use PixelLabs\UniversalCaptcha\Model\Form\FormRegistry;
use PixelLabs\UniversalCaptcha\Model\TokenVerifier;

/**
 * Checks the admin login's token on `admin_user_authenticate_before`.
 *
 * Magento signs an admin in from any admin URL a login form is posted to (Backend's Authentication plugin, before
 * the controller's predispatch), so the login can't be gated on one controller. Throwing a plugin authentication
 * exception fails the login with its message, as a wrong password does.
 */
class ValidateAdminLogin implements ObserverInterface
{
    public const FORM_ID = 'admin_login';

    public function __construct(
        private readonly ConfigReader $config,
        private readonly FormRegistry $formRegistry,
        private readonly TokenVerifier $tokenVerifier,
        private readonly RequestInterface $request
    ) {
    }

    /**
     * @throws AuthenticationException
     */
    public function execute(Observer $observer): void
    {
        $form = $this->formRegistry->getById(self::FORM_ID);
        // The login is a POST, whose credentials Magento has already removed from the request (Backend's
        // Authentication plugin), so the event is all there is to go by, as for core reCAPTCHA's admin login.
        if (!$this->config->isEnabled()
            || $form === null
            || !$form->isEnabled()
            || !$this->request instanceof HttpRequest
            || !$this->request->isPost()
        ) {
            return;
        }

        $reasons = $this->tokenVerifier->verify($this->request, self::FORM_ID, Area::AREA_ADMINHTML);
        if ($reasons !== null) {
            throw new AuthenticationException(__('Security validation error: %1', implode(', ', $reasons)));
        }
    }
}
