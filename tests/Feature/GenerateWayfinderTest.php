<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GenerateWayfinderTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        // Relative, because Laravel does not accept "C:/" in APP_CONFIG_CACHE.
        $this->directory = 'storage/framework/testing/wayfinder-'.uniqid();
        File::ensureDirectoryExists(base_path($this->directory));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(base_path($this->directory));

        parent::tearDown();
    }

    /**
     * An empty database gives the wrong types, so correct ones prove that the
     * configured database was not used.
     */
    #[DataProvider('configurations')]
    public function test_types_come_from_migrations_and_the_configured_database_is_untouched(bool $cached, bool $url): void
    {
        $database = base_path($this->directory.'/configured.sqlite');
        File::put($database, '');

        $env = [
            'APP_CONFIG_CACHE' => $this->directory.'/config.php',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $url ? 'unused' : $database,
            'DB_URL' => $url ? 'sqlite:///'.str_replace('\\', '/', $database) : '',
        ];
        $config = null;

        if ($cached) {
            $this->artisanProcess(['config:cache'], $env);
            $config = File::get(base_path($env['APP_CONFIG_CACHE']));
        }

        $this->artisanProcess(['wayfinder:generate-isolated', '--with-form', '--path='.$this->directory], $env);

        $routes = File::get(base_path($this->directory.'/routes/events/index.ts'));
        $this->assertStringContainsString('event: number | { id: number }', $routes);
        $this->assertStringContainsString('.form = ', $routes);
        $this->assertSame('', File::get($database));

        if ($config !== null) {
            $this->assertSame($config, File::get(base_path($env['APP_CONFIG_CACHE'])));
        }
    }

    /** @return array<string, array{bool, bool}> */
    public static function configurations(): array
    {
        return [
            'environment' => [false, false],
            'database URL' => [false, true],
            'cached config' => [true, false],
        ];
    }

    /**
     * A separate process, as under Vite, so that config is loaded from scratch.
     *
     * @param  list<string>  $arguments
     * @param  array<string, string>  $env
     */
    private function artisanProcess(array $arguments, array $env): void
    {
        $result = Process::path(base_path())->env($env)->run([PHP_BINARY, 'artisan', ...$arguments]);

        $this->assertTrue($result->successful(), $result->output().$result->errorOutput());
    }
}
