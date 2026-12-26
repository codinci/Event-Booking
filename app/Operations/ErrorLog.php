<?php

namespace App\Operations;

use App\Demo\DemoMode;
use App\Models\ErrorReport;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Context;
use Throwable;

/**
 * One place to see what is going wrong. The same error is stored once with a
 * count, so a problem in a busy loop can't fill the table.
 */
class ErrorLog
{
    public static function record(Throwable $exception): void
    {
        // Demo visitors have separate databases, so nobody would ever see it there.
        if (DemoMode::active()) {
            return;
        }

        try {
            $place = self::place($exception);
            $error = ErrorReport::createOrFirst(['fingerprint' => hash('sha256', $exception::class.'|'.$place)], [
                'type' => mb_substr($exception::class, 0, 255),
                'message' => mb_substr(self::message($exception), 0, 1000),
                'place' => mb_substr($place, 0, 255),
                'occurrences' => 0,
                'first_seen_at' => now(),
                'last_seen_at' => now(),
            ]);
            ErrorReport::whereKey($error->id)->increment('occurrences', 1, [
                'message' => mb_substr(self::message($exception), 0, 1000),
                'last_seen_at' => now(),
                'last_request_id' => Context::get('request_id'),
                // It came back.
                'resolved_at' => null,
            ]);
        } catch (Throwable) {
            // Often the database is what broke. The log file still has the error.
        }
    }

    /** The message without personal data. Query errors lose their values and keep the SQL. */
    public static function message(Throwable $exception): string
    {
        return Redactor::text($exception instanceof QueryException
            ? preg_replace("/'[^']*'/", '?', (string) $exception->getPrevious()?->getMessage()).' (SQL: '.$exception->getSql().')'
            : $exception->getMessage());
    }

    /** @return array<string, mixed> */
    public static function describe(Throwable $exception): array
    {
        $trace = [];

        // Arguments are left out: they are where names, phones and tokens would be.
        foreach (array_slice($exception->getTrace(), 0, 20) as $frame) {
            $trace[] = self::relative($frame['file'] ?? '[internal]').':'.($frame['line'] ?? 0).' '.($frame['class'] ?? '').($frame['type'] ?? '').$frame['function'];
        }

        return [
            'class' => $exception::class,
            'message' => self::message($exception),
            'at' => self::relative($exception->getFile()).':'.$exception->getLine(),
            'trace' => $trace,
            'previous' => $exception->getPrevious() ? $exception->getPrevious()::class : null,
        ];
    }

    /** The first line in this application, not wherever the framework noticed. */
    private static function place(Throwable $exception): string
    {
        $frames = [['file' => $exception->getFile(), 'line' => $exception->getLine()], ...$exception->getTrace()];

        foreach ($frames as $frame) {
            $file = self::relative($frame['file'] ?? '');

            if ($file !== '' && ! str_starts_with($file, 'vendor/') && ! str_starts_with($file, '[')) {
                return $file.':'.($frame['line'] ?? 0);
            }
        }

        return self::relative($exception->getFile()).':'.$exception->getLine();
    }

    private static function relative(string $file): string
    {
        $file = str_replace('\\', '/', $file);
        $base = str_replace('\\', '/', base_path()).'/';

        return str_starts_with($file, $base) ? substr($file, strlen($base)) : $file;
    }
}
