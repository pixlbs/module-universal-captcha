<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model\Config\Definition;

use Magento\Framework\Config\ConverterInterface;

/**
 * The merged etc/universal_captcha.xml files as form definitions:
 * `[id => [label, area, enabled, selector, requests]]`, where enabled is null when no file sets it, and requests
 * are the enabled ones' `match` lines.
 */
class Converter implements ConverterInterface
{
    /**
     * @param \DOMDocument $source
     * @return array<string, array{label: string, area: string|null, enabled: bool|null, selector: string, requests: list<string>}>
     */
    public function convert($source): array
    {
        $forms = [];
        /** @var \DOMElement $form */
        foreach ($source->getElementsByTagName('form') as $form) {
            $requests = [];
            /** @var \DOMElement $request */
            foreach ($form->getElementsByTagName('request') as $request) {
                if (!$this->isTrue($request->getAttribute('disabled'))) {
                    $requests[] = $request->getAttribute('match');
                }
            }

            $forms[$form->getAttribute('id')] = [
                'label' => $this->childText($form, 'label'),
                'area' => $form->getAttribute('area') ?: null,
                'enabled' => $form->hasAttribute('enabled') ? $this->isTrue($form->getAttribute('enabled')) : null,
                'selector' => $this->childText($form, 'selector'),
                'requests' => $requests,
            ];
        }

        return $forms;
    }

    private function childText(\DOMElement $element, string $name): string
    {
        $child = $element->getElementsByTagName($name)->item(0);

        return $child !== null ? trim($child->textContent) : '';
    }

    private function isTrue(string $value): bool
    {
        return \in_array(strtolower($value), ['1', 'true'], true);
    }
}
