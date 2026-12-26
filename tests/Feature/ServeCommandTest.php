<?php

namespace Tests\Feature;

use App\Console\Commands\ServeCommand;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ServeCommandTest extends TestCase
{
    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();

        // The space checks that the path survives PHP's own option parsing.
        $this->storage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'serve test '.uniqid();
        $this->app->useStoragePath($this->storage);
    }

    protected function tearDown(): void
    {
        $this->app['files']->deleteDirectory($this->storage);

        parent::tearDown();
    }

    public function test_serve_starts_php_with_a_persistent_opcache(): void
    {
        $command = $this->app->make(Kernel::class)->all()['serve'];
        $this->assertInstanceOf(ServeCommand::class, $command);

        $arguments = (function () {
            $this->input = new ArrayInput(['--port' => '8123'], $this->getDefinition());

            return $this->serverCommand();
        })->call($command);

        $this->assertContains('127.0.0.1:8123', $arguments);

        // Run the same PHP options with a script in place of the web server.
        $beforeServer = array_slice($arguments, 0, (int) array_search('-S', $arguments, true));
        $options = array_slice($beforeServer, max(array_keys($beforeServer, $arguments[0], true)));
        $process = new Process([...$options, '-r', 'echo ini_get("opcache.enable_cli"), "|", ini_get("opcache.file_cache");']);
        $process->mustRun();

        $this->assertSame('1|'.$this->app->storagePath('framework/cache/opcache'), $process->getOutput());
    }
}
