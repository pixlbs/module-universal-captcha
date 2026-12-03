<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Plugin\Webapi;

use Magento\Framework\Webapi\Exception as WebapiException;
use Magento\Framework\Webapi\Request;
use Magento\Webapi\Controller\Soap\Request\Handler;
use Magento\Webapi\Model\ServiceMetadata;
use Magento\Webapi\Model\Soap\Config as SoapConfig;
use PixelLabs\UniversalCaptcha\Model\Webapi\EndpointGuard;

/**
 * SOAP has no place for a token: the operations of enabled forms (the service methods behind their REST routes)
 * are open to integrations only.
 */
class SoapValidation
{
    public function __construct(
        private readonly EndpointGuard $guard,
        private readonly Request $request,
        private readonly SoapConfig $soapConfig
    ) {
    }

    /**
     * @param Handler $subject
     * @param string $operation
     * @param mixed $arguments
     * @throws WebapiException
     *
     * @phpcs:disable PSR1.Methods.CamelCapsMethodName
     */
    public function before__call(Handler $subject, $operation, $arguments): void
    {
        $services = $this->request->getRequestedServices();
        $info = $this->soapConfig->getServiceMethodInfo($operation, \is_array($services) ? $services : []);
        $form = $this->guard->getFormForService(
            (string) ($info[ServiceMetadata::KEY_CLASS] ?? ''),
            (string) ($info[ServiceMetadata::KEY_METHOD] ?? '')
        );

        if ($form !== null && !$this->guard->isIntegration()) {
            throw new WebapiException(__('Operation is available only to integrations'));
        }
    }
}
