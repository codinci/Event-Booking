# Quick start

To only look around, use the [demo](docs/demo.md): one Docker command, no accounts and no settings. This page is for working on the code.

## With Docker

You need Git and Docker. This runs Laravel, Nginx, Vite, MySQL, Redis, a queue worker, the scheduler and a local inbox.

1. Copy the settings, then set the database values in `.env`:

   ```bash
   cp .env.example .env
   ```

   ```dotenv
   DB_CONNECTION=mysql
   DB_HOST=mysql
   DB_PORT=3306
   DB_DATABASE=event_booking
   DB_USERNAME=event_booking
   DB_PASSWORD=event_booking_password
   DB_ROOT_PASSWORD=choose-a-local-password
   ```

2. Start it and prepare the database.

   ```bash
   docker compose up -d --build
   docker compose exec app composer install
   docker compose exec app php artisan key:generate
   docker compose exec app php artisan migrate
   docker compose exec app php artisan db:seed --class=DemoSeeder
   docker compose restart queue scheduler vite
   ```

3. Open <http://localhost:8000>.

| Service | Address on your computer |
|---|---|
| Site | <http://localhost:8000> |
| Vite | <http://localhost:5173> |
| Local inbox (Mailpit) | <http://localhost:8025> |
| MySQL | `localhost:3307` |
| Redis | `localhost:6380` |

## Without Docker

You need PHP 8.4.1+ with SQLite, Composer, Node.js 22.18+ and npm.

In a fresh checkout, `composer setup` installs everything, creates `.env` with a new key, migrates and builds. Don't run it on an installation you already use: a new key makes existing tickets and sessions unreadable.

Then set `CACHE_STORE=file` and `QUEUE_CONNECTION=sync` in `.env`, and run `php artisan db:seed --class=DemoSeeder` and `composer dev`. Run `php artisan schedule:work` in a second terminal, or unpaid holds and withdrawals stay as they are.

## Accounts

| Account | Email | Password | Start at |
|---|---|---|---|
| Attendee | `demo.attendee@example.com` | `password` | `/bookings` |
| Organizer | `demo.organizer@example.com` | `password` | `/dashboard` |

For an admin, register an account and run `php artisan users:make-admin <email>`. Then open `/admin`.

These accounts only exist in the `local` and `testing` environments.

## Checks

```bash
composer ci:check
```

The browser, MySQL and load tests are described in [testing](docs/testing.md).

## Email

Sandbox booking confirmations use a dedicated Mailpit inbox at <http://127.0.0.1:8025>. Other mail, including password resets, follows `MAIL_MAILER`. Mailpit captures receipts locally without forwarding to a real inbox.

After pulling the PDF receipt changes, run `composer install` for host PHP. For an existing Docker vendor volume, run `docker compose run --rm --no-deps app composer install` before starting the scheduler so it can load Dompdf.

To verify receipt delivery from the project root in PowerShell with PHP and SQLite installed, run

```powershell
docker compose up -d --wait mailpit
$env:TEST_MAILPIT = '1'
try {
    php artisan test --filter=test_daraja_callback_waits_for_verified_query_and_submits_sms_once
} finally {
    Remove-Item Env:TEST_MAILPIT
}
```

The test uses in-memory SQLite and simulated Daraja and SMS responses. Expect one new confirmation with a PDF receipt for KES 1,000.00, even after the callback repeats. Normal tests use an in-memory mailer.

For interactive bookings, run the Compose stack with its scheduler. If running Laravel directly on the host, start Mailpit as above and run `php artisan schedule:work` in a separate terminal with your local database configured. Run only one scheduler. After switching between Docker and host PHP, clear any cached configuration with `php artisan config:clear`.

Every 30 seconds the local scheduler checks pending payments and delivers eligible receipts. The callback alone cannot confirm payment. If a receipt is missing, check Mailpit health, scheduler logs and the payment attempt's `email_status`. A value of `review` requires checking the inbox and Laravel logs before any manual resend. Reconciliation can also contact configured sandbox payment, SMS and refund services.

## M-PESA sandbox

The simulated payment is always available. To also offer the Daraja sandbox, fill in the `DARAJA_*` values from <https://developer.safaricom.co.ke/>, and set `DARAJA_CALLBACK_URL` to a public HTTPS address that reaches your computer. Pay with the sandbox test number. Withdrawals have their own settings: see [payouts](docs/organizer-payouts.md#configuration).

Never put live credentials in a local `.env`.

## Problems

| Problem | Try |
|---|---|
| A page or container doesn't start | `docker compose logs app` |
| Something in the background doesn't happen | `docker compose exec app php artisan ops:status` |
| Changed settings have no effect | `php artisan config:clear` |
| Styles are missing | `docker compose restart vite`, or `npm run build` |
| A port is in use | Change the first number under `ports` in `docker-compose.yml` |
| Start again with an empty database | `php artisan migrate:fresh`. **This deletes all local data.** |

`docker compose down` stops everything and keeps the data. Adding `-v` deletes the data too.
