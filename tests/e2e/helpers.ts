import { readFileSync } from 'node:fs';
import { expect, type Page } from '@playwright/test';

export type Role = 'attendee' | 'organizer' | 'admin';

export const signIn = async (page: Page, role: Role) => {
    await page.goto('/demo');
    await page.getByRole('button', { name: `Continue as ${role}` }).click();
    await expect(page.getByRole('group', { name: 'View as' })).toBeVisible();
};

export const switchTo = async (page: Page, role: 'Attendee' | 'Organizer' | 'Admin') => {
    const button = page.getByRole('group', { name: 'View as' }).getByRole('button', { name: role });
    await button.click();
    await expect(button).toHaveAttribute('aria-pressed', 'true');
};

export const unusedTicket = (): { qr: string; code: string } => JSON.parse(readFileSync('test-results-demo/ticket.json', 'utf8'));
