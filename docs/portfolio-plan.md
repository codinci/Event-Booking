# Roadmap

What a reviewer should be able to see: how a Kenyan organizer sells a limited number of tickets, what happens when payment is slow or fails, and how people get in at the door.

## Done

| Area | What exists | Where to look |
|---|---|---|
| Event discovery | Search and filters in the database, 12 per page, all in the address. Compared with 100 and 10,000 events | [performance](performance.md) |
| Bookings | Five-minute holds, and tickets that go back on sale by themselves | `app/Payments/BookingPayments.php` |
| Tickets | One QR code per person, PDFs, camera check-in, cancelled with the booking | `app/Tickets` |
| Money | 80/20 split, refunds, withdrawals and statements | [payouts](organizer-payouts.md) |
| Demo | A private copy for each visitor, and three roles | [demo](demo.md) |
| Reliability | Races on MySQL, browser journeys and load tests | [testing](testing.md), [performance](performance.md) |
| Operations | Health checks, error reports, clean logs, tested backups | [operations](operations.md) |

## Next

Roughly in order of value:

1. **Put the demo online** and link it from the README. The configuration is ready, but nobody has deployed it.
2. **Record the walkthrough** in [the demo guide](demo.md#three-minute-walkthrough).
3. **Test with people**, including someone who uses a screen reader. Automatic checks can't replace that.
4. **Uploads for photos.** Organizers paste links today, so a photo can disappear, and the other site sees each visitor.
5. **Upgrade the build tools** (`vite-plus`, `vue-tsc`) to close the remaining development-only security reports.
6. **Measure on a real server**, with the app, MySQL and the load generator on separate machines.

## Not planned

- **Live payments.** They need a registered business, live credentials, a legal review of holding other people's money, and a real way to send phone codes.
- **Splitting the application.** The limit found so far is the row lock on one popular event, which separate services wouldn't remove.
