import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { signIn, type Role } from './helpers';

const pages: Record<Role | 'guest', string[]> = {
    guest: ['/', '/events', '/events/5', '/organizers/2', '/demo'],
    attendee: ['/bookings', '/events/6/book'],
    organizer: ['/dashboard', '/organizer/events', '/organizer/events/create', '/organizer/events/4/check-in', '/organizer/wallet', '/organizer/reports'],
    admin: ['/admin', '/admin/refunds', '/admin/organizer-requests', '/admin/payouts', '/admin/commission', '/admin/system'],
};

// WCAG 2.2 A and AA, as far as a tool can check them.
for (const colorScheme of ['light', 'dark'] as const) {
    for (const [role, paths] of Object.entries(pages)) {
        test(`${role} pages have no detectable problems in ${colorScheme} mode`, async ({ page }) => {
            await page.emulateMedia({ colorScheme, reducedMotion: 'reduce' });
            if (role !== 'guest') await signIn(page, role as Role);
            const problems: string[] = [];

            for (const path of paths) {
                await page.goto(path);
                await page.waitForLoadState('networkidle');
                const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
                for (const violation of violations) {
                    problems.push(`${path}: ${violation.id}: ${violation.nodes.slice(0, 3).map((node) => `${node.target} ${node.any[0]?.message ?? ''}`).join(' | ')}`);
                }
            }

            expect(problems).toEqual([]);
        });
    }
}

test('the first Tab offers to skip to the content', async ({ page }) => {
    await page.goto('/events');
    await page.keyboard.press('Tab');
    const skip = page.getByRole('link', { name: 'Skip to content' });
    await expect(skip).toBeFocused();
    await expect(skip).toBeInViewport();
});
