import { test, expect } from '../../support/fixtures';
import { errorMessages, postLikeABot, runtimeConfig, SECURITY_ERROR } from '../../support/captcha';

/**
 * Cloudflare's test site key that always passes, with its secret 1x0000000000000000000000000000000AA. See
 * https://developers.cloudflare.com/turnstile/troubleshooting/testing/ and the README for switching the store.
 */
const TEST_SITE_KEY = '1x00000000000000000000AA';

test.describe('Storefront, Cloudflare Turnstile', () => {
    test.beforeEach(async ({ page }) => {
        await page.goto('customer/account/login/');
        const config = await runtimeConfig(page);

        if (config?.descriptor.global !== 'turnstile' || config.descriptor.render?.sitekey !== TEST_SITE_KEY) {
            throw new Error(
                'The store\'s frontend provider is not Turnstile with Cloudflare\'s test keys: see the README\'s'
                + ' "End-to-end tests" for the bin/magento config:set commands.',
            );
        }
    });

    test('renders the Turnstile widget in the login form once it is engaged', async ({ storefront }) => {
        await storefront.openLogin();
        await storefront.loginForm().locator('input[name="login[username]"]').focus();

        // Turnstile draws its iframe in a closed shadow root; the response field it adds next to it is reachable.
        await expect(storefront.loginForm().locator('[data-uc-captcha] input[name="cf-turnstile-response"]'))
            .toBeAttached();
    });

    test('allows the provider\'s hosts in the Content-Security-Policy', async ({ page }) => {
        const response = await page.goto('customer/account/login/');
        const headers = response?.headers() ?? {};
        const policy = headers['content-security-policy'] ?? headers['content-security-policy-report-only'] ?? '';

        for (const directive of ['script-src', 'frame-src']) {
            expect(policy, directive).toMatch(new RegExp(`${directive}[^;]*https://challenges\\.cloudflare\\.com`));
        }
    });

    test('signs a customer in once the widget has passed', async ({ page, seedCustomer, storefront }) => {
        const customer = await seedCustomer();

        await storefront.openLogin();
        await storefront.fillLogin(customer.email, customer.password);
        // The test key passes without interaction; wait for its token before submitting.
        await expect(storefront.loginForm().locator('input[name="cf-turnstile-response"]'))
            .toHaveValue(/.+/, { timeout: 30_000 });
        await storefront.submitLogin();

        await expect(page).toHaveURL(/customer\/account\/?$/);
        await expect(errorMessages(page)).toHaveCount(0);
    });

    test('rejects a login posted without a token', async ({ page, seedCustomer, storefront }) => {
        const customer = await seedCustomer();

        await postLikeABot(page, 'customer/account/login/', 'customer/account/loginPost/', {
            'login[username]': customer.email,
            'login[password]': customer.password,
        });

        expect(await storefront.isSignedIn()).toBe(false);
        await expect(errorMessages(page)).toContainText(SECURITY_ERROR);
    });
});
