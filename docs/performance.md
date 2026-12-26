# Performance

Measured on 26 December 2026 with `tests/load/run.sh`, twice. The first number in each pair is the first run.

**The machine:** a laptop with an Intel i7-10750H (6 cores, 12 threads), Windows 11 and Docker Desktop with 12 CPUs and 8 GB. The load generator, web server, MySQL 8.4 and Redis 7 all shared it.
**The app:** the FrankenPHP image from `docker/demo/Dockerfile`, 24 PHP threads, OPcache on, no worker mode, configuration and routes cached. 300 published events and 1,000 users.

## Browsing: 1,000 people at once

Users arrive over 30 seconds, stay for 60 and leave. Each opens the home page, a list, a search or an event, then reads for 2 to 8 seconds.

| | |
|---|---|
| Requests | 16,553 and 16,548 |
| Rate | 154 and 155 per second |
| Failed | 0 and 0 |
| Median | 13 and 14 ms |
| 95th percentile | 19 and 22 ms |
| Slowest | 151 and 145 ms |

## Booking: 500 people, 100 tickets, one moment

500 people sign in, then all press *book* on the same event at the same time.

| | |
|---|---|
| Booked | 100 and 100 |
| Told it was sold out | 400 and 400 |
| Any other answer | 0 and 0 |
| Median wait | 746 and 1,031 ms |
| 95th percentile | 1,133 and 1,388 ms |
| Slowest | 1,161 and 1,416 ms |

Afterwards the script asks the database: 100 bookings and 0 tickets left, both times. People wait because bookings for one event take turns, which is what makes the count exact.

## What this doesn't show

- "1,000 people" means 1,000 users with pauses, about 155 requests per second. It is not 1,000 requests at the same moment, and it is not the most the app can do: the limit was never reached.
- Only HTML was requested. Browsers also load scripts, styles and images.
- There was no network delay, no HTTPS and no other traffic.
- Payment and ticket creation were not part of it.
- One laptop, two short runs. A small server will be slower, and results over hours are unknown.

## Run it

```bash
tests/load/run.sh
USERS=200 tests/load/run.sh
```

It takes about five minutes the first time and writes JSON to `test-results/load`. With fewer than 100 `USERS` the booking part reports a failure, because not every ticket is sold.

It can't be pointed at a real site. `tests/load/target.js` only accepts local addresses and has no switch to turn that off, the containers are on a network without internet access, and the seeder only runs in a database called `gather_load_test`. Everything is deleted at the end.
