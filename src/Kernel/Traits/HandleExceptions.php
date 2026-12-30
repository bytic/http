<?php

namespace Nip\Http\Kernel\Traits;

use Exception;
use Nip\Http\Exceptions\Handler;
use Nip\Http\Response\Response;
use Nip\Request;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Trait HandleExceptions
 * @package Nip\Http\Kernel\Traits
 */
trait HandleExceptions
{
    /**
     * Report the exception to the exception handler.
     *
     * @param Exception $e
     * @return void
     */
    protected function reportException(Throwable $e)
    {
        foreach (['log', 'logger', LoggerInterface::class] as $id) {
            try {
                $logger = app()->has($id) ? app($id) : null;
                if (is_object($logger) && ($id === 'log' || $logger instanceof LoggerInterface)) {
                    $id === 'log'
                        ? $logger->error($e)
                        : $logger->error($e->getMessage(), ['exception' => $e]);

                    return;
                }
            } catch (Throwable) {
                // A broken logger must not hide the exception that it should report
            }
        }

        error_log((string) $e);
    }

    /**
     * @param Request|ServerRequestInterface $request
     * @param Exception $e
     * @return Response|ResponseInterface
     */
    protected function renderException($request, Throwable $e)
    {
        return (new Handler($this->getContainer()))->render($request, $e);
    }

    /**
     * @param Exception $e
     * @param Request|ServerRequestInterface $request
     * @return Response
     */
    protected function handleException($request, Throwable $e)
    {
        $this->reportException($e);

        return $this->renderException($request, $e);
    }
}
