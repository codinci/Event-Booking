# Testing

| What | Command | Needs |
|---|---|---|
| Everything in the main check | `composer ci:check` | PHP, Node, a build |
| PHP tests | `php artisan test` | SQLite extension |
| Frontend tests and types | `npm test`, `npm run types:check` | Node 22.18+ |
| Races on MySQL | see below | An empty MySQL |
| Browser journeys | `npm run build && npm run test:e2e` | `npx playwright install chromium` |
| Demo image | `INSECURE=1 scripts/demo-smoke.sh https://localhost:8443` | Docker |
| Backup and restore | `scripts/test-backup.sh` | Docker, PHP |
| Load | `tests/load/run.sh` | Docker, see [performance](performance.md) |

None of these use your `.env` database.

## Races on MySQL

SQLite lets one writer in at a time, so the normal tests can't show that the row locks work. These use a real MySQL and start a separate PHP process, with its own connection, for every caller. The processes connect, wait for one signal and go together.

```bash
docker run -d --name gather-races -e MYSQL_ROOT_PASSWORD=test-only \
  -e MYSQL_DATABASE=gather_concurrency_test -p 127.0.0.1:33990:3306 mysql:8.4
DB_PORT=33990 DB_USERNAME=root DB_PASSWORD=test-only vendor/bin/phpunit -c phpunit.concurrency.xml
docker rm -fv gather-races
```

They empty the database, so they stop unless it is called `gather_concurrency_test` and is on `127.0.0.1`.

| Race | What must be true |
|---|---|
| 8 people, 3 tickets | 3 bookings, 0 left |
| One person clicks 8 times | 1 booking |
| 8 callbacks for one payment | Confirmed once, one ticket per person |
| Hold expires while the payment arrives | Tickets back on sale once, one full refund |
| 8 withdrawals of more than half the balance | 1 accepted |
| The same withdrawal form 8 times | 1 withdrawal |
| 8 workers, one payout | Sent once |
| One ticket at 8 doors | 1 admitted, 7 told it was used |
| Scanning while cancelling | Used or refunded, never both |
| Event cancelled during sales | Nobody keeps a booking, everyone who paid gets one refund |

An unexpected error, such as a deadlock that wasn't retried, also fails the test. To check that the tests really detect races, the locks were removed from booking, check-in and withdrawals: 6 of the 11 tests then failed.

## Browser journeys

`playwright.config.ts` starts its own demo in `test-results-demo`, so each test has private data. It never uses a server that is already running.

The camera test draws a real ticket from the demo on a canvas and gives the page that as its camera, so the actual scanner reads it. Accessibility checks use axe with the WCAG 2.2 A and AA rules on every main page, in light and dark mode, on desktop and phone sizes. They can't judge everything: wording, reading order and real screen reader use still need a person.
