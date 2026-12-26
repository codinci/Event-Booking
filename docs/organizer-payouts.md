# Organizer earnings and payouts

How ticket money is split, when an organizer can withdraw it, and what happens when something goes wrong. Everything here is sandbox only: withdrawals are refused unless `APP_ENV` is `local` or `testing`, or the [isolated demo](demo.md) is running, which always uses the fake gateway.

## The split

Each payment is split 80% to the event's creator and 20% to the platform, in whole cents. The organizer's share is rounded half up and the platform gets the rest, so the two always add up to the payment. `RevenueSplit` is the only place that does this.

Both shares and the organizer are stored on the payment (`payment_attempts`). Reports read those stored values, so a later change to the split or the event's owner does not rewrite history.

## Where the money is

`RevenueLedger` works out every figure from the payment and refund records. It writes nothing, so a payment cannot be counted twice. Each payment is in one state:

| State | Organizer | Platform | Rest |
|---|---|---|---|
| Confirmed, no refund | 80% | 20% | |
| Cancelled, refund open (including failed and in review) | 0 | 20% | 80% owed to the customer |
| Cancelled, refund completed | 0 | 20% | Refunded, plus rounding |
| Cancelled, refund declined | 0 | 20% | 80% held by the platform |
| Cancelled with no refund on record | 0 | 20% | 80% held; an admin should check it |
| Late payment (arrived after the hold expired) | 0 | 0 | Owed or refunded to the customer in full |

So the money collected always equals organizer earnings + commission + refunds in progress + refunded + rounding + held.

**Rounding.** M-PESA B2C pays whole shillings, so refunds are rounded down. The leftover cents (at most 99 per refund) appear as *Refund rounding* and are not commission. A refund worth less than KES 1 is completed without a transfer.

## The wallet

- **Pending**: earned, but the event has not ended.
- **Available**: from ended events, minus reserved and withdrawn money.
- **Being paid out**: reserved by withdrawals that are requested, sending, sent or being checked.
- **Withdrawn**: confirmed payouts.
- **Shortfall**: more was withdrawn or requested than is now earned, for example because the event was cancelled after a payout. Later earnings cover it before anything becomes available. Admins see shortfalls on the commission page.

Money is released at the later of the event's current end and its end when the customer paid. Moving an event earlier therefore cannot release money early. Once an event with payments has ended, its dates can no longer change. Events with payments cannot be deleted.

## Withdrawing

1. **Verify a number.** The organizer enters an M-PESA number and gets a 6-digit code. It lasts 10 minutes, allows 5 guesses and works only for that user and number. Each organizer and each number can request 3 codes per 15 minutes. **No SMS is sent.** The code is written to `storage/app/private/payout-codes/` on the server, only its hash is stored in the database, and the file is deleted once used or expired.
2. **Request an amount** in whole shillings, from KES 10 to KES 250,000. The balance check and the reservation happen under a lock on the organizer. Submitting the same form twice creates one withdrawal.
3. **Automatic payout.** `php artisan payouts:process` runs every 30 seconds from the scheduler and is separate from customer refunds. It checks the balance again before sending and cancels the request if the balance no longer covers it.

| Status | Meaning | Money |
|---|---|---|
| Requested | Waiting to be sent; the organizer can cancel | Reserved |
| Sending, Sent | Submitted, waiting for the result | Reserved |
| Review | The outcome is unknown | Reserved |
| Completed | Paid | Withdrawn |
| Failed | Definitely not paid; can be requested again | Available |
| Cancelled | Never sent | Available |

A withdrawal is submitted at most once. It is retried only if signing in to Daraja failed, because nothing was sent at that point; after 5 tries it fails. A timeout, a server error, an unreadable reply or no result within 15 minutes moves it to **Review**.

An admin settles reviews at `/admin/payouts` after checking the Daraja portal. They must record how they checked, and the M-PESA transaction ID if it was paid. Admins cannot settle their own withdrawals. Every status change is kept in `withdrawal_events`.

Result callbacks count only if they carry the ConversationID Daraja returned when it accepted the payout. A verified result can still settle a payout in review. If it contradicts an admin's decision, a payout confirmed as paid is counted as withdrawn, and one reported as failed goes back to review.

## Reports

- `/organizer/reports`: the organizer's own revenue per event, with a PDF statement and CSV.
- `/admin/commission`: commission and where all collected money is, with PDF and CSV.

Reports cover payments **received** in the chosen dates (UTC, both days included) and show their refund status **now**, so an old period can change when a refund completes. Late payments appear only in the admin report. PDFs list up to 300 rows per table and say when they are shortened; the CSV has everything.

Exports contain no customer names, contact details or full phone numbers. CSV cells that a spreadsheet could run as a formula start with an apostrophe.

## Configuration

| Variable | Default | Purpose |
|---|---|---|
| `PAYOUTS_GATEWAY` | `fake` | `daraja` opts in to the Daraja sandbox. Anything else is fake. |
| `PAYOUTS_FAKE_OUTCOME` | `completed` | What the fake gateway does: `completed`, `rejected` or `uncertain`. |
| `PAYOUTS_SANDBOX_RECIPIENTS` | `254708374149` | Comma-separated numbers the sandbox may pay. The default is Safaricom's public test number. |
| `PAYOUT_RESULT_MINUTES` | `15` | How long to wait for a result before review. |

The Daraja option also needs `DARAJA_CONSUMER_KEY`, `DARAJA_CONSUMER_SECRET`, the three `DARAJA_B2C_*` values and a public HTTPS `DARAJA_CALLBACK_URL`. Its address is fixed to `sandbox.safaricom.co.ke` and ignores `DARAJA_BASE_URL`.

## Known limits

- There is no automatic Transaction Status query. Unclear payouts are settled by a late callback or an admin.
- A result that arrives before the app has saved the ConversationID is ignored, and the payout goes to review.
- The row locks are [tested on MySQL](testing.md) with separate processes, but only on one server and without replicas.
- Shortfalls are recovered from later earnings only.
- Going live would need a real code delivery channel, live credentials and a review of the money held by the platform. None of that is included.
