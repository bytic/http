<?php

namespace Nip\Http\Kernel\Event;

use Symfony\Component\HttpKernel\Event\ResponseEvent as SymfonyResponseEvent;

class_alias(SymfonyResponseEvent::class, ResponseEvent::class);

if (false) {
    /**
     * Another name for Symfony's event, so that the same listeners work with ByTIC and with Symfony bundles.
     *
     * @see SymfonyResponseEvent
     */
    class ResponseEvent extends SymfonyResponseEvent
    {
    }
}
