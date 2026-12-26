<?php

namespace App\Demo;

use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter as RateLimiterFacade;
use Illuminate\Support\Facades\Schema;

/**
 * One visitor's private copy of the demo: a SQLite file copied from a template,
 * and a cache folder. Nothing one visitor does can be seen by another, and
 * deleting the folder is all it takes to reset.
 */
class DemoWorkspace
{
    private ?string $current = null;

    /** The id of the copy this request is using, if any. */
    public function current(): ?string
    {
        return $this->current;
    }

    public function exists(string $id): bool
    {
        return self::isId($id) && is_file($this->path($id).'/database.sqlite');
    }

    /** Make a new copy and switch to it. */
    public function create(): string
    {
        $this->sweep();
        $this->freshen();

        $id = bin2hex(random_bytes(20));
        File::ensureDirectoryExists($this->path($id).'/cache');
        File::copy(self::template(), $this->path($id).'/database.sqlite');
        $this->use($id);

        return $id;
    }

    /** Send this request's queries, cache and rate limits to the visitor's own copy. */
    public function use(string $id): void
    {
        touch($this->path($id).'/used');

        config([
            'database.connections.demo' => self::connection($this->path($id).'/database.sqlite'),
            'cache.stores.file.path' => $this->path($id).'/cache',
            'cache.stores.file.lock_path' => $this->path($id).'/cache',
        ]);
        DB::purge('demo');
        Cache::forgetDriver('file');
        // Everyone's demo organizer has the same user id, so limits can't be shared.
        app()->forgetInstance(RateLimiter::class);
        RateLimiterFacade::clearResolvedInstance(RateLimiter::class);

        $this->current = $id;
    }

    /** What visitors without a copy see: the template, which they can't change. */
    public function useTemplate(): void
    {
        $this->current = null;
        $this->freshen();
        config(['database.connections.demo' => self::connection()]);
        DB::purge('demo');
        DB::connection('demo')->statement('pragma query_only = on');
    }

    public function delete(string $id): void
    {
        if ($this->current === $id) {
            DB::purge('demo');
            $this->current = null;
        }

        if (self::isId($id)) {
            File::deleteDirectory($this->path($id));
        }
    }

    /** Delete copies that were left behind, and the oldest ones when there are too many. */
    public function sweep(): void
    {
        $lastUsed = [];

        foreach (glob(self::root().'/visitors/*', GLOB_ONLYDIR) ?: [] as $directory) {
            $marker = $directory.'/used';
            $lastUsed[basename($directory)] = (int) @filemtime(is_file($marker) ? $marker : $directory);
        }

        asort($lastUsed);
        $expired = time() - config()->integer('demo.idle_minutes') * 60;
        $excess = count($lastUsed) - config()->integer('demo.max_visitors') + 1;

        foreach ($lastUsed as $id => $time) {
            if ($time < $expired || $excess > 0) {
                $this->delete((string) $id);
                $excess--;
            }
        }
    }

    /** Limits on starting demos. Kept outside the copies, or a new copy would clear them. */
    public static function limiter(): RateLimiter
    {
        return new RateLimiter(Cache::build(['driver' => 'file', 'path' => self::root().'/limits']));
    }

    /** Move every date in the template forward by its age in whole days, so upcoming events stay upcoming. */
    private function freshen(): void
    {
        $made = (int) @file_get_contents(self::root().'/template.made');
        $days = intdiv(time() - $made, 86400);

        if ($made === 0 || $days < 1) {
            return;
        }

        $lock = fopen(self::root().'/template.lock', 'c');

        // Someone else is already doing it. Yesterday's template is fine for now.
        if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
            return;
        }

        try {
            $next = self::root().'/template.next';
            File::copy(self::template(), $next);
            config(['database.connections.demo_next' => self::connection($next, wal: false)]);
            $this->shiftDates('demo_next', $days);
            DB::purge('demo_next');

            // Renaming is atomic, so nobody ever copies a half-written template. Windows
            // refuses while someone is reading the old one; the next visitor tries again.
            if (@rename($next, self::template())) {
                File::put(self::root().'/template.made', (string) ($made + $days * 86400));
            }
        } finally {
            config(['database.connections.demo_next' => null]);
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function shiftDates(string $connection, int $days): void
    {
        $schema = Schema::connection($connection);

        DB::connection($connection)->transaction(function () use ($connection, $schema, $days) {
            foreach ($schema->getTables() as $table) {
                $dates = array_filter($schema->getColumns($table['name']), fn (array $column) => $column['type_name'] === 'datetime');

                foreach ($dates as $column) {
                    DB::connection($connection)->update(
                        sprintf('update "%s" set "%s" = datetime("%s", ?) where "%s" is not null', $table['name'], $column['name'], $column['name'], $column['name']),
                        ["+{$days} days"],
                    );
                }
            }
        });
    }

    /** Build the template with this callback, and only replace the old one when it worked. */
    public function buildTemplate(callable $build): void
    {
        File::ensureDirectoryExists(self::root().'/visitors');
        $next = self::root().'/template.new';
        File::delete($next);
        touch($next);

        config(['database.connections.demo' => self::connection($next, wal: false)]);
        DB::purge('demo');

        try {
            $build();
        } finally {
            config(['database.connections.demo' => self::connection()]);
            DB::purge('demo');
        }

        rename($next, self::template());
        File::put(self::root().'/template.made', (string) time());
    }

    /** @return array<string, mixed> */
    public static function connection(?string $database = null, bool $wal = true): array
    {
        return [
            'driver' => 'sqlite',
            'database' => $database ?? self::template(),
            'prefix' => '',
            'foreign_key_constraints' => true,
            'busy_timeout' => 5000,
            // The template is copied as one file, so it can't have changes waiting in a second one.
            'journal_mode' => $database !== null && $wal ? 'wal' : null,
            'synchronous' => 'normal',
            // Take the write lock at the start, so two tabs wait for each other instead of failing.
            'transaction_mode' => 'IMMEDIATE',
        ];
    }

    public static function root(): string
    {
        return config()->string('demo.path');
    }

    public static function template(): string
    {
        return self::root().'/template.sqlite';
    }

    private function path(string $id): string
    {
        return self::root().'/visitors/'.$id;
    }

    /** Ids become folder names, so nothing else is accepted. */
    private static function isId(string $id): bool
    {
        return preg_match('/^[0-9a-f]{40}$/', $id) === 1;
    }
}
