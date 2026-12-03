import { test, expect } from '../../support/fixtures';
import {
    errorMessages,
    FORGED_KISS_TOKEN,
    postLikeABot,
    RUNTIME_SCRIPT,
    runtimeConfig,
    SECURITY_ERROR,
} from '../../support/captcha';

/** The frontend forms config.xml enables by default (CI enables the others too, see fixtures/forms-all-enabled.json). */
const DEFAULT_FRONTEND_FORMS = [
    'customer_login',
    'customer_create',
    'customer_forgot_password',
    'contact',
    'product_review',
    'newsletter',
    'send_friend',
];

test.describe('Storefront, KISS', () => {
    test.beforeEach(async ({ page }) => {
        await page.goto('customer/account/login/');
        const config = await runtimeConfig(page);

        test.skip(config?.descriptor.style !== 'field', 'The store\'s frontend provider is not KISS: run the turnstile project.');
    });

    test('renders the runtime config with the default forms, and loads the runtime only once a form is engaged', async ({ page, storefront }) => {
        const scripts: string[] = [];

        page.on('request', (request) => {
            if (RUNTIME_SCRIPT.test(request.url())) {
                scripts.push(request.url());
            }
        });
        await storefront.openLogin();

        const config = await runtimeConfig(page);

        expect(config?.forms.map((form) => form.id)).toEqual(expect.arrayContaining(DEFAULT_FRONTEND_FORMS));
        for (const form of config?.forms ?? []) {
            expect(form.marker, `${form.id}'s marker`).toMatch(new RegExp(`^${form.id}\\.[0-9a-f]{64}$`));
        }
        expect(config?.descriptor.token).toMatch(/^kiss\.[0-9a-f]{64}$/);
        expect(scripts, 'the runtime is loaded before any form is engaged').toEqual([]);

        await Promise.all([
            page.waitForRequest(RUNTIME_SCRIPT),
            storefront.loginForm().locator('input[name="login[username]"]').focus(),
        ]);
        await expect(storefront.loginForm().locator('input[name="uc_form_id"]')).toHaveValue(/^customer_login\./);
    });

    test('signs a customer in through the login form', async ({ page, seedCustomer, storefront }) => {
        const customer = await seedCustomer();

        await storefront.openLogin();
        await storefront.fillLogin(customer.email, customer.password);
        await storefront.submitLogin();

        await expect(page).toHaveURL(/customer\/account\/?$/);
        await expect(errorMessages(page)).toHaveCount(0);
        expect(await storefront.isSignedIn()).toBe(true);
    });

    test('hands a wrong password on to Magento, which answers it', async ({ page, storefront }) => {
        await storefront.openLogin();
        await storefront.fillLogin('nobody-e2e@example.com', 'Wrong-password-1');
        await storefront.submitLogin();

        await expect(errorMessages(page).first()).toBeVisible();
        await expect(errorMessages(page)).not.toContainText(SECURITY_ERROR);
    });

    test('registers a customer through the registration form', async ({ api, page, storefront, uniqueEmail }) => {
        const form = await storefront.openRegistration();

        await form.locator('#firstname').fill('E2E');
        await form.locator('#lastname').fill('Registration');
        await form.locator('#email_address').fill(uniqueEmail);
        await form.locator('#password').fill('E2eCustomer!2026');
        await form.locator('#password-confirmation').fill('E2eCustomer!2026');
        try {
            await storefront.submit(form);
            await expect(page).toHaveURL(/customer\/account\/?$/);
            await expect(errorMessages(page)).toHaveCount(0);
        } finally {
            const customer = await api.findCustomer(uniqueEmail);

            if (customer) {
                await api.deleteCustomer(customer.id);
            }
        }
    });

    test('rejects a login posted without a token', async ({ page, seedCustomer, storefront }) => {
        const customer = await seedCustomer();
        const response = await postLikeABot(page, 'customer/account/login/', 'customer/account/loginPost/', {
            'login[username]': customer.email,
            'login[password]': customer.password,
        });

        expect(response.status()).toBe(302);
        expect(await storefront.isSignedIn()).toBe(false);
        await expect(errorMessages(page)).toContainText(SECURITY_ERROR);
    });

    test('rejects a login posted with a forged token', async ({ page, seedCustomer, storefront }) => {
        const customer = await seedCustomer();

        await postLikeABot(page, 'customer/account/login/', 'customer/account/loginPost/', {
            'login[username]': customer.email,
            'login[password]': customer.password,
            uc_token: FORGED_KISS_TOKEN,
        });

        expect(await storefront.isSignedIn()).toBe(false);
        await expect(errorMessages(page)).toContainText(SECURITY_ERROR);
    });

    test('rejects a registration posted without a token', async ({ api, page, uniqueEmail }) => {
        await postLikeABot(page, 'customer/account/create/', 'customer/account/createpost/', {
            firstname: 'E2E',
            lastname: 'Bot',
            email: uniqueEmail,
            password: 'E2eCustomer!2026',
            password_confirmation: 'E2eCustomer!2026',
        });
        const customer = await api.findCustomer(uniqueEmail);

        if (customer) {
            await api.deleteCustomer(customer.id);
        }
        expect(customer, 'the bot\'s account was created').toBeUndefined();
    });

    test('rejects a contact form posted without a token', async ({ page }) => {
        await postLikeABot(page, 'contact/', 'contact/index/post/', {
            name: 'E2E Bot',
            email: 'bot-e2e@example.com',
            comment: 'Spam',
        });

        await page.goto('contact/');
        await expect(errorMessages(page)).toContainText(SECURITY_ERROR);
    });

    test('rejects a newsletter subscription posted without a token', async ({ page }) => {
        await postLikeABot(page, 'customer/account/login/', 'newsletter/subscriber/new/', {
            email: 'bot-e2e@example.com',
        });

        await page.goto('customer/account/login/');
        await expect(errorMessages(page)).toContainText(SECURITY_ERROR);
    });

    // The runtime loads on the first focus or input in a protected form: a form the browser autofilled and the
    // visitor submits at once is held by the page's bootstrap until it has, then submitted through it.
    test('signs in a customer whose browser autofilled the form', async ({ page, seedCustomer, storefront }) => {
        const customer = await seedCustomer();

        await storefront.openLogin();
        // Autofill sets the values without focusing the fields.
        await storefront.loginForm().evaluate((form, values) => {
            (form.querySelector('input[name="login[username]"]') as HTMLInputElement).value = values.email;
            (form.querySelector('input[name="login[password]"]') as HTMLInputElement).value = values.password;
        }, { email: customer.email, password: customer.password });
        await storefront.submitLogin();

        await expect(errorMessages(page)).toHaveCount(0);
        expect(await storefront.isSignedIn()).toBe(true);
    });

    // Known bug: the KISS token is one static value signed once per install and printed in every page, so it
    // proves nothing about the client: a bot copies it from the HTML and posts it, without running any
    // JavaScript, and is let in. KISS is the default frontend and admin provider.
    test('rejects a bot that copies the KISS token from the page', async ({ page, seedCustomer, storefront }) => {
        test.fail();
        const customer = await seedCustomer();

        await page.goto('customer/account/login/');
        const token = (await runtimeConfig(page))?.descriptor.token ?? '';

        await postLikeABot(page, 'customer/account/login/', 'customer/account/loginPost/', {
            'login[username]': customer.email,
            'login[password]': customer.password,
            uc_token: token,
        });

        expect(await storefront.isSignedIn()).toBe(false);
    });
});
