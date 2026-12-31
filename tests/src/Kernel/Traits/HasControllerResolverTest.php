<?php

namespace Nip\Http\Tests\Kernel\Traits;

use Nip\Http\Kernel\Traits\HasControllerResolver;
use Nip\Http\Tests\AbstractTest;
use Nip\Http\Tests\Fixtures\RecordValueResolver;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Symfony\Component\HttpFoundation\Request;

class HasControllerResolverTest extends AbstractTest
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testRecordsAreResolvedBesideTheOtherArguments(): void
    {
        class_alias(RecordValueResolver::class, 'Nip\Records\Symfony\HttpKernel\RecordValueResolver');
        $kernel = new class {
            use HasControllerResolver;

            private function getServiceOf(string $id, string $type): ?object
            {
                return null;
            }
        };
        $request = Request::create('/posts/5');
        $request->attributes->set('id', '5');

        // The name of the argument is also a route parameter, so the record has to come first
        $record = $kernel->getArgumentResolver()->getArguments($request, function (\stdClass $id) {
        });
        self::assertEquals([(object) ['id' => '5']], $record);

        $others = $kernel->getArgumentResolver()->getArguments($request, function (Request $request, $id, $page = 1) {
        });
        self::assertSame([$request, '5', 1], $others);
    }
}
