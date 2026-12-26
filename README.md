# Gather

[![CI](https://github.com/codinci/Event-Booking/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/codinci/Event-Booking/actions/workflows/tests.yml)
[![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20)](composer.json)
[![Vue 3](https://img.shields.io/badge/Vue-3-42B883)](package.json)
[![PHP 8.4.1 or newer](https://img.shields.io/badge/PHP-8.4.1%2B-777BB4)](composer.json)
[![MIT license](https://img.shields.io/badge/License-MIT-blue)](#license)

Gather is an event booking platform for Kenya. People find an event, hold tickets while they pay, and get a QR code for each person. Organizers publish events, scan tickets at the door and withdraw what they earned. Admins approve organizers and refunds.

**Organizers earn 80% of each confirmed sale and Gather keeps 20%.** On a KES 7,000 booking, the organizer earns KES 5,600 and the platform earns KES 1,400. The organizer can withdraw their share after the event ends.

Gather is a portfolio project built with Laravel, Inertia, Vue and TypeScript. All payments are simulated or use a sandbox. The demo runs locally.

<details>
<summary>Watch the 25-second walkthrough</summary>

Follow a two-ticket booking for Nairobi Tech Summit from checkout to the organizer’s wallet and the admin commission report.

![An attendee books two tickets and pays in the sandbox. The organizer checks earnings and an admin reviews commission.](docs/screenshots/walkthrough.gif)

</details>

![Gather home page](docs/screenshots/home.png)

## Try it

You only need Docker. This starts the demo with invented data, over HTTPS, on your computer:

```bash
git clone https://github.com/codinci/Event-Booking.git
cd Event-Booking
docker compose -f docker/demo/compose.yml up --build --wait
```

Open <https://localhost:8443>, accept the self-made certificate and choose a role. There is no sign-up. Every visitor gets a private copy of the data, so you can change anything and start over. The [demo guide](docs/demo.md) has a three-minute walkthrough.

| Check-in at the door | Organizer dashboard |
|---|---|
| ![Checking in a ticket](docs/screenshots/check-in.png) | ![Organizer dashboard with earnings and attendance](docs/screenshots/organizer-dashboard.png) |

<details>
<summary>More screens</summary>

| | |
|---|---|
| ![Event search with filters](docs/screenshots/events.png) | ![Event page](docs/screenshots/event-details.png) |
| ![Choosing tickets](docs/screenshots/booking-form.png) | ![Paying while the tickets are held](docs/screenshots/payment.png) |
| ![Tickets after payment](docs/screenshots/tickets.png) | ![Payment receipt](docs/screenshots/payment-receipt.png) |
| ![My bookings](docs/screenshots/bookings.png) | ![Creating an event](docs/screenshots/create-event.png) |
| ![Organizer wallet](docs/screenshots/wallet.png) | ![Choosing a role in the demo](docs/screenshots/demo.png) |
| ![Refunds waiting for an admin](docs/screenshots/admin-refunds.png) | ![Platform commission](docs/screenshots/admin-commission.png) |

![Event search on a phone in dark mode](docs/screenshots/mobile-dark.png)

</details>

## What it does

**Attendees**
- Browse without an account. Filter by category, place, price and date, and share the result as a link.
- Hold tickets for five minutes while paying. Unpaid holds go back on sale by themselves.
- Get one QR ticket per person as a PDF, and a receipt.
- Cancel up to 24 hours before the event to request an 80% refund. An admin reviews the request before Gather sends the payout.

**Organizers**
- Create events with several ticket types, a gallery and directions. Have a public profile.
- Scan tickets with a phone camera, or type the printed code. Each ticket works once.
- See earnings, attendance and refunds, withdraw what is available, and download statements as PDF or CSV.

**Admins**
- Approve organizers and refunds, settle unclear payouts, and see commission.
- See whether the worker and scheduler are running, and which errors have happened.

## How it works

```mermaid
flowchart LR
    B[Browser: Vue + Inertia] --> L[Laravel monolith]
    L --> DB[(MySQL: application data and sessions)]
    L --> R[(Redis: cache and queue)]
    S[Laravel scheduler] --> L
    W[Queue worker] --> R
    L -. sandbox only .-> M[M-PESA Daraja sandbox]
```

One application, with the money rules in plain classes under `app/Payments`, `app/Tickets` and `app/services`. The scheduler does the work that must not be forgotten: releasing unpaid holds, checking payments, sending refunds and withdrawals, and issuing any ticket that is missing.

### The life of a booking

```mermaid
stateDiagram-v2
    [*] --> Pending: tickets held for five minutes
    Pending --> Confirmed: paid in time
    Pending --> Cancelled: hold expired and tickets released
    Confirmed --> Cancelled: customer or organizer cancels
    Cancelled --> [*]
```

**Check-in happens per ticket.** A confirmed booking for two people produces two QR codes. Scanning the first marks only that ticket as used. The booking stays confirmed, the second person can still enter, and a repeat scan of the first code is refused.

### Refunds

For a cancelled sale, Gather requests a refund of the organizer’s 80% share and keeps its 20% fee. If payment arrives after a hold expires, Gather requests a full refund instead. M-PESA payouts round down to whole shillings.

```mermaid
flowchart LR
    Request[Refund requested] -->|Admin approves| Approved
    Request -->|Admin declines| Rejected
    Approved -->|Scheduler submits payout| Sending
    Sending -->|Immediate success| Completed
    Sending -->|Provider accepts request| Sent
    Sent -->|Provider confirms payment| Completed
    Sent -->|Provider reports failure| Failed
    Sent -->|Result times out| Review
    Sending -->|Provider refuses| Failed
    Sending -->|Outcome unknown| Review
```

Approval authorizes a payout. Only a successful result marks it complete. If the outcome is unclear, an admin checks the provider’s records before anyone retries.

### Where the money goes

```mermaid
flowchart LR
    P[Payment 100%] --> O[Organizer 80%]
    P --> F[Platform 20%]
    O -->|event has not ended| Pending
    Pending -->|event ended| Available
    Available -->|withdrawal requested| Reserved
    Reserved -->|paid| Withdrawn
    Reserved -->|failed| Available
    O -->|cancelled| C[Refund to customer]
```

Both shares are saved with the payment, in whole cents, and every balance is worked out from the payment and refund records. Nothing keeps a running total that could drift. [Organizer earnings and payouts](docs/organizer-payouts.md) has all the rules.

## Decisions worth a look

| Problem | What Gather does | The cost |
|---|---|---|
| Two people want the last ticket | Row locks, always in the same order: user, event, booking, tickets | Bookings for one event take turns |
| Payment callbacks repeat, arrive late or never arrive | Every step changes state once. A callback only triggers a check; it is never trusted itself | A confirmation can take one polling cycle |
| A payout times out | It is never sent twice. The money stays reserved until a verified result or a person settles it | Someone has to look at unclear payouts |
| Tickets could be copied or guessed | The QR code is 256 random bits, found by its hash and encrypted in the database. Scanning takes a lock | Losing `APP_KEY` means old PDFs can't be made again |
| A public demo is a public server | Each visitor has their own SQLite file. Startup is refused if any real credential is set, and only listed actions are allowed | One machine, and data is gone after an hour |
| Laravel Horizon needs `pcntl`, which Windows lacks | A heartbeat job, `ops:status` and an admin page | No per-job statistics |

## Evidence

- **361 PHP tests** on in-memory SQLite, with PHPStan level 7.
- **Races on real MySQL**: 11 tests start up to 8 separate processes at the same moment, for the last ticket, repeated callbacks, double withdrawals and scans at every door. With the locks removed, 6 of them fail.
- **Browser journeys** with Playwright, including reading a real ticket from a video stream, and automatic accessibility checks in light and dark mode.
- **Load**, measured on one laptop with everything in Docker: 1,000 simulated visitors browsing with no failed requests and a 95th percentile of 22 ms; 500 simultaneous booking requests for 100 tickets sold exactly 100, all answered within 1.5 seconds. These are single-machine numbers, not a promise about production. [Method and limits](docs/performance.md).
- **Backups** are tested by restoring them and comparing every table.

See [testing](docs/testing.md) for how to run each one.

## Development

For Docker Compose, follow the [quick start](QUICKSTART.md). For a local installation without Docker, use PHP 8.4.1+ with SQLite, Composer, Node.js 22.18+ and npm.

### Fresh checkout

Run `composer setup` once. It installs dependencies, creates `.env`, generates an application key, runs migrations and builds the frontend. If you have no Redis server, set `CACHE_STORE=file` and `QUEUE_CONNECTION=sync` in `.env` before starting the app.

### Upgrade an existing installation

Back up the database and keep your existing `.env` and `APP_KEY`. **Do not run `composer setup` during an upgrade.** It generates a new key, which can make existing ticket tokens unreadable.

After pulling the latest code, stop the development processes and run these commands from the project root with your existing database available.

```bash
composer install
npm ci
php artisan migrate:status
php artisan migrate
php artisan tickets:issue
php artisan migrate:status
npm run build
```

Check the pending migrations before applying them and confirm they all show `Ran` afterward. The first upgrade with QR tickets needs `tickets:issue` to backfill eligible paid bookings that have no tickets. It is safe to repeat. The scheduler also runs it every five minutes.

For an existing Docker Compose installation, run Composer and Artisan commands inside the app container with `docker compose exec app`. The Vite service installs frontend dependencies on startup. Restart the long-running services after migrating with `docker compose restart queue scheduler vite`.

### Run locally

Start `composer dev` in one terminal for the server, queue listener and Vite. In a second terminal, run `php artisan schedule:work` to release expired holds, reconcile payments, process payouts and issue missing tickets. Docker Compose runs the scheduler as a separate service.

Run `composer ci:check` for the local checks. See the [operations guide](docs/operations.md) for deployment and rollback instructions.

### Project structure

| Folder | What is in it |
|---|---|
| `app/Payments` | Payments, refunds, withdrawals and the revenue ledger |
| `app/Tickets` | Tickets, PDFs and check-in |
| `app/services` | Booking and event search (lowercase on purpose) |
| `app/Demo`, `docker/demo` | The isolated demo |
| `app/Operations` | Health checks, error reports and log redaction |
| `resources/js/pages` | One Vue file per page |
| `tests/Concurrency`, `tests/e2e`, `tests/load` | MySQL races, browser journeys and k6 |

Every pull request runs the PHP and frontend tests, static analysis, the MySQL races and the browser journeys. The demo image, a backup and restore, and a dependency audit also run weekly.

## Limits

- Payments, refunds and withdrawals are simulated or use the Daraja sandbox. Going live needs real credentials, a legal and security review, and a real way to deliver phone codes.
- Not a multi-server design yet: it has only been measured on one machine.
- Images are links to other sites, not uploads.
- Reports use UTC days. Event times are shown in the visitor's own time zone, and on tickets in Nairobi time.
- Automatic checks find only some accessibility problems. No screen reader testing with real users has been done.

[The roadmap](docs/portfolio-plan.md) lists what is done and what could come next. More documentation: [demo](docs/demo.md), [operations](docs/operations.md), [payouts](docs/organizer-payouts.md).

## License

MIT, as declared in `composer.json`.
