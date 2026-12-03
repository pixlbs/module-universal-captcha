import { test as base, expect } from '@playwright/test';
import { MagentoApi, type Customer, type Product } from './api';
import { Storefront } from './pages/storefront';

export interface SeededCustomer extends Customer {
    password: string;
}

/** Meets Magento's default password rules (8 characters, 3 character classes). */
export const CUSTOMER_PASSWORD = 'E2eCustomer!2026';

interface TestOptions {
    /** Script errors errorGuard lets through: a known bug's, which its own test.fail() test covers. */
    knownScriptErrors: RegExp[];
}

interface TestFixtures {
    /** Creates a customer through the REST API; it is deleted after the test. */
    seedCustomer: () => Promise<SeededCustomer>;
    /** Creates a $10 simple product in stock; it is deleted after the test. */
    seedProduct: () => Promise<Product>;
    /** Creates a cart price rule with this coupon code ($1 off); it is deleted after the test. */
    seedCoupon: () => Promise<string>;
    /** An email address unique to this test, for forms that create something (registration). */
    uniqueEmail: string;
    storefront: Storefront;
    /** Fails the test on a script error in the page, or on a module static file that didn't load. */
    errorGuard: void;
    knownBugScreenshot: void;
}

interface WorkerFixtures {
    api: MagentoApi;
}

export const test = base.extend<TestOptions & TestFixtures, WorkerFixtures>({
    knownScriptErrors: [[], { option: true }],

    api: [async ({}, use) => {
        const api = await MagentoApi.create();

        await use(api);
        await api.dispose();
    }, { scope: 'worker' }],

    uniqueEmail: async ({}, use, testInfo) => {
        await use(`e2e-${Date.now().toString(36)}${testInfo.workerIndex}@example.com`);
    },

    seedCustomer: async ({ api, uniqueEmail }, use) => {
        const created: number[] = [];

        await use(async () => {
            const email = uniqueEmail.replace('@', `-${created.length}@`);
            const customer = await api.createCustomer({ email, firstname: 'E2E', lastname: 'Customer' }, CUSTOMER_PASSWORD);

            created.push(customer.id);

            return { ...customer, password: CUSTOMER_PASSWORD };
        });
        for (const id of created) {
            await api.deleteCustomer(id).catch((error: Error) => console.warn(`Could not delete customer ${id}: ${error.message}`));
        }
    },

    seedProduct: async ({ api }, use, testInfo) => {
        const created: string[] = [];

        await use(async () => {
            const sku = `e2e-product-${Date.now().toString(36)}${testInfo.workerIndex}${created.length}`;
            const product = await api.createProduct(sku);

            created.push(sku);

            return product;
        });
        for (const sku of created) {
            await api.deleteProduct(sku).catch((error: Error) => console.warn(`Could not delete product ${sku}: ${error.message}`));
        }
    },

    seedCoupon: async ({ api }, use, testInfo) => {
        const created: number[] = [];

        await use(async () => {
            const code = `E2E${Date.now().toString(36).toUpperCase()}${testInfo.workerIndex}${created.length}`;

            created.push(await api.createCoupon(code));

            return code;
        });
        for (const id of created) {
            await api.deleteRule(id).catch((error: Error) => console.warn(`Could not delete cart price rule ${id}: ${error.message}`));
        }
    },

    storefront: async ({ page }, use) => {
        await use(new Storefront(page));
    },

    errorGuard: [async ({ page, knownScriptErrors }, use) => {
        const errors: string[] = [];

        page.on('pageerror', (error) => {
            if (!knownScriptErrors.some((known) => known.test(error.message))) {
                errors.push(`script error: ${error.message}`);
            }
        });
        page.on('response', (response) => {
            if (response.status() >= 400 && /\/static\/.*\/PixelLabs_UniversalCaptcha/.test(response.url())) {
                errors.push(`${response.status()} ${response.url()}`);
            }
        });
        await use();
        expect(errors, 'errors in the page').toEqual([]);
    }, { auto: true }],

    /**
     * A screenshot of a known bug's test (test.fail()) as it fails. Playwright's screenshot: 'only-on-failure'
     * takes one only when a test doesn't end as expected, which leaves these with no picture of the bug.
     */
    knownBugScreenshot: [async ({ page }, use, testInfo) => {
        await use();
        if (testInfo.expectedStatus === 'failed' && testInfo.status === 'failed' && !page.isClosed()) {
            const path = testInfo.outputPath('known-bug.png');

            await page.screenshot({ path });
            await testInfo.attach('known-bug', { path, contentType: 'image/png' });
        }
    }, { auto: true }],
});

export { expect };
