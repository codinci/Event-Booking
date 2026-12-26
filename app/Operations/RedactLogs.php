<?php

namespace App\Operations;

use Illuminate\Log\Logger;
use Monolog\Logger as Monolog;
use Monolog\LogRecord;
use Throwable;

/** A logging "tap": every line that a channel writes goes through the redactor. */
class RedactLogs
{
    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();

        if ($monolog instanceof Monolog) {
            $monolog->pushProcessor(self::clean(...));
        }
    }

    public static function clean(LogRecord $record): LogRecord
    {
        $context = $record->context;
        $exception = $context['exception'] ?? null;

        // The formatter would print the exception's own message, which can hold query
        // values, so keep only the parts that are safe and useful.
        if ($exception instanceof Throwable) {
            $context['exception'] = ErrorLog::describe($exception);
        }

        return $record->with(
            message: $exception instanceof Throwable && $record->message === $exception->getMessage()
                ? ErrorLog::message($exception)
                : Redactor::text($record->message),
            context: Redactor::data($context),
            extra: Redactor::data($record->extra),
        );
    }
}
