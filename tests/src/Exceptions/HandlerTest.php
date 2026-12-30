<?php

namespace Nip\Http\Tests\Exceptions;

use Nip\Config\Config;
use Nip\Container\Container;
use Nip\Http\Tests\AbstractTest;
use Nip\Http\Exceptions\Handler;
use Nip\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;

/**
 * Class HandlerTest
 * @package Nip\Http\Tests\Exceptions
 */
class HandlerTest extends AbstractTest
{
    /**
     * @dataProvider dataIsDebug
     */
    #[DataProvider('dataIsDebug')]
    public function testIsDebug($value, $debug)
    {
        $container = new Container();
        Container::setInstance($container);
        \Nip\Container\Utility\Container::container(true);

        $config = new Config(['app' => ['debug' => $value]]);
        $container->set('config', $config);

        $handler = new Handler($container);
        self::assertSame($debug, $handler->isDebug());
    }

    public function testJsonResponse(): void
    {
        $response = $this->renderException(new AccessDeniedHttpException('no/access'));

        self::assertInstanceOf(JsonResponse::class, $response);
        self::assertSame(403, $response->getStatusCode());
        self::assertSame(['message' => 'no/access'], json_decode($response->getContent(), true));
        self::assertStringContainsString('no/access', $response->getContent());
    }

    public function testJsonResponseHidesServerErrors(): void
    {
        $response = $this->renderException(new \RuntimeException('secret'));

        self::assertSame(500, $response->getStatusCode());
        self::assertSame(['message' => 'Server Error'], json_decode($response->getContent(), true));
    }

    public function testUnknownRouteIsNotFound(): void
    {
        $exception = new ResourceNotFoundException('No routes found');

        self::assertSame(404, $this->renderException($exception)->getStatusCode());
        self::assertSame(404, $this->renderException($exception, 'text/html')->getStatusCode());
    }

    public function testWrongMethodIsNotAllowed(): void
    {
        $response = $this->renderException(new MethodNotAllowedException(['GET', 'HEAD']));

        self::assertSame(405, $response->getStatusCode());
        self::assertSame('GET, HEAD', $response->headers->get('Allow'));
    }

    public function testDebugPageContainsOnlyHtml(): void
    {
        $response = $this->renderException(new \RuntimeException('oops'), 'text/html', true);

        self::assertSame(500, $response->getStatusCode());
        self::assertStringStartsWith('<!DOCTYPE', ltrim($response->getContent()));
    }

    private function renderException(
        \Throwable $exception,
        string $accept = 'application/json',
        bool $debug = false
    ) {
        $container = new Container();
        Container::setInstance($container);
        \Nip\Container\Utility\Container::container(true);
        $container->set('config', new Config(['app' => ['debug' => $debug]]));

        $request = Request::create('/', 'GET', [], [], [], ['HTTP_ACCEPT' => $accept]);

        return (new Handler($container))->render($request, $exception);
    }

    /**
     * @return array
     */
    public static function dataIsDebug(): array
    {
        return [
            ['', false],
            ['false', false],
            [false, false],
            [0, false],
            [1, true],
            ['true', true],
            [true, true],
        ];
    }
}
