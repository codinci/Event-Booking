# The demo

A complete Gather with invented people, events and money. One click signs you in as an attendee, an organizer or an admin.

## Run it

With Docker, over HTTPS:

```bash
docker compose -f docker/demo/compose.yml up --build --wait
INSECURE=1 scripts/demo-smoke.sh https://localhost:8443
docker compose -f docker/demo/compose.yml down
```

The certificate is made on your computer, so the browser warns once. Use `DEMO_PORT=9443` for another port.

Without Docker, in Bash, after `composer install`, `npm ci` and `npm run build`:

```bash
export APP_ENV=demo APP_DEBUG=false DEMO_MODE=true APP_URL=http://127.0.0.1:8001
php artisan demo:prepare
php artisan serve --port=8001 --no-reload
```

`--no-reload` matters: without it, `serve` drops these variables. If the command refuses to start, it names the setting in your `.env` that it found.

## Three-minute walkthrough

Start at `/demo`. The dark bar at the top changes roles at any time and stays on the same data.

1. **Find and book (45 s).** Open *Explore events* and filter by *Technology*; the filter is in the address. Open *Nairobi Tech Summit*, choose two tickets and confirm. If you haven't picked a role yet, you are asked now and your tickets are remembered. The hold counts down.
2. **Pay and get tickets (30 s).** Press *Pay*. Two tickets appear, each with its own code. Download the PDF: there is one page and one QR code per person.
3. **The organizer's side (45 s).** Switch to *Organizer*. The dashboard shows weekly earnings and attendance. Under *My events*, open *Check-in* for *Nairobi Design Week*, which is always running. Point the camera at its ticket (see below) or type the code. Scan it again to see it refused.
4. **Money (30 s).** Open *Wallet*. Earnings from past events are available; upcoming ones are pending. Withdraw KES 1,000. It is marked as paid when you reload.
5. **Refund (30 s).** Switch to *Attendee*, open the booking from step 1 and cancel it. Its tickets stop working at once. Switch to *Admin*, open *Refunds* and approve it. Back as the attendee, the booking says it was refunded.
6. **Start over.** The button in the bar brings everything back.

**A ticket to scan in step 3:** as the attendee, open *My bookings*, then *Nairobi Design Week*, and download its ticket on another screen.

## What keeps it safe

- **Off by default.** `DEMO_MODE` must be exactly `true` and `APP_ENV` must be `demo`. Otherwise `/demo` is a 404.
- **It refuses to start next to anything real.** `App\Demo\DemoGuard` stops the app if debug pages are on or if any payment, SMS, database, Redis, mail or AWS credential is set. The error names the setting, never its value.
- **No way out.** All other database connections, Redis, queues and mailers are removed. Mail is created and thrown away. Outgoing HTTP requests from the app throw an error. Payments and payouts are always the simulated ones. The Docker image has no MySQL or Redis driver.
- **One copy per visitor.** Each is a SQLite file named by 160 random bits in an encrypted, HttpOnly cookie. Visitors without a copy read the original, which is opened read-only.
- **Only listed actions.** `UseDemoWorkspace` has the full list. Sign-in, registration, profiles and phone numbers are switched off, and new routes stay blocked until someone adds them. The accounts have random passwords that nobody knows.
- **Limits.** A copy is deleted after an hour without use. At most 200 exist, and one address can start 20 per hour. `DEMO_IDLE_MINUTES`, `DEMO_MAX_VISITORS` and `DEMO_NEW_PER_HOUR` change that.
- **Container.** It runs as a normal user, with a read-only disk, no Linux capabilities and memory and process limits. Everything it writes is in memory.

What remains: photos load from Unsplash in the visitor's browser, and a visitor could type something personal into their own copy, where nobody else sees it before it is deleted. The page asks them not to.

## Put it online

Nothing here has been deployed. `docker/demo/Dockerfile` runs anywhere that runs one container and handles HTTPS in front of port 8080. It needs no secret and no volume.

Settings behind a proxy:

| Variable | Why |
|---|---|
| `APP_URL` | The public `https://` address |
| `SESSION_SECURE_COOKIE=true` | Cookies only over HTTPS |
| `TRUSTED_PROXIES=*` | So that links use HTTPS. Only when nothing but the proxy can reach the container |
| `DEMO_CLIENT_IP_HEADER` | The header in which the proxy puts the visitor's address, for the hourly limit. Leave it out unless the proxy always sets it |

Run **one** instance. A visitor's copy is a file on that machine, and restarting it starts everyone over.

### Fly.io

`fly.toml` is ready apart from the name. Fly charges for running machines, so check the price first; this one stops when nobody uses it.

```bash
fly apps create your-name
# put your-name in fly.toml (app and APP_URL)
fly deploy --ha=false
fly scale count 1
scripts/demo-smoke.sh https://your-name.fly.dev
```

**Go back** to an earlier version by deploying its image again:

```bash
fly releases --image
fly deploy --ha=false --image registry.fly.io/your-name:deployment-…
```

There is nothing else to undo, because the demo has no lasting data. With plain Docker, build with a tag (`DEMO_TAG=2027-01-10`) and start the previous one with `up --no-build`.

### From GitHub

The *demo deploy* workflow does the same and is only ever started by hand. It checks the site afterwards and goes back to the previous image if that fails. It does nothing until you:

1. create an environment called `demo`, ideally with a required reviewer, holding the secret `FLY_API_TOKEN` (`fly tokens create deploy`);
2. set the repository variables `FLY_APP` and `DEMO_DEPLOY_ENABLED=true`.

This workflow has been checked for syntax but never run.

## Local accounts with passwords

To try the normal sign-in instead, `php artisan db:seed --class=DemoSeeder` adds an attendee and an organizer to a local database. It refuses to run outside `local` and `testing`.

| Account | Email | Password |
|---|---|---|
| Attendee | `demo.attendee@example.com` | `password` |
| Organizer | `demo.organizer@example.com` | `password` |
