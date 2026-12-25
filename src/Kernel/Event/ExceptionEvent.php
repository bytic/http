<?php

namespace Nip\Http\Kernel\Event;

use Symfony\Component\HttpKernel\Event\ExceptionEvent as SymfonyExceptionEvent;

class_alias(SymfonyExceptionEvent::class, ExceptionEvent::class);

if (false) {
    /**
     * Another name for Symfony's event, so that the same listeners work with ByTIC and with Symfony bundles.
     *
     * @see SymfonyExceptionEvent
     */
    class ExceptionEvent extends SymfonyExceptionEvent
    {
    }
}
