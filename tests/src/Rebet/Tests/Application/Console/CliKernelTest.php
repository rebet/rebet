<?php

declare(strict_types=1);

namespace Rebet\Tests\Application\Console;

use Override;
use Rebet\Application\App;
use Rebet\Application\Bootstrap\Bootstrapper;
use Rebet\Application\Console\Assistant;
use Rebet\Application\Console\CliExceptionHandler;
use Rebet\Application\Console\CliKernel;
use Rebet\Application\Kernel;
use Rebet\Log\Log;
use Rebet\Tests\RebetTestCase;
use Rebet\Tools\Reflection\Reflector;
use Rebet\Tools\Template\Letterpress;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

class CliKernelTest extends RebetTestCase
{
    /** @var CliKernel */
    protected $kernel;

    /** @var BufferedOutput */
    protected $output;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        // Avoid Symfony\Component\Console\Terminal shelling out to `stty` for terminal dimensions
        // (there's no real tty in the test environment).
        putenv('COLUMNS=80');
        putenv('LINES=24');
        // The global test bootstrap (RebetTestCase::setUp()) already bootstrapped an AppWebKernel,
        // so re-registering process-wide singletons (like Letterpress tags) must be reset first.
        Letterpress::reset();
        $this->output = new BufferedOutput();
        $this->kernel = new CliKernel(App::structure(), 'cli', $this->output);
        $this->kernel->bootstrap();
        // Symfony\Component\Console\Application::run() calls exit() by default after running a
        // command, which would kill the whole PHPUnit process; disable that for testing.
        $this->kernel->assistant()->setAutoExit(false);
    }

    #[Override]
    protected function tearDown(): void
    {
        // bootstrap() -> HandleExceptions pushes another error/exception handler onto the global
        // stack on top of the one from the ambient AppWebKernel bootstrap; pop this test's layer
        // before the parent tearDown() pops that ambient one.
        restore_error_handler();
        restore_exception_handler();
        parent::tearDown();
    }

    public function test___construct(): void
    {
        $kernel = new CliKernel(App::structure());
        $this->assertInstanceOf(CliKernel::class, $kernel);
        $this->assertSame('cli', $kernel->channel());

        $kernel = new CliKernel(App::structure(), 'other');
        $this->assertSame('other', $kernel->channel());
    }

    public function test_structure(): void
    {
        $this->assertSame(App::structure(), $this->kernel->structure());
    }

    public function test_channel(): void
    {
        $this->assertSame('cli', $this->kernel->channel());
    }

    public function test_bootstrap(): void
    {
        $kernel = new CliKernel(App::structure(), 'cli', new BufferedOutput());
        Letterpress::reset();
        $kernel->bootstrap();
        $this->assertInstanceOf(Assistant::class, $kernel->assistant());
        restore_error_handler();
        restore_exception_handler();
    }

    public function test_bootstrappers(): void
    {
        // The default bootstrappers are used when the bootstrappers are not given
        $kernel = new CliKernel(App::structure(), 'cli', new BufferedOutput());
        $this->assertSame(Reflector::invoke(CliKernel::class, 'defaultBootstrappers', [], true), Reflector::invoke($kernel, 'bootstrappers', [], true));

        // The given bootstrappers are used instead of the default, and each bootstrapper is instantiated just before it bootstraps
        $ran          = new \ArrayObject();
        $bootstrapper = new class ($ran) implements Bootstrapper {
            public function __construct(private \ArrayObject $ran) {}

            #[Override]
            public function bootstrap(Kernel $kernel): void
            {
                $this->ran[] = 'first';
            }
        };
        $kernel = new CliKernel(App::structure(), 'cli', new BufferedOutput(), [
            $bootstrapper,
            function () use ($ran) {
                $ran[] = 'second is instantiated after first bootstrapped';
                return new class implements Bootstrapper {
                    #[Override]
                    public function bootstrap(Kernel $kernel): void {}
                };
            },
        ]);
        $kernel->bootstrap();
        $this->assertSame(['first', 'second is instantiated after first bootstrapped'], $ran->getArrayCopy());
    }

    public function test_assistant(): void
    {
        $assistant = $this->kernel->assistant();
        $this->assertInstanceOf(Assistant::class, $assistant);
        $this->assertTrue($assistant->has('env'));
    }

    public function test_handle(): void
    {
        $status = $this->kernel->handle(new ArrayInput(['command' => 'env']));
        $this->assertSame(0, $status);
        $this->assertStringContainsString('Current application environment:', $this->output->fetch());
    }

    public function test_call(): void
    {
        $status = $this->kernel->call('env');
        $this->assertSame(0, $status);
        $this->assertStringContainsString('Current application environment:', $this->output->fetch());
    }

    public function test_terminate(): void
    {
        $this->kernel->handle(new ArrayInput(['command' => 'env']));
        $this->kernel->terminate();
        $this->assertTrue(true); // No exception raised.
    }

    public function test_fallback(): void
    {
        $code = $this->kernel->fallback(new \Exception('Kernel fallback test'));
        $this->assertSame(1, $code);
        $console = $this->output->fetch();
        $this->assertStringContainsString('Console Unhandled Exception Occurred', $console);
        $this->assertStringContainsString('Kernel fallback test', $console);
    }

    public function test_report(): void
    {
        $this->kernel->report(new \Exception('Kernel report test'));
        $driver = Log::channel()->driver();
        $this->assertTrue($driver->hasErrorRecords());
        $this->assertStringContainsString('Console unhandled exception occurred.', $driver->formatted());
    }

    public function test_exceptionHandler(): void
    {
        $handler = $this->kernel->exceptionHandler();
        $this->assertInstanceOf(CliExceptionHandler::class, $handler);

        // The handler must share the kernel's own output instance (not create its own ConsoleOutput).
        $handler->handle(null, new \Exception('exceptionHandler output test'));
        $this->assertStringContainsString('exceptionHandler output test', $this->output->fetch());
    }
}
