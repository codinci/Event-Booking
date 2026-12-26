# Event Booking portfolio plan

Show a reviewer how a Kenyan event organizer sells a limited number of tickets, how the app handles an unpaid hold and how an attendee finds their booking. Keep the Laravel monolith and measure the bottlenecks before adding infrastructure.

## 1. Make the catalog scale

The public EventController index loads every published event and ticket type. Events/Index.vue then searches that entire response. The organizer list already uses pagination.

- Move title and venue search into the published query. Include location, keep filters in the URL and use a deterministic order with an ID tie-breaker. Show 12 upcoming events per page, soonest first.
- Keep the cards, availability and accessible empty state. Verify guest access, visibility, search across pages, ties and query persistence with feature tests.
- On disposable MySQL data compare 100 and 10,000 events. Record response bytes, SQL count and p95 latency over 50 warmed requests per dataset. Check EXPLAIN for the default listing. Require bounded card count and no per-card queries. Consider a composite index for publication and start time, and evaluate text search separately if scans dominate.

## 2. Give reviewers a repeatable demo

EventSeeder currently picks four random events and DatabaseSeeder creates a single test user. Provide an opt-in local fixture with recognizable events, available and sold-out tickets, and a verified organizer and attendee. Run it twice without duplicates or resetting inventory. Keep real credentials and external messages out of the demo.

Link a two-minute walkthrough from the README. Show discovery, a booking, the organizer view and hold expiry. Label sandbox-only steps clearly. The reconciliation command exits outside local and testing environments. Use existing screenshots where accurate.

## 3. Prove booking reliability

BookingService and ReleaseBookingTicketsService use transactions and row locks. The SQLite suite cannot demonstrate MySQL contention. Add a separate MySQL CI job using an isolated database and independent connections. Race two attendees for the final ticket and retry expiry. Require exactly one successful reservation, no negative stock and exactly one release. Check existing payment and refund tests before adding missing duplicate or late callback cases with fakes.

## 4. Publish evidence

Run composer ci:check on a clean checkout. Add the benchmark results, a hold-to-payment state diagram and a short recording using synthetic data. Document scheduler and worker health checks, failed-job recovery and how to restore the demo database. Before a public deployment, verify demo credentials are disabled, payment and messaging integrations are isolated, and logs contain no personal data. Keep live payments and public deployment separate from the local demo.
