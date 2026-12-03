<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model\Form;

/**
 * Finds the forms a page posts, to protect: each form's selector, the route its action resolves to
 * (`frontName/controller/action`), and which declared form covers that route, if any.
 */
class FormScanner
{
    public function __construct(
        private readonly FormRegistry $formRegistry
    ) {
    }

    /**
     * @return list<array{selector: string, action: string, route: string|null, covered_by: string|null, suggestion: string}>
     */
    public function scan(string $html, string $pageUrl): array
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $found = [];
        /** @var \DOMElement $form */
        foreach ($document->getElementsByTagName('form') as $form) {
            if (strtolower($form->getAttribute('method') ?: 'get') !== 'post') {
                continue;
            }
            $action = $form->getAttribute('action') ?: $pageUrl;
            $route = $this->toRoute($action, $pageUrl);
            $covered = $route !== null ? $this->findCovering($route) : null;
            $selector = $this->selectorFor($form);

            $found[] = [
                'selector' => $selector,
                'action' => $action,
                'route' => $route,
                'covered_by' => $covered,
                'suggestion' => $covered === null ? $this->suggest($form, $selector, $route) : '',
            ];
        }

        return $found;
    }

    /**
     * The `frontName/controller/action` an action URL most likely resolves to: its first three path segments after
     * the page's base path, `index` for missing ones. Null for another host.
     */
    private function toRoute(string $action, string $pageUrl): ?string
    {
        $url = parse_url($action);
        $page = parse_url($pageUrl);
        if (!\is_array($url) || !\is_array($page) || (isset($url['host']) && $url['host'] !== ($page['host'] ?? null))) {
            return null;
        }

        $segments = array_values(array_filter(explode('/', (string) ($url['path'] ?? ''))));
        // Leave out index.php and a store code before the route (a short lower-case segment then three more).
        if (($segments[0] ?? '') === 'index.php') {
            array_shift($segments);
        }
        if (\count($segments) > 3 && preg_match('/^[a-z]{2}(_[a-z]{2})?$|^default$/', $segments[0])) {
            array_shift($segments);
        }
        if ($segments === []) {
            return null;
        }

        return strtolower(implode('/', \array_slice(array_pad($segments, 3, 'index'), 0, 3)));
    }

    private function findCovering(string $route): ?string
    {
        foreach ($this->formRegistry->getAllForms() as $form) {
            foreach ($form->getRequests() as $request) {
                if ($request->matchesPath($route)) {
                    return $form->getId();
                }
            }
        }

        return null;
    }

    private function selectorFor(\DOMElement $form): string
    {
        if ($form->getAttribute('id') !== '') {
            return '#' . $form->getAttribute('id');
        }
        $classes = array_filter(preg_split('/\s+/', $form->getAttribute('class')) ?: []);
        if ($classes !== []) {
            return 'form.' . implode('.', $classes);
        }

        return \sprintf('form[action*="%s"]', (string) parse_url($form->getAttribute('action'), PHP_URL_PATH));
    }

    private function suggest(\DOMElement $form, string $selector, ?string $route): string
    {
        $source = $form->getAttribute('id') ?: ($route ?? 'custom_form');
        $id = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($source)), '_');
        $id = preg_match('/^[a-z]/', $id) ? $id : 'form_' . $id;

        return "<form id=\"{$id}\" area=\"frontend\">\n"
            . "    <label>" . ucwords(str_replace('_', ' ', $id)) . "</label>\n"
            . "    <selector>" . htmlspecialchars($selector, ENT_XML1) . "</selector>\n"
            . ($route !== null ? "    <request match=\"{$route}\"/>\n" : '')
            . "</form>";
    }
}
