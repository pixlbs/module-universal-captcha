<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Block\Adminhtml\System\Config\Form\Field;

use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\App\Area;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Phrase;
use Magento\Framework\View\Helper\SecureHtmlRenderer;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;
use PixelLabs\UniversalCaptcha\Model\Form\FormConfig;
use PixelLabs\UniversalCaptcha\Model\Form\FormRegistry;

/**
 * Read-only list of the forms declared in etc/universal_captcha.xml (and di.xml), with an enabled toggle per form.
 */
class FormStates extends Field
{
    /** @var string */
    protected $_template = 'PixelLabs_UniversalCaptcha::system/config/form-states.phtml';

    /** @var array<string, bool> */
    private array $states = [];

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly FormRegistry $formRegistry,
        private readonly ConfigReader $config,
        array $data = [],
        ?SecureHtmlRenderer $secureRenderer = null
    ) {
        parent::__construct($context, $data, $secureRenderer);
    }

    /**
     * @return FormConfig[]
     */
    public function getForms(): array
    {
        return $this->formRegistry->getAllForms();
    }

    public function isFormEnabled(FormConfig $form): bool
    {
        // Without a saved state, as the definition says (etc/universal_captcha.xml enabled="false", else on).
        return $this->states[$form->getId()] ?? $form->isEnabled();
    }

    public function getAreaLabel(FormConfig $form): Phrase
    {
        return $form->getArea() === Area::AREA_ADMINHTML ? __('Admin') : __('Frontend');
    }

    protected function _getElementHtml(AbstractElement $element): string
    {
        $this->setElement($element);
        $this->states = $this->config->parseFormStates($element->getValue());

        return $this->_toHtml();
    }
}
