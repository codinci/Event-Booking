import { expect, test } from '@playwright/test';
import { signIn } from './helpers';

test('the menu opens, closes and moves around by keyboard', async ({ page }) => {
    await page.goto('/');
    const button = page.getByRole('button', { name: 'Open menu' });
    await button.focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('link', { name: 'Explore events' }).last()).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(button).toBeFocused();
    await expect(button).toHaveAttribute('aria-expanded', 'false');

    await button.click();
    await page.getByRole('navigation').getByRole('link', { name: 'Explore events' }).click();
    await expect(page).toHaveURL(/\/events$/);
    await expect(page.getByRole('button', { name: 'Open menu' })).toBeVisible();
});

test('no page scrolls sideways on a small phone', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    const wide: string[] = [];
    const visit = async (path: string) => {
        await page.goto(path);
        await page.waitForLoadState('networkidle');
        const extra = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        if (extra > 0) wide.push(`${path}: ${extra}px`);
    };

    for (const path of ['/', '/events', '/events/5', '/organizers/2', '/demo']) await visit(path);
    await signIn(page, 'attendee');
    for (const path of ['/bookings', '/events/6/book']) await visit(path);
    await signIn(page, 'organizer');
    for (const path of ['/dashboard', '/organizer/events', '/organizer/events/create', '/organizer/events/4/check-in', '/organizer/wallet', '/organizer/reports']) await visit(path);
    await signIn(page, 'admin');
    for (const path of ['/admin', '/admin/refunds', '/admin/payouts', '/admin/commission', '/admin/system']) await visit(path);

    expect(wide).toEqual([]);
});
