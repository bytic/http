<?php

namespace Nip\Http\Kernel\Event;

use Symfony\Component\HttpKernel\Event\RequestEvent as SymfonyRequestEvent;

class_alias(SymfonyRequestEvent::class, RequestEvent::class);

if (false) {
    /**
     * Another name for Symfony's event, so that the same listeners work with ByTIC and with Symfony bundles.
     *
     * @see SymfonyRequestEvent
     */
    class RequestEvent extends SymfonyRequestEvent
    {
    }
}
