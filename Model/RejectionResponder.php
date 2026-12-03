<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model;

use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\App\Response\RedirectInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Phrase;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * Turns a failed captcha check into the HTTP outcome: stop the dispatched action, then either send
 * the visitor back with a flash message or, for AJAX/fetch submissions, answer 400 with a JSON error.
 */
class RejectionResponder
{
    public function __construct(
        private readonly ManagerInterface $messageManager,
        private readonly RedirectInterface $redirect,
        private readonly HttpResponse $response,
        private readonly ActionFlag $actionFlag,
        private readonly Json $json
    ) {
    }

    /**
     * @param Phrase[] $reasons
     */
    public function reject(HttpRequest $request, array $reasons): void
    {
        $message = __('Security validation error: %1', implode(', ', $reasons));

        if ($this->expectsJson($request)) {
            $this->response->setHttpResponseCode(400);
            $this->response->setHeader('Content-Type', 'application/json', true);
            $body = $this->json->serialize(['success' => false, 'message' => (string) $message]);
            $this->response->setBody(\is_string($body) ? $body : '');
        } else {
            $this->messageManager->addErrorMessage($message);
            $this->redirect->redirect($this->response, $this->redirect->getRefererUrl());
        }

        $this->actionFlag->set('', ActionInterface::FLAG_NO_DISPATCH, true);
    }

    /**
     * fetch() sends no X-Requested-With header by default, so an explicit JSON Accept also counts.
     */
    private function expectsJson(HttpRequest $request): bool
    {
        return $request->isAjax() || str_contains((string) $request->getHeader('Accept'), 'application/json');
    }
}
