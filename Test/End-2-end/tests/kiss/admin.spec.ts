import { request } from '@playwright/test';
import { test, expect } from '../../support/fixtures';
import { errorMessages, FORGED_KISS_TOKEN, runtimeConfig, SECURITY_ERROR } from '../../support/captcha';
import { adminUrl, env } from '../../support/env';
import { logIn } from '../../support/pages/login';

/** Signed out: these specs sign in themselves, or post as a bot. */
test.use({ storageState: { cookies: [], origins: [] } });

/**
 * Posts the admin login form straight to the admin (its start page, or another admin URL: Magento signs in from any),
 * without running the page's JavaScript, from a fresh cookie jar; resolves to whether that jar is then signed in.
 */
async function botAdminLogin(
    fields: Record<string, string> = {},
    path = '',
): Promise<{ signedIn: boolean; page: string }> {
    const context = await request.newContext({ baseURL: env.baseURL, ignoreHTTPSErrors: true });

    try {
        const loginPage = await (await context.get(adminUrl())).text();
        const formKey = /name="form_key"[^>]*value="([^"]+)"/.exec(loginPage)?.[1] ?? '';

        // A refused login is answered in the post's own response (Magento forwards to the login page), with its message.
        const posted = await context.post(adminUrl(path), {
            form: {
                form_key: formKey,
                'login[username]': env.adminUser,
                'login[password]': env.adminPassword,
                ...fields,
            },
            maxRedirects: 0,
        });
        const dashboard = await (await context.get(adminUrl('admin/dashboard/'))).text();

        return { signedIn: !dashboard.includes('id="login-form"'), page: (await posted.text()) + dashboard };
    } finally {
        await context.dispose();
    }
}

test.describe('Admin, KISS', () => {
    test('renders the runtime for the admin login form only', async ({ page }) => {
        await page.goto(adminUrl());
        const config = await runtimeConfig(page);

        expect(config?.descriptor.style).toBe('field');
        expect(config?.forms.map((form) => form.id)).toEqual(['admin_login']);
    });

    test('renders the runtime for the admin forgot password form', async ({ page }) => {
        await page.goto(adminUrl('admin/auth/forgotpassword/'));
        const config = await runtimeConfig(page);

        expect(config?.forms.map((form) => form.id)).toEqual(['admin_forgot_password']);
    });

    test('signs an admin in through the login form', async ({ page }) => {
        await logIn(page);

        await expect(errorMessages(page)).toHaveCount(0);
        await expect(page).not.toHaveURL(/auth\/login/);
    });

    test('rejects an admin login posted without a token', async () => {
        const { signedIn, page } = await botAdminLogin();

        expect(signedIn).toBe(false);
        expect(page).toMatch(SECURITY_ERROR);
    });

    test('rejects an admin login posted to another admin URL without a token', async () => {
        const { signedIn } = await botAdminLogin({}, 'catalog/product/');

        expect(signedIn).toBe(false);
    });

    test('rejects an admin login posted with a forged token', async () => {
        const { signedIn, page } = await botAdminLogin({ uc_token: FORGED_KISS_TOKEN });

        expect(signedIn).toBe(false);
        expect(page).toMatch(SECURITY_ERROR);
    });
});

test.describe('Admin configuration', () => {
    const section = 'admin/system_config/edit/section/universal_captcha/';

    // Signs in itself: the sign-in test above ends global-setup.ts's session on a store without
    // admin/security/admin_account_sharing.
    test.beforeEach(async ({ page }) => {
        await logIn(page);
        await page.goto(adminUrl(section));
        // Magento remembers per admin user whether a group is open.
        const general = page.locator('#universal_captcha_general-head');

        if (!await general.evaluate((head) => head.classList.contains('open'))) {
            await general.click();
        }
        await expect(page.locator('#universal_captcha_general_enabled')).toBeVisible();
    });

    test('shows the section under the Security tab, with every declared form and its requests', async ({ page }) => {
        const forms = page.locator('#universal_captcha_general_forms tbody tr');

        await expect(page.locator('.config-nav-block', { hasText: 'Security' }).locator('a', { hasText: 'Universal Captcha' }))
            .toBeVisible();
        await expect(page.locator('#universal_captcha_general_frontend_provider option')).toHaveText([
            'KISS (lightweight JS check)',
            'Cloudflare Turnstile',
            'Google reCAPTCHA',
            'hCaptcha',
        ]);
        await expect(forms).toHaveCount(14);
        await expect(forms.filter({ hasText: 'customer_login' })).toContainText('POST /V1/integration/customer/token');
    });

    test('switches a form off, and on again', async ({ page }) => {
        const contact = page.locator('#universal_captcha_general_forms select[name$="[contact]"]');
        const save = async (): Promise<void> => {
            await page.locator('#save').click();
            await expect(page.locator('.message-success')).toBeVisible();
        };
        // The login page is never full-page cached; a cached page would keep its forms until the cache is flushed.
        const storefrontForms = async (): Promise<string[]> => {
            await page.goto('customer/account/login/');
            const config = JSON.parse(await page.locator('#uc-captcha-config').textContent() ?? '{}') as { forms: { id: string }[] };

            return config.forms.map((form) => form.id);
        };

        try {
            await contact.selectOption('0');
            await save();
            expect(await storefrontForms()).not.toContain('contact');
        } finally {
            await page.goto(adminUrl(section));
            await contact.selectOption('1');
            await save();
        }
        expect(await storefrontForms()).toContain('contact');
    });
});
