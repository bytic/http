<?php

namespace Nip\Http\Kernel\Event;

use Symfony\Component\HttpKernel\Event\FinishRequestEvent as SymfonyFinishRequestEvent;

class_alias(SymfonyFinishRequestEvent::class, FinishRequestEvent::class);

if (false) {
    /**
     * Another name for Symfony's event, so that the same listeners work with ByTIC and with Symfony bundles.
     *
     * @see SymfonyFinishRequestEvent
     */
    class FinishRequestEvent extends SymfonyFinishRequestEvent
    {
    }
}
