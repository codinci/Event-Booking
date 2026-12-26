# Two-minute demo

A local walkthrough with synthetic data: finding an event, holding a ticket, the organizer's view and what happens when nobody pays. Nothing here needs payment credentials or sends a message to anyone.

## Setup

Install dependencies and build the frontend first (`composer install`, `npm install`, `npm run build`), and have an `.env` with an `APP_KEY`. Then use a separate SQLite file so your normal database is not touched. Run this in Bash (Git Bash on Windows), from the project root:

```bash
export APP_ENV=local APP_URL=http://127.0.0.1:8001
export DB_CONNECTION=sqlite DB_URL= DB_DATABASE="$PWD/database/demo.sqlite"
export CACHE_STORE=file SESSION_DRIVER=file QUEUE_CONNECTION=sync MAIL_MAILER=log
export DARAJA_CONSUMER_KEY=disabled DARAJA_CALLBACK_URL=http://127.0.0.1
export PAYMENT_HOLD_MINUTES=1

touch "$DB_DATABASE"
php artisan config:clear
php artisan migrate
php artisan db:seed --class=DemoSeeder
php artisan serve --port=8001 --no-reload
```

Check that `migrate` starts from an empty database before going further. `--no-reload` matters: without it, `serve` drops these variables and falls back to `.env`. The non-HTTPS callback URL keeps the M-PESA option off the payment form.

If you use Docker Compose with a database you are happy to add demo rows to, run `docker compose exec app php artisan db:seed --class=DemoSeeder` instead and open <http://localhost:8000>. Holds then last five minutes unless you set `PAYMENT_HOLD_MINUTES`.

| Account | Email | Password |
|---------|-------|----------|
| Verified attendee | `demo.attendee@example.com` | `password` |
| Verified organizer | `demo.organizer@example.com` | `password` |

`DemoSeeder` is not part of the default `db:seed`, and it stops with an error unless `APP_ENV` is `local` or `testing`. Running it again adds no duplicates and leaves accounts, bookings and ticket stock as they are. Its one update is to give demo events that have already started a new date. Renaming or deleting a demo event makes the next run create it again.

## Walkthrough

1. **Discover (20 seconds, signed out).** Open `/events`. Events are listed soonest first, and *Demo: Founders Dinner* is marked sold out. Search for `Westlands`: it matches the festival's location, and the search stays in the URL.
2. **Hold a ticket (30 seconds).** Open *Demo: Music & Arts Festival*, choose its only VIP ticket and confirm. Sign in as the attendee when asked; your selection is kept, so confirm again. The booking is pending and shows a countdown. In another window, the festival now has no VIP tickets left.
3. **See the organizer's side (30 seconds).** In a private window, sign in as the organizer and open `/dashboard`. It shows tickets sold per event and the pending booking. Under *My events* there is also a draft, *Demo: Laravel & Vue Meetup*, which the public list does not show.
4. **Let the hold expire (40 seconds).** Leave the booking unpaid until the countdown ends, then run the command below in a second terminal. The booking becomes cancelled and the VIP ticket is on sale again. Running the command twice releases the ticket only once.

   ```bash
   DB_CONNECTION=sqlite DB_URL= DB_DATABASE="$PWD/database/demo.sqlite" php artisan bookings:expire-holds
   ```

   With Docker Compose the scheduler runs this every minute, so you only need to wait.

The attendee can find both this booking and a confirmed one for the sold-out dinner at `/bookings`. The confirmed booking is seeded without a payment record, so it has no receipt and cannot be refunded.

### Sandbox only: simulated payment

This step is optional. While a hold is active, choose **Simulated payment** and start it. The booking is confirmed straight away and a sandbox receipt appears. No money moves. Payment options are offered only when `APP_ENV` is `local` or `testing`.

`php artisan payments:reconcile` also exits without doing anything outside those environments. **You do not need it for this demo.** Where sandbox credentials are configured it can contact Daraja and Africa's Talking, and it delivers receipts to the Mailpit container. The Docker Compose scheduler runs it every 30 seconds. Do not choose **M-PESA sandbox** if it is offered, because it sends a request to Safaricom's sandbox.

## Screenshots

These were taken with earlier test data, so event names differ from the demo: [pending booking with countdown](screenshots/booking-form.png), [organizer dashboard](screenshots/organizer-dashboard.png), [sandbox receipt](screenshots/payment-receipt.png).

## Clean up

Stop the server, delete `database/demo.sqlite` and close the terminal to clear the variables.
