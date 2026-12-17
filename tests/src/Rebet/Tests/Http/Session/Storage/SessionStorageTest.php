<?php

declare(strict_types=1);

namespace Rebet\Tests\Http\Session\Storage;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Rebet\Http\Session\Storage\SessionStorage;
use Rebet\Tests\RebetTestCase;
use Rebet\Tools\Config\Config;
use Rebet\Tools\Exception\LogicException;
use Symfony\Component\HttpFoundation\Session\Storage\Handler\NullSessionHandler;
use Symfony\Component\HttpFoundation\Session\Storage\Proxy\AbstractProxy;
use Symfony\Component\HttpFoundation\Session\Storage\Proxy\SessionHandlerProxy;

class SessionStorageTest extends RebetTestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test___construct(): void
    {
        $this->assertInstanceOf(SessionStorage::class, new SessionStorage());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test___construct_handler(): void
    {
        // The SessionHandlerInterface is accepted
        Config::runtime([SessionStorage::class => ['handler' => NullSessionHandler::class]]);
        $storage = new SessionStorage();
        $this->assertInstanceOf(SessionHandlerProxy::class, $storage->getSaveHandler());
        $this->assertInstanceOf(NullSessionHandler::class, $storage->getSaveHandler()->getHandler());

        // The AbstractProxy is accepted too
        $proxy = new class extends AbstractProxy {};
        Config::runtime([SessionStorage::class => ['handler=' => $proxy]]);
        $this->assertSame($proxy, (new SessionStorage())->getSaveHandler());
        $this->assertSame($proxy, (new SessionStorage([], $proxy))->getSaveHandler());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test___construct_invalidHandler(): void
    {
        Config::runtime([SessionStorage::class => ['handler' => \stdClass::class]]);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Invalid " . SessionStorage::class . ".handler, the instance of " . AbstractProxy::class . "|SessionHandlerInterface is expected but stdClass given.");
        new SessionStorage();
    }
}
