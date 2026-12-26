<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Wayfinder reads route key types from the database schema. Building that
 * schema from the migrations, in memory, gives the same types on every machine
 * without needing (or touching) the configured database.
 */
class GenerateWayfinderCommand extends Command
{
    private const CONNECTION = 'wayfinder';

    /**
     * The options mirror wayfinder:generate, which the Vite plugin expects.
     *
     * @var string
     */
    protected $signature = 'wayfinder:generate-isolated {--path=} {--skip-actions} {--skip-routes} {--with-form}';

    /**
     * @var string
     */
    protected $description = 'Generate Wayfinder helpers from the migrations without using the configured database';

    public function handle(): int
    {
        $options = array_filter([
            '--path' => $this->option('path'),
            '--skip-actions' => $this->option('skip-actions'),
            '--skip-routes' => $this->option('skip-routes'),
            '--with-form' => $this->option('with-form'),
        ]);

        if (! extension_loaded('pdo_sqlite')) {
            $this->warn('The pdo_sqlite PHP extension is missing, so types come from the configured database instead.');

            return $this->call('wayfinder:generate', $options);
        }

        $original = config()->array('database');

        // Set at runtime, so cached config, DB_CONNECTION and DB_URL cannot
        // interfere. No other connection stays defined: a migration that names
        // one fails here instead of reaching a real database.
        config([
            'database.default' => self::CONNECTION,
            'database.connections' => [
                self::CONNECTION => [
                    'driver' => 'sqlite',
                    'database' => ':memory:',
                    'prefix' => '',
                    'foreign_key_constraints' => true,
                ],
            ],
        ]);

        try {
            // --force only skips the production prompt; the database is in memory.
            $status = $this->callSilently('migrate', ['--force' => true]);

            if ($status !== self::SUCCESS) {
                $this->error('The migrations could not be run on an in-memory SQLite database.');

                return $status;
            }

            return $this->call('wayfinder:generate', $options);
        } finally {
            app('db')->purge(self::CONNECTION);
            config(['database' => $original]);
        }
    }
}
