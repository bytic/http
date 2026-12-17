<?php

namespace Nip\Http\Tests;

use Nip\Container\Container;
use Nip\Http\Request\PsrRequest;
use Symfony\Component\HttpFoundation\Request;

class RequestHelperTest extends AbstractTest
{
    public function testUnwrapsCurrentRequest(): void
    {
        $container = new Container();
        Container::setInstance($container);
        \Nip\Container\Utility\Container::container(true);
        $request = new PsrRequest(Request::create('/', 'POST', ['captcha' => 'token']));
        $container->set('request', $request);

        self::assertSame($request->getSymfonyRequest(), symfony_request());
        self::assertSame('token', symfony_request()->request->get('captcha'));
    }

    public function testAcceptsExplicitRequests(): void
    {
        $request = new Request();
        self::assertSame($request, symfony_request($request));
        self::assertSame($request, symfony_request(new PsrRequest($request, false)));
    }
}
