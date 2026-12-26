import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { signIn, switchTo } from './helpers';

test('finds an event with filters that survive a reload and the back button', async ({ page }) => {
    await page.goto('/events');
    await expect(page.getByRole('status').filter({ hasText: 'events' })).toBeVisible();

    await page.getByRole('button', { name: 'Filters' }).click();
    await page.getByLabel('Category').selectOption('sports');
    await expect(page).toHaveURL(/category=sports/);
    await expect(page.getByRole('heading', { name: 'Lake City Half Marathon' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Nairobi Night Sessions' })).toBeHidden();

    await page.reload();
    await expect(page.getByLabel('Category')).toHaveValue('sports');
    await expect(page.getByText('1 event', { exact: true })).toBeVisible();

    await page.getByRole('link', { name: 'Lake City Half Marathon' }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Lake City Half Marathon' })).toBeVisible();
    await page.goBack();
    await expect(page).toHaveURL(/category=sports/);

    await page.getByRole('searchbox').fill('no such event');
    await expect(page.getByRole('heading', { name: 'No events found' })).toBeVisible();
    await page.getByRole('button', { name: 'Clear search' }).click();
    await expect(page.getByRole('heading', { name: 'Nairobi Night Sessions' })).toBeVisible();
});

test('books, pays, downloads tickets, cancels and is refunded', async ({ page }) => {
    // Choosing tickets first, before signing in.
    await page.goto('/events');
    await page.getByRole('link', { name: 'Nairobi Tech Summit' }).click();
    await page.getByRole('link', { name: 'Book tickets' }).click();
    await page.getByRole('button', { name: 'One more Standard ticket' }).click();
    await page.getByRole('button', { name: 'One more Standard ticket' }).click();
    await page.getByRole('button', { name: 'Confirm booking' }).click();
    await page.getByRole('button', { name: 'Continue as attendee' }).click();

    // They are still selected.
    await expect(page.getByText('Standard × 2')).toBeVisible();
    await page.getByRole('button', { name: 'Confirm booking' }).click();
    await expect(page.getByRole('timer')).toContainText('Time left');
    await page.getByRole('button', { name: 'Pay Ksh 7,000.00' }).click();

    await expect(page.getByRole('heading', { name: "You're going!" })).toBeVisible();
    await expect(page.locator('[data-ticket-status="valid"]')).toHaveCount(2);
    const booking = page.url();

    const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'Download tickets' }).click()]);
    expect(readFileSync(await download.path()).subarray(0, 5).toString()).toBe('%PDF-');

    page.on('dialog', (dialog) => dialog.accept());
    await page.getByRole('button', { name: 'Cancel booking' }).click();
    await expect(page.locator('[data-ticket-status="cancelled"]')).toHaveCount(2);
    await expect(page.getByRole('link', { name: 'Download tickets' })).toBeHidden();
    const reference = await page.locator('header .font-mono').innerText();

    // The other side of the same booking.
    await switchTo(page, 'Admin');
    await page.goto('/admin/refunds');
    await page.getByRole('row', { name: reference }).getByRole('button', { name: 'Approve' }).click();
    await switchTo(page, 'Attendee');
    await page.goto(booking);
    await expect(page.getByText(/refund/i).first()).toBeVisible();
    await expect(page.getByText(/has been (sent|refunded|paid)|was refunded/i)).toBeVisible();
});

test('a visitor cannot see what another one did', async ({ browser }) => {
    const [first, second] = await Promise.all([browser.newContext(), browser.newContext()]);
    const [mine, theirs] = await Promise.all([first.newPage(), second.newPage()]);
    await signIn(mine, 'attendee');
    await signIn(theirs, 'attendee');

    await mine.goto('/events');
    await mine.getByRole('link', { name: 'Music and Arts Festival' }).click();
    await mine.getByRole('link', { name: 'Book tickets' }).click();
    await mine.getByRole('button', { name: 'One more Day ticket ticket' }).click();
    await mine.getByRole('button', { name: 'Confirm booking' }).click();
    await expect(mine.getByRole('timer')).toBeVisible();

    await theirs.goto('/bookings');
    await expect(theirs.getByText('Nairobi Night Sessions')).toBeVisible();
    await expect(theirs.getByText('Music and Arts Festival')).toBeHidden();

    // And starting over undoes it.
    await mine.getByRole('button', { name: 'Start over' }).click();
    await expect(mine).toHaveURL(/\/demo$/);
    await mine.goto('/bookings');
    await expect(mine.getByText('Nairobi Night Sessions')).toBeVisible();
    await expect(mine.getByText('Music and Arts Festival')).toBeHidden();
    await Promise.all([first.close(), second.close()]);
});
