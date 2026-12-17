<?php

namespace Nip\Http\Tests\Utility;

use Nip\Http\Request\PsrRequest;
use Nip\Http\Utility\Request;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

class RequestTest extends TestCase
{
    public function testEnsureSymfonyUnwrapsPsrRequest(): void
    {
        $request = new PsrRequest(new SymfonyRequest());

        self::assertSame($request->getSymfonyRequest(), Request::ensureSymfony($request));
    }

    public function testEnsureSymfonyPreservesSymfonyRequest(): void
    {
        $request = new SymfonyRequest();

        self::assertSame($request, Request::ensureSymfony($request));
    }
}
