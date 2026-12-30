<?php

namespace Nip\Http\Response;

use Nyholm\Psr7\Response as PsrResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Symfony\Component\HttpFoundation\Response;
use WeakMap;

/**
 * Passes Symfony responses through PSR-15 middleware and gets the same object back, with the
 * changes made by the middleware. Files and streamed responses are not read into memory.
 */
class PsrResponseBridge
{
    /**
     * PSR responses are copied when they change, but the copies share the body.
     *
     * @var WeakMap<StreamInterface, array{Response, int, array<string, string[]>}>
     */
    private WeakMap $responses;

    public function __construct()
    {
        $this->responses = new WeakMap();
    }

    public function toPsr(Response $response): ResponseInterface
    {
        if ($response instanceof ResponseInterface) {
            return $response;
        }

        $psrResponse = new PsrResponse(
            $response->getStatusCode(),
            $response->headers->all(),
            // Files and streamed responses have no content
            (string) $response->getContent(),
            $response->getProtocolVersion()
        );
        $this->responses[$psrResponse->getBody()] = [
            $response,
            $psrResponse->getStatusCode(),
            $psrResponse->getHeaders(),
        ];

        return $psrResponse;
    }

    /**
     * The Symfony response behind the given one, or null if it was not made by toPsr()
     * or if a middleware replaced the body.
     */
    public function toSymfony(ResponseInterface $psrResponse): ?Response
    {
        if (!isset($this->responses[$psrResponse->getBody()])) {
            return null;
        }

        [$response, $status, $headers] = $this->responses[$psrResponse->getBody()];
        if ($psrResponse->getStatusCode() !== $status) {
            $response->setStatusCode($psrResponse->getStatusCode(), $psrResponse->getReasonPhrase() ?: null);
        }
        foreach (array_keys($headers) as $name) {
            if (!$psrResponse->hasHeader($name)) {
                $response->headers->remove($name);
            }
        }
        foreach ($psrResponse->getHeaders() as $name => $values) {
            if ($values !== ($headers[$name] ?? null)) {
                $response->headers->set($name, $values);
            }
        }

        return $response;
    }
}
