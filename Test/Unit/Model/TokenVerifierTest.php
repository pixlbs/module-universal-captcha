<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Model;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;
use PixelLabs\UniversalCaptcha\Model\Logger;
use PixelLabs\UniversalCaptcha\Model\ProviderPool;
use PixelLabs\UniversalCaptcha\Model\TokenVerifier;

class TokenVerifierTest extends TestCase
{
    private TokenVerifier $verifier;

    protected function setUp(): void
    {
        $this->verifier = new TokenVerifier(
            $this->createMock(ConfigReader::class),
            $this->createMock(ProviderPool::class),
            $this->createMock(Logger::class),
            $this->createMock(RemoteAddress::class)
        );
    }

    private function request(mixed $field, mixed $header): HttpRequest
    {
        $request = $this->createMock(HttpRequest::class);
        $request->method('getParam')->with('uc_token')->willReturn($field);
        $request->method('getHeader')->with('X-Captcha-Token')->willReturn($header);

        return $request;
    }

    public function testTheFormFieldComesFirst(): void
    {
        self::assertSame('field', $this->verifier->readToken($this->request('field', 'header')));
    }

    public function testTheHeaderServesPostsWithoutAFormBody(): void
    {
        self::assertSame('header', $this->verifier->readToken($this->request(null, 'header')));
        self::assertSame('header', $this->verifier->readToken($this->request(['an', 'array'], 'header')));
    }

    public function testAnUnusableTokenReadsAsMissing(): void
    {
        self::assertNull($this->verifier->readToken($this->request('', false)));
        self::assertNull($this->verifier->readToken($this->request(str_repeat('x', 8193), str_repeat('y', 8193))));
    }
}
