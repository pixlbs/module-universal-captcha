import { expect, type Page } from '@playwright/test';
import { adminUrl, env } from '../env';

/**
 * Signs in through the admin's login form. The captcha runtime holds the submit back until it has a token and
 * then submits again, so this waits for the form's POST rather than for the page that was already loaded.
 */
export async function logIn(page: Page): Promise<void> {
    await page.goto(adminUrl());
    await page.locator('#username').fill(env.adminUser);
    await page.locator('#login').fill(env.adminPassword);
    await Promise.all([
        page.waitForResponse((response) => response.request().method() === 'POST' && response.request().isNavigationRequest()),
        page.locator('.action-login').click(),
    ]);
    await page.waitForLoadState('load');

    if (await page.locator('#username').count()) {
        const error = await page.locator('.message-error').allTextContents();

        throw new Error(`Admin login failed for "${env.adminUser}": ${error.join(' ').trim() || 'still on the login form'}`);
    }
    await expect(page.locator('.page-wrapper')).toBeVisible();
}
