<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model\Form;

/**
 * Immutable description of a single protected form: where the runtime attaches in the browser (its selector), and
 * the requests the server requires its token on (see Request).
 */
class FormConfig
{
    /** Same rule as Magento's `validate-code`, which the admin grid applies client-side. */
    private const ID_PATTERN = '/^[a-zA-Z][a-zA-Z0-9_]+$/';

    /** @var Request[] */
    private readonly array $requests;

    /**
     * @param string|null $controller A controller action class, as a `controller:` request (di.xml definitions)
     * @param string|null $event An event, as an `event:` request
     * @param Request[] $requests
     */
    public function __construct(
        private readonly string $id,
        private readonly string $area,
        private readonly bool $enabled,
        private readonly string $selector = '',
        ?string $controller = null,
        private readonly string $label = '',
        ?string $event = null,
        array $requests = []
    ) {
        if ($controller !== null && $controller !== '') {
            $requests[] = Request::parse('controller:' . $controller);
        }
        if ($event !== null && $event !== '') {
            $requests[] = Request::parse('event:' . $event);
        }
        $this->requests = array_values($requests);
    }

    public static function isValidId(string $id): bool
    {
        return preg_match(self::ID_PATTERN, $id) === 1;
    }

    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Name shown in the admin forms list.
     */
    public function getLabel(): string
    {
        return $this->label !== '' ? $this->label : $this->id;
    }

    public function getArea(): string
    {
        return $this->area;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * CSS selector used by the client runtime to locate the form.
     *
     * Falls back to a `data-uc-form` attribute matching the form id so a merchant can opt in
     * from markup they control without configuring a selector.
     */
    public function getSelector(): string
    {
        return $this->selector !== '' ? $this->selector : \sprintf('[data-uc-form="%s"]', $this->id);
    }

    /**
     * The requests the server requires this form's token on. None: the form is only checked through its signed
     * marker, which a bot can leave out.
     *
     * @return Request[]
     */
    public function getRequests(): array
    {
        return $this->requests;
    }

    /**
     * The first controller action class that must carry a valid token, or null.
     */
    public function getController(): ?string
    {
        return $this->firstOfType(Request::TYPE_CONTROLLER);
    }

    /**
     * The event the form's token is checked on instead of predispatch, or null. The admin login is checked on
     * admin_user_authenticate_before, which Magento dispatches for a login posted to any admin URL.
     */
    public function getEvent(): ?string
    {
        return $this->firstOfType(Request::TYPE_EVENT);
    }

    private function firstOfType(string $type): ?string
    {
        foreach ($this->requests as $request) {
            if ($request->getType() === $type) {
                return $request->getValue();
            }
        }

        return null;
    }
}
