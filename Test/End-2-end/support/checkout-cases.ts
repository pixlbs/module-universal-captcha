import { type Page } from '@playwright/test';
import { TOKEN_HEADER, type Product } from './api';
import { ADDRESS } from './cart';
import { errorMessages, successMessages } from './captcha';
import { expect, test } from './fixtures';
import { storefrontUrl } from './env';

interface Options {
    /** The provider renders a widget (Turnstile): the page shows it in its challenge overlay when a request needs it. */
    widget?: boolean;
}

/**
 * Records whether the challenge overlay was shown: Turnstile's test key solves it in about a second, too fast to catch by
 * polling.
 */
async function watchOverlay(page: Page): Promise<void> {
    await page.addInitScript(() => {
        new MutationObserver((mutations) => {
            for (const mutation of mutations) {
                for (const node of mutation.addedNodes) {
                    if (node instanceof HTMLElement && node.classList.contains('uc-captcha-overlay')) {
                        // Kept across the navigation to the success page.
                        sessionStorage.setItem('ucOverlayShown', '1');
                    }
                }
            }
        }).observe(document, { childList: true, subtree: true });
    });
}

async function overlayWasShown(page: Page): Promise<boolean> {
    return page.evaluate(() => sessionStorage.getItem('ucOverlayShown') === '1');
}

/** Adds the product to the browser's cart from its page. */
async function addToCart(page: Page, product: Product): Promise<void> {
    await page.goto(storefrontUrl(product.urlPath));
    await page.locator('#product-addtocart-button').click();
    await expect(successMessages(page).first()).toBeVisible();
}

/** Luma's checkout as a guest, up to the payment step with check / money order selected. */
async function toPaymentStep(page: Page, email: string): Promise<void> {
    await page.goto(storefrontUrl('checkout/'));
    const shipping = page.locator('#co-shipping-form');

    await page.locator('#customer-email').fill(email);
    await shipping.locator('input[name="firstname"]').fill(ADDRESS.firstname);
    await shipping.locator('input[name="lastname"]').fill(ADDRESS.lastname);
    await shipping.locator('input[name="street[0]"]').fill(ADDRESS.street[0]);
    await shipping.locator('input[name="city"]').fill(ADDRESS.city);
    await shipping.locator('select[name="country_id"]').selectOption(ADDRESS.country_id);
    await shipping.locator('select[name="region_id"]').selectOption(String(ADDRESS.region_id));
    await shipping.locator('input[name="postcode"]').fill(ADDRESS.postcode);
    await shipping.locator('input[name="telephone"]').fill(ADDRESS.telephone);
    await page.locator('input[value="flatrate_flatrate"]').check();
    await page.locator('button[data-role="opc-continue"]').click();
    await page.locator('input#checkmo').check();
}

/** The active payment method's Place Order button. */
function placeOrderButton(page: Page): ReturnType<Page['locator']> {
    return page.locator('.payment-method._active button.action.primary.checkout');
}

/**
 * Luma's checkout, whose posts go through the web API with XHR: the page adds the token to the protected ones (place
 * order, coupon, the email step's AJAX login) with no checkout-specific code.
 */
export function defineCheckoutSpecs(options: Options = {}): void {
    const widget = options.widget ?? false;

    test.describe('Checkout', () => {
        test.beforeEach(async ({ api }) => {
            const forms = (await api.graphql<{ universalCaptchaConfig: { forms: { id: string }[] } }>(
                '{ universalCaptchaConfig { forms { id } } }',
            )).universalCaptchaConfig.forms.map((form) => form.id);

            for (const id of ['place_order', 'coupon_code', 'customer_login']) {
                if (!forms.includes(id)) {
                    throw new Error(`Form ${id} is not enabled: see the README's "End-to-end tests" (fixtures/forms-all-enabled.json).`);
                }
            }
        });

        test('places a guest order', async ({ page, seedProduct }) => {
            const product = await seedProduct();
            let header: string | undefined;

            page.on('request', (request) => {
                if (/payment-information$/.test(request.url()) && request.method() === 'POST') {
                    header = request.headers()[TOKEN_HEADER.toLowerCase()];
                }
            });
            await watchOverlay(page);
            await addToCart(page, product);
            await toPaymentStep(page, 'e2e-checkout@example.com');
            await placeOrderButton(page).click();

            await expect(page).toHaveURL(/checkout\/onepage\/success/, { timeout: 30_000 });
            expect(header, 'the token header on the order').toBeTruthy();
            expect(await overlayWasShown(page), 'the challenge overlay').toBe(widget);
        });

        test('shows the captcha error when the order is posted without a token', async ({ api, page, seedProduct }) => {
            const product = await seedProduct();
            const message = (await api.graphql<{ universalCaptchaConfig: { validation_failure_message: string } }>(
                '{ universalCaptchaConfig { validation_failure_message } }',
            )).universalCaptchaConfig.validation_failure_message;

            await page.route(/payment-information$/, (route) => {
                const headers = { ...route.request().headers() };

                delete headers[TOKEN_HEADER.toLowerCase()];
                void route.continue({ headers });
            });
            await addToCart(page, product);
            await toPaymentStep(page, 'e2e-checkout@example.com');
            await placeOrderButton(page).click();

            await expect(page.locator('.payment-method._active .message-error, .page.messages .message-error').first())
                .toContainText(message);
            await expect(page).not.toHaveURL(/checkout\/onepage\/success/);
        });

        test('applies a coupon in the checkout', async ({ page, seedProduct, seedCoupon }) => {
            const product = await seedProduct();
            const code = await seedCoupon();

            await addToCart(page, product);
            await toPaymentStep(page, 'e2e-checkout@example.com');
            await page.locator('#block-discount-heading').click();
            await page.locator('#discount-code').fill(code);
            await page.locator('#discount-form button.action-apply').click();

            await expect(page.locator('.payment-option-content .message-success, #discount-form ~ .message-success').first())
                .toContainText('Your coupon was successfully applied');
        });

        test('applies a coupon on the cart page', async ({ page, seedProduct, seedCoupon }) => {
            const product = await seedProduct();
            const code = await seedCoupon();

            await addToCart(page, product);
            await page.goto(storefrontUrl('checkout/cart/'));
            // Luma's collapsible block, Hyvä's <details>.
            await page.locator('#block-discount-heading, details.coupon-form summary').first().click();
            await page.locator('#coupon_code').fill(code);
            if (widget) {
                await expect(page.locator('#discount-coupon-form input[name="cf-turnstile-response"]'))
                    .toHaveValue(/.+/, { timeout: 30_000 });
            }
            await page.locator('#discount-coupon-form button[type="submit"]').first().click();

            await expect(successMessages(page).first()).toContainText(`You used coupon code "${code}"`);
            await expect(errorMessages(page)).toHaveCount(0);
        });

        // Magento 2.4.7+ offers the email step's login only with checkout/options/enable_guest_checkout_login (CI sets it).
        test('signs a customer in from the checkout\'s email step', async ({ page, seedCustomer, seedProduct, storefront }) => {
            const customer = await seedCustomer();
            const product = await seedProduct();

            await addToCart(page, product);
            await page.goto(storefrontUrl('checkout/'));
            await page.locator('#customer-email').fill(customer.email);
            await page.locator('#customer-password').fill(customer.password);
            await Promise.all([
                page.waitForResponse((response) => /customer\/ajax\/login/.test(response.url())),
                page.locator('.form-login button.action.login').first().click(),
            ]);
            await page.waitForLoadState('load');

            expect(await storefront.isSignedIn()).toBe(true);
        });
    });
}
