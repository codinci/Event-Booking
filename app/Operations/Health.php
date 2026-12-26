<?php

namespace App\Operations;

use App\Demo\DemoMode;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Whether each part of the system is working.
 *
 * @phpstan-type Check array{name: string, ok: bool, detail: string}
 */
class Health
{
    public const SCHEDULER = 'operations:scheduler-seen';

    public const WORKER = 'operations:worker-seen';

    /** Both beat once a minute, so this is three missed in a row. */
    private const SILENT_SECONDS = 180;

    private const LONG_QUEUE = 1000;

    /**
     * What a server needs before it should get traffic. Worker and scheduler
     * problems don't count: taking every web server away would only make it worse.
     *
     * @return list<Check>
     */
    public function readiness(): array
    {
        return [
            $this->check('database', function () {
                DB::select('select 1');

                return 'Connected';
            }),
            $this->check('cache', function () {
                Cache::put('operations:probe', 'ok', 10);

                return Cache::get('operations:probe') === 'ok' ? 'Connected' : throw new \RuntimeException('Not storing values');
            }),
        ];
    }

    /** @return list<Check> */
    public function all(): array
    {
        if (DemoMode::active()) {
            return $this->readiness();
        }

        return [
            ...$this->readiness(),
            $this->heartbeat('scheduler', self::SCHEDULER),
            // Without a queue the web server does the work itself, so there is no worker to watch.
            ...(config('queue.default') === 'sync' ? [] : [
                $this->heartbeat('worker', self::WORKER),
                $this->check('queue', function () {
                    $waiting = Queue::size();

                    return $waiting < self::LONG_QUEUE ? "{$waiting} waiting" : throw new \RuntimeException("{$waiting} waiting");
                }),
            ]),
            $this->check('failed jobs', function () {
                $table = config()->string('queue.failed.table', 'failed_jobs');
                $failed = Schema::hasTable($table) ? DB::table($table)->count() : 0;

                return $failed === 0 ? 'None' : throw new \RuntimeException("{$failed} to look at");
            }),
        ];
    }

    /** @param  list<Check>  $checks */
    public static function passes(array $checks): bool
    {
        return ! in_array(false, array_column($checks, 'ok'), true);
    }

    /** @return Check */
    private function heartbeat(string $name, string $key): array
    {
        return $this->check($name, function () use ($key) {
            $seen = Cache::get($key);
            $age = is_numeric($seen) ? max(0, now()->getTimestamp() - (int) $seen) : null;

            return match (true) {
                $age === null => throw new \RuntimeException('Never seen'),
                $age > self::SILENT_SECONDS => throw new \RuntimeException('Last seen '.intdiv($age, 60).' minutes ago'),
                default => "Seen {$age} seconds ago",
            };
        });
    }

    /**
     * @param  Closure(): string  $check
     * @return Check
     */
    private function check(string $name, Closure $check): array
    {
        try {
            return ['name' => $name, 'ok' => true, 'detail' => $check()];
        } catch (\RuntimeException $exception) {
            // Connection errors can name hosts and users, so only our own words are shown.
            return ['name' => $name, 'ok' => false, 'detail' => $exception::class === \RuntimeException::class ? $exception->getMessage() : 'Not reachable'];
        } catch (Throwable) {
            return ['name' => $name, 'ok' => false, 'detail' => 'Not reachable'];
        }
    }
}
