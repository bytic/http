<?php

namespace Nip\Http\Tests\Fixtures;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * Stands in for the resolver of bytic/orm, which this package does not need.
 */
class RecordValueResolver implements ValueResolverInterface
{
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        return $argument->getType() === \stdClass::class
            ? [(object) ['id' => $request->attributes->get('id')]]
            : [];
    }
}
