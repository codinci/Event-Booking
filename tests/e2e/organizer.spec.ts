import { expect, test, type Page } from '@playwright/test';
import { signIn, unusedTicket } from './helpers';

const openCheckIn = async (page: Page) => {
    await signIn(page, 'organizer');
    await page.goto('/organizer/events');
    await page.getByRole('listitem').filter({ hasText: 'Nairobi Design Week' }).getByRole('link', { name: /^Check-in/ }).click();
    await expect(page.locator('[data-test="attendance"]')).toContainText('7 of');
};

test('scans a ticket with the camera, once', async ({ page }) => {
    // A real video stream of a real ticket, held up, taken away and held up again.
    await page.addInitScript((qr) => {
        navigator.mediaDevices.getUserMedia = async () => {
            const canvas = document.createElement('canvas');
            canvas.width = 640;
            canvas.height = 480;
            const context = canvas.getContext('2d')!;
            const image = new Image();
            image.src = qr;
            await image.decode();
            const draw = () => {
                context.fillStyle = '#8a8a8a';
                context.fillRect(0, 0, 640, 480);
                if (!(window as unknown as { ticketAway?: boolean }).ticketAway) {
                    context.save();
                    context.translate(320, 240);
                    context.rotate(0.12);
                    context.drawImage(image, -170, -170, 340, 340);
                    context.restore();
                }
            };
            draw();
            setInterval(draw, 50);

            return canvas.captureStream(20);
        };
    }, unusedTicket().qr);
    await openCheckIn(page);

    await page.getByRole('button', { name: 'Start camera' }).click();
    await expect(page.locator('[data-result="admitted"]')).toContainText('Admit', { timeout: 15_000 });
    await expect(page.locator('[data-test="attendance"]')).toContainText('8 of');

    // While it stays in view it is not reported as used.
    await page.waitForTimeout(1500);
    await expect(page.locator('[data-result="admitted"]')).toBeVisible();

    await page.evaluate(() => ((window as unknown as { ticketAway: boolean }).ticketAway = true));
    await page.waitForTimeout(3500);
    await page.evaluate(() => ((window as unknown as { ticketAway: boolean }).ticketAway = false));
    await expect(page.locator('[data-result="duplicate"]')).toContainText('Already used', { timeout: 15_000 });
    await expect(page.locator('[data-test="attendance"]')).toContainText('8 of');

    await page.getByRole('button', { name: 'Stop camera' }).click();
    await expect(page.getByText('The camera is off.')).toBeVisible();
});

test('types a code when the camera is blocked', async ({ page }) => {
    await page.addInitScript(() => {
        navigator.mediaDevices.getUserMedia = () => Promise.reject(new DOMException('', 'NotAllowedError'));
    });
    await openCheckIn(page);

    await page.getByRole('button', { name: 'Start camera' }).click();
    await expect(page.getByRole('alert')).toContainText('type the ticket code instead');

    const code = page.getByLabel('The code printed under the QR code');
    await code.fill('AAAAA-AAAAA');
    await page.getByRole('button', { name: 'Check in', exact: true }).click();
    await expect(page.locator('[data-result="unknown"]')).toContainText('Do not admit');

    await code.fill(unusedTicket().code.toLowerCase());
    await code.press('Enter');
    await expect(page.locator('[data-result="admitted"]')).toBeVisible();
    await expect(code).toHaveValue('');
});

test('sees earnings and withdraws some of them', async ({ page }) => {
    await signIn(page, 'organizer');
    await expect(page.getByRole('heading', { name: 'Your earnings' })).toBeVisible();
    // The same numbers without the chart.
    await page.getByText('Show as a table').first().click();
    await expect(page.getByRole('table').first()).toBeVisible();

    await page.goto('/organizer/wallet');
    await page.getByLabel('Amount (KES)').fill('1000');
    page.on('dialog', (dialog) => dialog.accept());
    await page.getByRole('button', { name: /^Withdraw to number/ }).click();
    await expect(page.getByText('Ksh 1,000.00').first()).toBeVisible();
    await page.reload();
    await expect(page.getByRole('listitem').filter({ hasText: 'WD-000003' })).toContainText('Paid (simulated)');
});

test('publishes a draft, and everyone can find it', async ({ page }) => {
    await signIn(page, 'organizer');
    await page.goto('/organizer/events');
    page.on('dialog', (dialog) => dialog.accept());
    await page.getByRole('listitem').filter({ hasText: 'Swahili Supper Club' }).getByRole('button', { name: 'Publish' }).click();
    await expect(page.getByRole('listitem').filter({ hasText: 'Swahili Supper Club' })).toContainText('published');

    await page.goto('/events?search=supper');
    await expect(page.getByRole('heading', { name: 'Swahili Supper Club' })).toBeVisible();
});

test('creates an event that starts at the time that was typed', async ({ page }) => {
    await signIn(page, 'organizer');
    await page.goto('/organizer/events/create');
    await page.getByLabel('Event title').fill('Evening Talk');
    await page.getByRole('button', { name: 'Next' }).click();
    await page.getByLabel('Venue').fill('Library');
    await page.getByLabel('Starts').fill('2030-05-04T18:00');
    await expect(page.getByLabel('Ends')).toHaveValue('2030-05-04T20:00');
    await page.getByRole('button', { name: 'Next' }).click();
    await page.getByLabel('Ticket name').fill('Regular');
    await page.getByLabel('Price (KES)').fill('500');
    await page.getByLabel('Quantity').fill('10');
    await page.getByRole('button', { name: /Create|Save/ }).last().click();

    await expect(page).toHaveURL(/\/organizer\/events$/);
    const event = page.getByRole('listitem').filter({ hasText: 'Evening Talk' });
    await event.getByRole('link', { name: /^Edit/ }).click();
    await page.getByRole('button', { name: 'Next' }).click();
    await expect(page.getByLabel('Starts')).toHaveValue('2030-05-04T18:00');
});
