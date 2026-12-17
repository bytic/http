<?php

namespace Nip\Http\Utility;

use Nip\Http\Request\BaseRequest;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

/**
 *
 */
final class Request
{
    public static function ensureSymfony(BaseRequest|SymfonyRequest $request): SymfonyRequest
    {
        $request = $request instanceof BaseRequest ? $request->getSymfonyRequest() : $request;
        if (!$request instanceof SymfonyRequest) {
            throw new \InvalidArgumentException('Invalid request type');
        }

        return $request;
    }
}
