<?php

namespace Nip\Http\Kernel\Event;

use Symfony\Component\HttpKernel\Event\ViewEvent as SymfonyViewEvent;

class_alias(SymfonyViewEvent::class, ViewEvent::class);

if (false) {
    /**
     * Another name for Symfony's event, so that the same listeners work with ByTIC and with Symfony bundles.
     *
     * @see SymfonyViewEvent
     */
    class ViewEvent extends SymfonyViewEvent
    {
    }
}
