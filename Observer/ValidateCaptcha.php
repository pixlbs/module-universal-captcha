<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Observer;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;
use PixelLabs\UniversalCaptcha\Model\Form\FormRegistry;
use PixelLabs\UniversalCaptcha\Model\Logger;
use PixelLabs\UniversalCaptcha\Model\RejectionResponder;
use PixelLabs\UniversalCaptcha\Model\Security\MarkerSigner;
use PixelLabs\UniversalCaptcha\Model\TokenVerifier;

/**
 * Validates the captcha token on `controller_action_predispatch` for any protected form.
 *
 * A form is considered protected for this request when either (a) the dispatched controller is
 * mapped to an enabled form (strict; resists a stripped token) or (b) the POST carries a valid
 * HMAC-signed form marker for an enabled form (covers custom / third-party forms).
 *
 * One instance per area, configured as virtual types in di.xml.
 */
class ValidateCaptcha implements ObserverInterface
{
    /** Hidden field carrying the signed form identifier. */
    public const MARKER_FIELD = 'uc_form_id';

    /** Canonical field every provider writes its token to, and the server always reads. */
    public const TOKEN_FIELD = TokenVerifier::TOKEN_FIELD;

    private const MAX_MARKER_LENGTH = 256;

    public function __construct(
        private readonly ConfigReader $config,
        private readonly FormRegistry $formRegistry,
        private readonly MarkerSigner $signer,
        private readonly RejectionResponder $rejectionResponder,
        private readonly TokenVerifier $tokenVerifier,
        private readonly Logger $logger,
        private readonly string $area
    ) {
    }

    public function execute(Observer $observer): void
    {
        if (!$this->config->isEnabled()) {
            return;
        }

        $request = $observer->getEvent()->getData('request');
        $action = $observer->getEvent()->getData('controller_action');

        if (!$request instanceof HttpRequest || !$request->isPost()) {
            return;
        }

        $formId = $this->getProtectedFormId($request, $action, $this->area);
        if ($formId === null) {
            return;
        }

        $reasons = $this->tokenVerifier->verify($request, $formId, $this->area);
        if ($reasons !== null) {
            $this->rejectionResponder->reject($request, $reasons);
        }
    }

    /**
     * Id of the enabled form this request submits, or null when the request is not protected.
     *
     * @param HttpRequest $request
     * @param object|null $action
     */
    private function getProtectedFormId(HttpRequest $request, $action, string $area): ?string
    {
        if ($action !== null) {
            foreach ($this->formRegistry->getControllerMap($area) as $controller => $formId) {
                if (is_a($action, $controller)) {
                    return $formId;
                }
            }
        }

        // The route Magento dispatched, whatever URL (rewrite, store code) led to it.
        $route = strtolower(implode('/', [
            (string) $request->getModuleName(),
            (string) $request->getControllerName(),
            (string) $request->getActionName(),
        ]));
        $form = $this->formRegistry->getFormForRoute($area, $route);
        if ($form !== null) {
            return $form->getId();
        }

        try {
            $formId = $this->signer->verify(
                $this->getStringParam($request, self::MARKER_FIELD, self::MAX_MARKER_LENGTH)
            );
        } catch (\Throwable $exception) {
            $this->logger->error('Captcha form marker cannot be verified, enforcing validation', [
                'area' => $area,
                'exception' => $exception,
            ]);
            return 'unknown';
        }
        if ($formId !== null) {
            $form = $this->formRegistry->getById($formId);
            // A form checked on an event (the admin login) is not checked again here: tokens are single use.
            if ($form && $form->isEnabled() && $form->getArea() === $area && $form->getEvent() === null) {
                return $formId;
            }
        }

        return null;
    }

    /**
     * Non-empty string value of a POST param within the length cap, or null for anything else
     * (missing, array, oversized).
     */
    private function getStringParam(HttpRequest $request, string $name, int $maxLength): ?string
    {
        $value = $request->getParam($name);

        return \is_string($value) && $value !== '' && \strlen($value) <= $maxLength ? $value : null;
    }
}
