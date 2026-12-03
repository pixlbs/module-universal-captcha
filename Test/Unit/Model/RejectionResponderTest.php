<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Test\Unit\Model;

use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\App\Response\RedirectInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Phrase;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PixelLabs\UniversalCaptcha\Model\RejectionResponder;

class RejectionResponderTest extends TestCase
{
    private const MESSAGE = 'Security validation error: the token expired., the token was reused.';

    private ManagerInterface&MockObject $messageManager;
    private RedirectInterface&MockObject $redirect;
    private HttpResponse&MockObject $response;
    private ActionFlag&MockObject $actionFlag;
    private RejectionResponder $responder;

    protected function setUp(): void
    {
        $this->messageManager = $this->createMock(ManagerInterface::class);
        $this->redirect = $this->createMock(RedirectInterface::class);
        $this->response = $this->createMock(HttpResponse::class);
        $this->actionFlag = $this->createMock(ActionFlag::class);
        $this->redirect->method('getRefererUrl')->willReturn('https://shop.test/contact');

        $this->responder = new RejectionResponder(
            $this->messageManager,
            $this->redirect,
            $this->response,
            $this->actionFlag,
            new Json()
        );
    }

    public function testARegularSubmitIsRedirectedBackWithAFlashMessage(): void
    {
        $this->messageManager->expects(self::once())->method('addErrorMessage')->with(self::callback(
            static fn ($message): bool => (string) $message === self::MESSAGE
        ));
        $this->redirect->expects(self::once())->method('redirect')->with($this->response, 'https://shop.test/contact');
        $this->response->expects(self::never())->method('setBody');
        $this->actionFlag->expects(self::once())->method('set')->with('', ActionInterface::FLAG_NO_DISPATCH, true);

        $this->responder->reject($this->request(false, 'text/html,application/xhtml+xml'), $this->reasons());
    }

    /**
     * @dataProvider ajaxRequestProvider
     */
    public function testAnAjaxSubmitGetsA400JsonErrorAndNoRedirect(bool $isAjax, string $accept): void
    {
        $this->messageManager->expects(self::never())->method('addErrorMessage');
        $this->redirect->expects(self::never())->method('redirect');
        $this->response->expects(self::once())->method('setHttpResponseCode')->with(400);
        $this->response->expects(self::once())->method('setHeader')->with('Content-Type', 'application/json', true);
        $this->response->expects(self::once())->method('setBody')->with(
            json_encode(['success' => false, 'message' => self::MESSAGE])
        );
        $this->actionFlag->expects(self::once())->method('set')->with('', ActionInterface::FLAG_NO_DISPATCH, true);

        $this->responder->reject($this->request($isAjax, $accept), $this->reasons());
    }

    /**
     * @return array<string, array{bool, string}>
     */
    public static function ajaxRequestProvider(): array
    {
        return [
            'X-Requested-With' => [true, '*/*'],
            'fetch() asking for JSON' => [false, 'application/json, text/plain, */*'],
        ];
    }

    private function request(bool $isAjax, string $accept): HttpRequest
    {
        $request = $this->createMock(HttpRequest::class);
        $request->method('isAjax')->willReturn($isAjax);
        $request->method('getHeader')->willReturnMap([['Accept', false, $accept]]);

        return $request;
    }

    /**
     * @return Phrase[]
     */
    private function reasons(): array
    {
        return [new Phrase('the token expired.'), new Phrase('the token was reused.')];
    }
}
