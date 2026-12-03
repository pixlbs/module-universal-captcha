<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Model\Provider;

use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\Config\ConfigReader;
use PixelLabs\UniversalCaptcha\Model\Logger;
use PixelLabs\UniversalCaptcha\Model\Provider\Turnstile;

class TurnstileTest extends TestCase
{
    private Curl&MockObject $curl;
    private Json&MockObject $json;
    private ConfigReader&MockObject $config;
    private Logger&MockObject $logger;
    private Turnstile $provider;

    protected function setUp(): void
    {
        $this->curl = $this->createMock(Curl::class);
        $this->json = $this->createMock(Json::class);
        $this->config = $this->createMock(ConfigReader::class);
        $this->logger = $this->createMock(Logger::class);
        $this->provider = new Turnstile($this->curl, $this->json, $this->config, $this->logger);
    }

    public function testItLogsAndRejectsWhenTheProviderIsUnreachable(): void
    {
        $this->config->method('getSecretKey')->willReturn('secret');
        $this->curl->method('post')->willThrowException(new \Exception('Could not resolve host'));

        $this->logger->expects(self::once())->method('error');

        self::assertFalse($this->provider->verify('token', '203.0.113.7', 'shop.test'));
        self::assertSame(
            ['unable to contact the Captcha provider to validate the form.'],
            array_map('strval', $this->provider->getErrorMessages())
        );
        self::assertTrue($this->provider->hasServiceError());
    }

    public function testItRejectsATokenSolvedOnAnotherHostname(): void
    {
        $this->config->method('getSecretKey')->willReturn('secret');
        $this->json->method('unserialize')->willReturn(['success' => true, 'hostname' => 'evil.example']);

        self::assertFalse($this->provider->verify('token', '203.0.113.7', 'shop.test'));
        self::assertSame(['hostname-mismatch'], $this->provider->getErrorCodes());
        self::assertFalse($this->provider->hasServiceError());
    }

    public function testItRejectsASuccessWithoutAHostname(): void
    {
        $this->config->method('getSecretKey')->willReturn('secret');
        $this->json->method('unserialize')->willReturn(['success' => true]);

        self::assertFalse($this->provider->verify('token', '203.0.113.7', 'shop.test'));
        self::assertSame(['hostname-mismatch'], $this->provider->getErrorCodes());
    }

    public function testCloudflareTestingKeysSkipTheHostnameCheck(): void
    {
        $this->config->method('getSecretKey')->willReturn('1x0000000000000000000000000000000AA');
        $this->json->method('unserialize')->willReturn([
            'success' => true,
            'hostname' => 'example.com',
            'metadata' => ['result_with_testing_key' => true],
        ]);

        self::assertTrue($this->provider->verify('token', '203.0.113.7', 'shop.test'));
    }

    public function testItForwardsTheRemoteIp(): void
    {
        $this->config->method('getSecretKey')->willReturn('secret');
        $this->json->method('unserialize')->willReturn(['success' => true, 'hostname' => 'shop.test']);

        $this->curl->expects(self::once())->method('post')->with(
            self::anything(),
            ['secret' => 'secret', 'response' => 'token', 'remoteip' => '203.0.113.7']
        );

        self::assertTrue($this->provider->verify('token', '203.0.113.7', 'shop.test'));
    }

    public function testItOmitsAnUnknownRemoteIp(): void
    {
        $this->config->method('getSecretKey')->willReturn('secret');
        $this->json->method('unserialize')->willReturn(['success' => true, 'hostname' => 'shop.test']);

        $this->curl->expects(self::once())->method('post')->with(
            self::anything(),
            ['secret' => 'secret', 'response' => 'token']
        );

        self::assertTrue($this->provider->verify('token', '', 'shop.test'));
    }

    public function testAFailureWithoutErrorCodesIsStillAFailure(): void
    {
        $this->config->method('getSecretKey')->willReturn('secret');
        $this->json->method('unserialize')->willReturn(['success' => false, 'error-codes' => []]);

        self::assertFalse($this->provider->verify('token', '203.0.113.7', 'shop.test'));
        self::assertSame(['x-unavailable'], $this->provider->getErrorCodes());
    }

    public function testErrorsFromAPreviousVerifyDoNotLeakIntoTheNext(): void
    {
        $this->config->method('getSecretKey')->willReturn('secret');
        $this->json->method('unserialize')->willReturnOnConsecutiveCalls(
            ['success' => false, 'error-codes' => ['invalid-input-response']],
            ['success' => true, 'hostname' => 'shop.test']
        );

        self::assertFalse($this->provider->verify('token', '203.0.113.7', 'shop.test'));
        self::assertTrue($this->provider->verify('token', '203.0.113.7', 'shop.test'));
        self::assertSame([], $this->provider->getErrorCodes());
        self::assertFalse($this->provider->hasServiceError());
    }

    public function testAnInvalidVisitorTokenIsNotAServiceError(): void
    {
        $this->config->method('getSecretKey')->willReturn('secret');
        $this->json->method('unserialize')->willReturn([
            'success' => false,
            'error-codes' => ['invalid-input-response'],
        ]);

        self::assertFalse($this->provider->verify('token', '203.0.113.7', 'shop.test'));
        self::assertSame(['invalid-input-response'], $this->provider->getErrorCodes());
        self::assertFalse($this->provider->hasServiceError());
    }

    public function testARejectedSecretIsAServiceError(): void
    {
        $this->config->method('getSecretKey')->willReturn('wrong-secret');
        $this->json->method('unserialize')->willReturn([
            'success' => false,
            'error-codes' => ['invalid-input-secret'],
        ]);

        self::assertFalse($this->provider->verify('token', '203.0.113.7', 'shop.test'));
        self::assertTrue($this->provider->hasServiceError());
    }

    public function testAMissingSecretKeyIsAServiceError(): void
    {
        $this->config->method('getSecretKey')->willReturn('');

        self::assertFalse($this->provider->verify('token', '203.0.113.7', 'shop.test'));
        self::assertTrue($this->provider->hasServiceError());
    }

    public function testItTracesTheSiteverifyResponseWithoutTheSecret(): void
    {
        $this->config->method('getSecretKey')->willReturn('top-secret');
        $this->curl->method('getStatus')->willReturn(200);
        $this->json->method('unserialize')->willReturn(['success' => true, 'hostname' => 'shop.test']);

        $this->logger->expects(self::once())->method('debug')->with(
            'Captcha siteverify response',
            self::callback(static fn (array $context): bool => $context['status'] === 200
                && $context['response'] === ['success' => true, 'hostname' => 'shop.test']
                && !str_contains((string) json_encode($context), 'top-secret'))
        );

        self::assertTrue($this->provider->verify('token', '203.0.113.7', 'shop.test'));
    }

    public function testItLogsAndRejectsAMalformedResponse(): void
    {
        $this->config->method('getSecretKey')->willReturn('secret');
        $this->curl->method('getBody')->willReturn('<html>502 Bad Gateway</html>');
        $this->json->method('unserialize')->willThrowException(new \InvalidArgumentException('Unable to unserialize'));

        $this->logger->expects(self::once())->method('error');

        self::assertFalse($this->provider->verify('token', '203.0.113.7', 'shop.test'));
    }

    public function testItLogsAndRejectsAResponseThatIsNotAnObject(): void
    {
        $this->config->method('getSecretKey')->willReturn('secret');
        $this->curl->method('getBody')->willReturn('"ok"');
        $this->json->method('unserialize')->willReturn('ok');

        $this->logger->expects(self::once())->method('error');

        self::assertFalse($this->provider->verify('token', '203.0.113.7', 'shop.test'));
    }

    public function testItVerifiesWhenTheProviderReportsSuccess(): void
    {
        $this->config->method('getSecretKey')->with('turnstile')->willReturn('secret');
        $this->curl->method('getBody')->willReturn('{"success":true}');
        $this->json->method('unserialize')->willReturn(['success' => true, 'hostname' => 'Shop.Test']);

        self::assertTrue($this->provider->verify('token', '203.0.113.7', 'shop.test'));
    }

    public function testItRejectsAndMapsProviderErrorCodes(): void
    {
        $this->config->method('getSecretKey')->with('turnstile')->willReturn('secret');
        $this->curl->method('getBody')->willReturn('{"success":false}');
        $this->json->method('unserialize')->willReturn([
            'success' => false,
            'error-codes' => ['invalid-input-response'],
        ]);

        self::assertFalse($this->provider->verify('token', '203.0.113.7', 'shop.test'));
        self::assertNotEmpty($this->provider->getErrorMessages());
    }

    public function testItFailsFastWithoutASecretKey(): void
    {
        $this->config->method('getSecretKey')->willReturn('');
        $this->curl->expects(self::never())->method('post');

        self::assertFalse($this->provider->verify('token', '203.0.113.7', 'shop.test'));
    }

    public function testItFailsFastWithoutAToken(): void
    {
        $this->curl->expects(self::never())->method('post');

        self::assertFalse($this->provider->verify(null, '203.0.113.7', 'shop.test'));
    }

    public function testDescriptorDescribesAWidget(): void
    {
        $this->config->method('getSiteKey')->with('turnstile')->willReturn('SITE');

        $descriptor = $this->provider->getClientDescriptor();

        self::assertSame('widget', $descriptor['style']);
        self::assertSame('turnstile', $descriptor['global']);
        self::assertStringContainsString('challenges.cloudflare.com', $descriptor['script']);
        self::assertSame('SITE', $descriptor['render']['sitekey']);
        self::assertContains('https://challenges.cloudflare.com', $this->provider->getCspHosts());
    }
}
