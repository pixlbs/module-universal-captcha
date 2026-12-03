<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Model\Form;

/**
 * One request a form's token is required on, written in one line as in etc/universal_captcha.xml:
 *
 * - `contact/index/post`: a form post or AJAX action, as `frontName/controller/action`, `*` matching within a part
 *   (`customer/account/*post`). Matched on the dispatched route, whatever URL rewrite led there.
 * - `POST /V1/customers`: a REST route, as in webapi.xml (`:param` placeholders included). SOAP is matched through
 *   the same route's service method.
 * - `graphql:generateCustomerToken`: a GraphQL mutation, by field name.
 * - `event:admin_user_authenticate_before`: an event the token is checked on (the event's observer does it).
 * - `controller:Vendor\Module\Controller\Foo`: a controller action class or a parent of it.
 */
class Request
{
    public const TYPE_PATH = 'path';
    public const TYPE_REST = 'rest';
    public const TYPE_GRAPHQL = 'graphql';
    public const TYPE_EVENT = 'event';
    public const TYPE_CONTROLLER = 'controller';

    private const PATH_PATTERN = '#^[a-z0-9_*-]+/[a-z0-9_*-]+/[a-z0-9_*-]+$#i';
    private const REST_PATTERN = '#^(GET|POST|PUT|DELETE|PATCH) (/V\d+/[A-Za-z0-9_/:.-]+)$#';
    private const NAME_PATTERN = '#^[A-Za-z_][A-Za-z0-9_]*$#';
    private const CLASS_PATTERN = '#^\\\\?[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)+$#';

    private function __construct(
        private readonly string $type,
        private readonly string $value,
        private readonly string $method = ''
    ) {
    }

    /**
     * @throws \InvalidArgumentException When the line is none of the forms above
     */
    public static function parse(string $line): self
    {
        $line = trim($line);
        if (preg_match(self::REST_PATTERN, $line, $rest)) {
            return new self(self::TYPE_REST, rtrim($rest[2], '/'), $rest[1]);
        }
        foreach ([self::TYPE_GRAPHQL, self::TYPE_EVENT, self::TYPE_CONTROLLER] as $type) {
            if (str_starts_with($line, $type . ':')) {
                $value = trim(substr($line, \strlen($type) + 1));
                $pattern = $type === self::TYPE_CONTROLLER ? self::CLASS_PATTERN : self::NAME_PATTERN;
                if (!preg_match($pattern, $value)) {
                    break;
                }

                return new self($type, ltrim($value, '\\'));
            }
        }
        if (preg_match(self::PATH_PATTERN, trim($line, '/'))) {
            return new self(self::TYPE_PATH, strtolower(trim($line, '/')));
        }

        throw new \InvalidArgumentException(\sprintf(
            'Universal captcha: "%s" is not a request. Use a path (contact/index/post), a REST route'
            . ' (POST /V1/customers), graphql:<mutation>, event:<name> or controller:<class>.',
            $line
        ));
    }

    public function getType(): string
    {
        return $this->type;
    }

    /**
     * The path, the REST route, the mutation, the event or the controller class.
     */
    public function getValue(): string
    {
        return $this->value;
    }

    /**
     * The REST route's HTTP method; '' for the other types.
     */
    public function getMethod(): string
    {
        return $this->method;
    }

    public function __toString(): string
    {
        return match ($this->type) {
            self::TYPE_PATH => $this->value,
            self::TYPE_REST => $this->method . ' ' . $this->value,
            default => $this->type . ':' . $this->value,
        };
    }

    /**
     * Whether a dispatched route (`frontName/controller/action`) is this path.
     */
    public function matchesPath(string $route): bool
    {
        return $this->type === self::TYPE_PATH
            && preg_match('#^' . str_replace('\*', '[^/]*', preg_quote($this->value, '#')) . '$#i', $route) === 1;
    }

    /**
     * Whether a matched REST route (its webapi.xml path, with or without the leading slash Magento's router drops)
     * and method are this one.
     */
    public function matchesRest(string $method, string $routePath): bool
    {
        return $this->type === self::TYPE_REST
            && strtoupper($method) === $this->method
            && '/' . trim($routePath, '/') === $this->value;
    }

    public function matchesMutation(string $name): bool
    {
        return $this->type === self::TYPE_GRAPHQL && $name === $this->value;
    }

    public function matchesEvent(string $name): bool
    {
        return $this->type === self::TYPE_EVENT && $name === $this->value;
    }

    public function matchesController(object $action): bool
    {
        return $this->type === self::TYPE_CONTROLLER && is_a($action, $this->value);
    }

    /**
     * How the browser runtime recognises this request in fetch/XHR calls, or null when it can't (events,
     * controllers):
     * - path: a regular expression on the URL path;
     * - rest: the method and a regular expression on the URL path (store code optional, placeholders any segment);
     * - graphql: the mutation name.
     *
     * @return array{type: string, pattern?: string, method?: string, mutation?: string}|null
     */
    public function toClientPattern(): ?array
    {
        return match ($this->type) {
            self::TYPE_PATH => [
                'type' => self::TYPE_PATH,
                'pattern' => '/' . str_replace('\*', '[^/]*', preg_quote($this->value, '/')) . '/?$',
            ],
            self::TYPE_REST => [
                'type' => self::TYPE_REST,
                'method' => $this->method,
                'pattern' => '/rest/(?:[^/]+/)?' . preg_replace(
                    '#\\\\:[A-Za-z0-9_]+#',
                    '[^/]+',
                    preg_quote(ltrim($this->value, '/'), '/')
                ) . '/?$',
            ],
            self::TYPE_GRAPHQL => ['type' => self::TYPE_GRAPHQL, 'mutation' => $this->value],
            default => null,
        };
    }
}
