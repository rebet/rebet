<?php

declare(strict_types=1);

namespace Rebet\Tests\Event;

use Override;
use Rebet\Auth\AuthUser;
use Rebet\Auth\Event\Authentication;
use Rebet\Auth\Event\Signined;
use Rebet\Auth\Event\SigninFailed;
use Rebet\Auth\Event\Signouted;
use Rebet\Event\Event;
use Rebet\Http\Request;
use Rebet\Tests\RebetTestCase;
use Rebet\Tools\Config\Config;

class EventTest extends RebetTestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        Config::application([
            Event::class => [
                'listeners' => [
                    EventTest_EchoSignined::class,
                    EventTest_EchoSignouted::class,
                    EventTest_EchoAuthentication::class,
                    function (Signined $event): void { echo '4'; },
                    function ($event): void { echo '5'; },
                    function (string $event): void { echo "6-{$event}"; },
                    [EventTest_EchoSigninFailed::class, 'A'],
                    [EventTest_EchoSigninFailed::class, 'B'],
                ],
            ],
        ]);
    }

    public function test_listenAndClear(): void
    {
        $this->assertStdoutEquals('6-a', function (): void { Event::dispatch('a'); });
        $this->assertStdoutEquals('', function (): void { Event::dispatch(1); });

        Event::listen(function (int $event): void { echo $event; });
        $this->assertStdoutEquals('6-a', function (): void { Event::dispatch('a'); });
        $this->assertStdoutEquals('1', function (): void { Event::dispatch(1); });

        Event::reset();
        $this->assertStdoutEquals('', function (): void { Event::dispatch('a'); });
        $this->assertStdoutEquals('', function (): void { Event::dispatch(1); });
    }

    public function test_dispatch_withoutListeners(): void
    {
        Event::reset();
        Config::runtime([Event::class => ['listeners=' => []]]);
        $this->assertStdoutEquals('', function (): void { Event::dispatch('a'); });
    }

    public function test_dispatch_invokableListener(): void
    {
        // The callable object that is not a closure is invoked as it is (the handle() method is prior to __invoke())
        Event::listen([new EventTest_Invokable(), new EventTest_InvokableWithHandle()]);
        $this->assertStdoutEquals('6-ainvoke:a handle:a ', function (): void { Event::dispatch('a'); });
    }

    public function test_listen_delegatorArgs(): void
    {
        Config::application(['EventTestShared' => ['text' => 'C']]);

        // The DotAccessDelegator in the definition is resolved even if the listener is added after the compile
        $this->assertStdoutEquals('3AB', function (): void { Event::dispatch(new SigninFailed(Request::create('/'))); });
        Event::listen([[EventTest_EchoSigninFailed::class, Config::refer('EventTestShared', 'text')]]);
        $this->assertStdoutEquals('3ABC', function (): void { Event::dispatch(new SigninFailed(Request::create('/'))); });

        // And it is resolved in the recompile too
        Event::reset();
        Event::listen([[EventTest_EchoSigninFailed::class, Config::refer('EventTestShared', 'text')]]);
        $this->assertStdoutEquals('C', function (): void { Event::dispatch(new SigninFailed(Request::create('/'))); });
    }

    public function test_dispatch(): void
    {
        $this->assertStdoutEquals(
            '143',
            function (): void {
                Event::dispatch(new Signined(Request::create('/'), AuthUser::guest(), false));
            },
        );
        $this->assertStdoutEquals(
            '23',
            function (): void {
                Event::dispatch(new Signouted(Request::create('/'), AuthUser::guest()));
            },
        );
        $this->assertStdoutEquals(
            '6-test',
            function (): void {
                Event::dispatch('test');
            },
        );
        $this->assertStdoutEquals(
            '3AB',
            function (): void {
                Event::dispatch(new SigninFailed(Request::create('/')));
            },
        );
    }
}

class EventTest_EchoSignined
{
    public function handle(Signined $event): void
    {
        echo '1';
    }
}

class EventTest_EchoSignouted
{
    public function handle(Signouted $event): void
    {
        echo '2';
    }
}

class EventTest_EchoAuthentication
{
    public function handle(Authentication $event): void
    {
        echo '3';
    }
}

class EventTest_EchoSigninFailed
{
    private $text;

    public function __construct($text)
    {
        $this->text = $text;
    }

    public function handle(SigninFailed $event): void
    {
        echo $this->text;
    }
}

class EventTest_Invokable
{
    public function __invoke(string $event): void
    {
        echo "invoke:{$event} ";
    }
}

class EventTest_InvokableWithHandle
{
    public function __invoke(string $event): void
    {
        echo "invoke-with-handle:{$event} ";
    }

    public function handle(string $event): void
    {
        echo "handle:{$event} ";
    }
}
