<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Plugin\Webapi;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Webapi\Exception as WebapiException;
use Magento\Framework\Webapi\Rest\Request as RestRequest;
use Magento\Webapi\Controller\Rest\RequestValidator;
use Magento\Webapi\Controller\Rest\Router;
use PixelLabs\UniversalCaptcha\Model\Webapi\EndpointGuard;

/**
 * Requires a token, in the X-Captcha-Token header, on the REST routes of enabled forms: after Magento's own request
 * validation (authorization, HTTPS), as a 400 when it is missing or rejected.
 */
class RestValidation
{
    public function __construct(
        private readonly EndpointGuard $guard,
        private readonly RestRequest $request,
        private readonly Router $router
    ) {
    }

    /**
     * @throws WebapiException
     */
    public function aroundValidate(RequestValidator $subject, callable $proceed): void
    {
        // Match a copy: the validation may change the request it is given.
        $request = clone $this->request;
        $proceed();

        $route = $this->router->match($request);
        $form = $this->guard->getFormForRest((string) $this->request->getHttpMethod(), (string) $route->getRoutePath());
        if ($form === null) {
            return;
        }

        try {
            $this->guard->assertValid($this->request, $form);
        } catch (LocalizedException $exception) {
            throw new WebapiException(__($exception->getMessage()));
        }
    }
}
