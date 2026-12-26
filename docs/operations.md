# Operations

How to see whether Gather is working, find out what went wrong, and get the data back. This describes what the code does; no production server exists.

## What has to run

| Process | Command | If it stops |
|---|---|---|
| Web | PHP-FPM behind Nginx, or FrankenPHP | Nobody can use the site |
| Scheduler | `php artisan schedule:work`, exactly one | Unpaid holds keep their tickets, and payments and withdrawals are not settled |
| Queue worker | `php artisan queue:work --tries=3 --timeout=60 --max-time=3600` | Queued work waits |

The Docker Compose file runs all three. The scheduler picks up where it left off after a break: it works from the database, not from memory.

## Is it working?

| Where | What it says | Use it for |
|---|---|---|
| `GET /up` | The app starts | Restarting a stuck container |
| `GET /ready` | Database and cache answer, otherwise 503 | Deciding whether a server gets traffic |
| `php artisan ops:status` | Everything below; exits with 1 if anything is wrong | An alert, for example from cron |
| `/admin/system` | The same, plus recent errors | A person |

`ops:status` and the admin page check the database, cache, scheduler, worker, queue length (a problem from 1,000 waiting jobs) and failed jobs. The scheduler records a heartbeat every minute and sends a small job through the queue. The worker records its own heartbeat when it runs that job. Three minutes without one is reported.

`/ready` ignores the scheduler and worker on purpose. Taking web servers away because the worker stopped would only make things worse. Neither public address says why something failed.

**Why not Laravel Horizon?** It needs the `pcntl` and `posix` extensions, which PHP on Windows does not have, and this project is developed there. The checks here work with Redis, database and synchronous queues. What's missing is statistics per job.

### Failed jobs

```bash
php artisan queue:failed
php artisan queue:retry <id>    # after fixing the cause
php artisan queue:forget <id>
```

## Errors

Each error is saved in `error_reports` with its type, a cleaned message, the first line of our own code involved, a count and the latest request id. The same error from the same place is one row, so a loop can't fill the table. Admins see them at `/admin/system` and can mark them as solved; one that returns opens again. Reports not seen for 90 days are deleted.

If the database itself is down, only the log has the error. No outside error service is connected. Adding one means one more `report` callback in `bootstrap/app.php`; send it `ErrorLog::describe()`, which is already cleaned.

## Logs

For one JSON object per line on stderr:

```dotenv
LOG_CHANNEL=json
LOG_LEVEL=info
```

`LOG_JSON_STREAM` sends it elsewhere. Every response has an `X-Request-Id` header, and the same id is in the log lines and the error report. The app always makes the id itself.

The `json` channel removes passwords, tokens, keys, ticket codes, email addresses and Kenyan phone numbers from messages and context. It works by key names and patterns, so it can't recognise a person's name in free text. Don't log one.

## Behind a proxy

Set `TRUSTED_PROXIES` to the proxy's address, or several separated by commas, so that links use HTTPS and rate limits see the visitor's address. Use `*` only if nothing but the proxy can reach the app.

## Backup and restore

```bash
scripts/backup.sh event-booking-mysql backups
scripts/restore.sh event-booking-mysql backups/gather-<time>.sql.gz gather_restored
```

- The backup is one consistent moment, taken without stopping sales. An incomplete one is thrown away, and each has a checksum.
- Restoring always makes a **new** database, so it can't overwrite the live one. Check it, set `DB_DATABASE` to it and restart. The old database is still there to go back to.
- Keep `APP_KEY` somewhere else, just as safe. Without it, ticket QR codes can't be read from the backup.
- A backup holds personal data. The file is not encrypted, so encrypt it before it leaves the machine.
- After a restore, payments made since the backup are missing. Compare with the payment provider before opening sales.

`scripts/test-backup.sh` proves this in a MySQL of its own: it backs up, damages the data, restores and compares every table. It also checks that a damaged file and an existing database are refused. CI runs it weekly and when related files change.

These scripts are for MySQL in a Docker container. Nothing schedules them or copies files elsewhere, and there is no point-in-time recovery.

## Deploying

Only the demo has automation: a workflow started by hand that checks the site and goes back if the check fails. See [the demo guide](demo.md#put-it-online).

For the full application, in this order:

1. Back up.
2. Build with `composer install --no-dev` and `npm run build`.
3. `php artisan migrate --force`. The migrations so far only add tables, columns and indexes, so the previous version still runs afterwards.
4. Switch to the new version, then `php artisan config:cache` and `php artisan queue:restart`.
5. Check `/ready` and `php artisan ops:status`.
6. Once, after the first version with tickets: `php artisan tickets:issue`. The scheduler does it too, within five minutes.

To go back, switch to the previous version and leave the database as it is.

## Dependencies

`composer audit` and `npm audit --omit=dev` run weekly and must be clean. Build and test tools are reported but don't fail the job: at the end of 2026 there are 10 open reports, all through `vite-plus` 0.3 and `vue-tsc`. Fixing them needs a breaking upgrade, and none of that code reaches visitors.
