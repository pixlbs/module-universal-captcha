import { type APIResponse } from '@playwright/test';
import { readGraphQl, TOKEN_HEADER, type MagentoApi } from './api';
import { env } from './env';
import { readyGraphQlGuestCart, readyRestGuestCart, restPaymentInformation } from './cart';
import { CUSTOMER_PASSWORD, expect, test } from './fixtures';

interface Options {
    /** A token the provider rejects, when the project's provider can be given one (Turnstile's test secret takes any). */
    forgedToken?: string;
}

/** The forms whose web API operations the specs call; CI enables them all (fixtures/forms-all-enabled.json). */
const API_FORMS = ['customer_login', 'customer_create', 'customer_forgot_password', 'contact', 'newsletter', 'place_order', 'coupon_code'];

interface Config {
    provider: string;
    token: string | null;
    validation_failure_message: string;
    forms: { id: string; mutations: string[] }[];
}

async function config(api: MagentoApi): Promise<Config> {
    return (await api.graphql<{ universalCaptchaConfig: Config }>(
        '{ universalCaptchaConfig { provider token validation_failure_message forms { id mutations } } }',
    )).universalCaptchaConfig;
}

async function errorsOf(response: APIResponse): Promise<string[]> {
    const body = await readGraphQl(response, '(see the test)');

    return (body.errors ?? []).map((error) => error.message);
}

/**
 * What PixelLabs_UniversalCaptcha asks of web API clients, as core reCAPTCHA: operations of enabled forms need a
 * token in the X-Captcha-Token header, over REST and GraphQL; SOAP is for integrations only. In the browser, the page adds
 * it to fetch/XHR calls itself.
 */
export function defineApiSpecs(options: Options = {}): void {
    test.describe('Web API', () => {
        let message = '';
        let token = '';

        test.beforeEach(async ({ api }) => {
            const current = await config(api);
            const missing = API_FORMS.filter((id) => !current.forms.some((form) => form.id === id));

            if (missing.length) {
                throw new Error(
                    `Forms not enabled: ${missing.join(', ')}. Enable every form for the API specs, see the README's`
                    + ' "End-to-end tests" (fixtures/forms-all-enabled.json).',
                );
            }
            message = current.validation_failure_message;
            token = await api.captchaToken();
        });

        test.describe('REST', () => {
            test('issues a customer token only with a token', async ({ api, seedCustomer }) => {
                const customer = await seedCustomer();
                const credentials = { username: customer.email, password: customer.password };

                const without = await api.rest('POST', 'integration/customer/token', credentials);

                expect(without.status()).toBe(400);
                expect((await without.json() as { message: string }).message).toBe(message);
                const withToken = await api.rest('POST', 'integration/customer/token', credentials, { [TOKEN_HEADER]: token });

                expect(withToken.status()).toBe(200);
                expect(await withToken.json()).toMatch(/^\S+$/);
            });

            if (options.forgedToken) {
                const forged = options.forgedToken;

                test('rejects a forged token', async ({ api, seedCustomer }) => {
                    const customer = await seedCustomer();
                    const response = await api.rest('POST', 'integration/customer/token', {
                        username: customer.email,
                        password: customer.password,
                    }, { [TOKEN_HEADER]: forged });

                    expect(response.status()).toBe(400);
                });
            }

            test('creates an account only with a token', async ({ api, uniqueEmail }) => {
                const body = { customer: { email: uniqueEmail, firstname: 'E2E', lastname: 'Rest' }, password: CUSTOMER_PASSWORD };

                expect((await api.rest('POST', 'customers', body)).status()).toBe(400);
                const created = await api.rest('POST', 'customers', body, { [TOKEN_HEADER]: token });

                expect(created.status()).toBe(200);
                await api.deleteCustomer((await created.json() as { id: number }).id);
            });

            test('sends a password reset email only with a token', async ({ api, seedCustomer }) => {
                const customer = await seedCustomer();
                const body = { email: customer.email, template: 'email_reset', websiteId: 1 };

                const without = await api.rest('PUT', 'customers/password', body);

                expect(without.status()).toBe(400);
                expect((await without.json() as { message: string }).message).toBe(message);
                // Magento limits reset requests per IP and email, which a rerun hits: only the captcha's answer is
                // checked.
                const withToken = await api.rest('PUT', 'customers/password', body, { [TOKEN_HEADER]: token });

                expect((await withToken.json() as { message?: string }).message).not.toBe(message);
            });

            test('applies a coupon to a guest cart only with a token', async ({ api, seedProduct, seedCoupon }) => {
                const product = await seedProduct();
                const code = await seedCoupon();
                const cartId = await readyRestGuestCart(api, product.sku);

                expect((await api.rest('PUT', `guest-carts/${cartId}/coupons/${code}`)).status()).toBe(400);
                expect((await api.rest('PUT', `guest-carts/${cartId}/coupons/${code}`, undefined, { [TOKEN_HEADER]: token })).status())
                    .toBe(200);
            });

            test('places a guest order only with a token', async ({ api, seedProduct }) => {
                const product = await seedProduct();
                const cartId = await readyRestGuestCart(api, product.sku);
                const path = `guest-carts/${cartId}/payment-information`;

                const without = await api.rest('POST', path, restPaymentInformation());

                expect(without.status()).toBe(400);
                expect((await without.json() as { message: string }).message).toBe(message);
                const placed = await api.rest('POST', path, restPaymentInformation(), { [TOKEN_HEADER]: token });

                expect(placed.status(), await placed.text()).toBe(200);
                expect(await placed.json()).toMatch(/^\d+$/);
            });

            test('asks nothing of operations no form protects', async ({ api }) => {
                expect((await api.rest('GET', 'directory/countries/US')).status()).toBe(200);
            });
        });

        test.describe('SOAP', () => {
            test('refuses a protected operation to anyone but an integration', async ({ api }) => {
                const services = 'integrationCustomerTokenServiceV1';
                const response = await api.guest.post(`soap/default?services=${services}`, {
                    headers: { 'Content-Type': 'application/soap+xml; charset=utf-8' },
                    data: '<?xml version="1.0" encoding="UTF-8"?>'
                        + '<env:Envelope xmlns:env="http://www.w3.org/2003/05/soap-envelope"'
                        + ` xmlns:ns1="${new URL(`soap/default?services=${services}`, env.baseURL).toString()}">`
                        + `<env:Body><ns1:${services}CreateCustomerAccessTokenRequest>`
                        + '<username>nobody-e2e@example.com</username><password>Wrong-password-1</password>'
                        + `</ns1:${services}CreateCustomerAccessTokenRequest></env:Body></env:Envelope>`,
                });

                expect(await response.text()).toContain('Operation is available only to integrations');
            });
        });

        test.describe('GraphQL', () => {
            const generateToken = 'mutation ($email: String!, $password: String!) {'
                + ' generateCustomerToken(email: $email, password: $password) { token } }';

            test('issues a customer token only with a token', async ({ api, seedCustomer }) => {
                const customer = await seedCustomer();
                const variables = { email: customer.email, password: customer.password };

                expect(await errorsOf(await api.graphqlRaw(generateToken, variables))).toEqual([message]);
                expect(await errorsOf(await api.graphqlRaw(generateToken, variables, { [TOKEN_HEADER]: token }))).toEqual([]);
            });

            test('creates an account only with a token', async ({ api, uniqueEmail }) => {
                const create = 'mutation ($email: String!, $password: String!) { createCustomerV2(input: {'
                    + ' firstname: "E2E", lastname: "GraphQl", email: $email, password: $password }) { customer { email } } }';
                const variables = { email: uniqueEmail, password: CUSTOMER_PASSWORD };

                expect(await errorsOf(await api.graphqlRaw(create, variables))).toEqual([message]);
                try {
                    expect(await errorsOf(await api.graphqlRaw(create, variables, { [TOKEN_HEADER]: token }))).toEqual([]);
                } finally {
                    const customer = await api.findCustomer(uniqueEmail);

                    if (customer) {
                        await api.deleteCustomer(customer.id);
                    }
                }
            });

            test('sends a password reset email only with a token', async ({ api, seedCustomer }) => {
                const customer = await seedCustomer();
                const reset = `mutation { requestPasswordResetEmail(email: "${customer.email}") }`;

                expect(await errorsOf(await api.graphqlRaw(reset))).toEqual([message]);
                // Magento limits reset requests per IP (the REST spec's counts), so only the captcha's answer is checked.
                expect(await errorsOf(await api.graphqlRaw(reset, {}, { [TOKEN_HEADER]: token }))).not.toContain(message);
            });

            // With a token, what follows is Magento's: the store may not send emails, so only the captcha's answer
            // is checked.
            for (const [name, mutation] of [
                ['contactUs', 'mutation { contactUs(input: { email: "e2e@example.com", name: "E2E", comment: "E2E" }) { status } }'],
                ['subscribeEmailToNewsletter', 'mutation { subscribeEmailToNewsletter(email: "e2e-news@example.com") { status } }'],
            ] as const) {
                test(`asks ${name} for a token`, async ({ api }) => {
                    expect(await errorsOf(await api.graphqlRaw(mutation))).toEqual([message]);
                    expect(await errorsOf(await api.graphqlRaw(mutation, {}, { [TOKEN_HEADER]: token }))).not.toContain(message);
                });
            }

            test('applies a coupon only with a token', async ({ api, seedProduct, seedCoupon }) => {
                const product = await seedProduct();
                const code = await seedCoupon();
                const cartId = await readyGraphQlGuestCart(api, product.sku);
                const apply = `mutation { applyCouponToCart(input: { cart_id: "${cartId}", coupon_code: "${code}" }) { cart { id } } }`;

                expect(await errorsOf(await api.graphqlRaw(apply))).toEqual([message]);
                expect(await errorsOf(await api.graphqlRaw(apply, {}, { [TOKEN_HEADER]: token }))).toEqual([]);
            });

            test('places an order only with a token', async ({ api, seedProduct }) => {
                const product = await seedProduct();
                const cartId = await readyGraphQlGuestCart(api, product.sku);
                const place = `mutation { placeOrder(input: { cart_id: "${cartId}" }) { orderV2 { number } } }`;

                expect(await errorsOf(await api.graphqlRaw(place))).toEqual([message]);
                expect(await errorsOf(await api.graphqlRaw(place, {}, { [TOKEN_HEADER]: token }))).toEqual([]);
            });

            test('answers the configuration queries without a token', async ({ api, page }) => {
                await page.goto('customer/account/login/');
                const runtime = JSON.parse(await page.locator('#uc-captcha-config').textContent() ?? '{}') as {
                    descriptor: { style: string; token?: string };
                };
                const current = await config(api);

                expect(current.token ?? undefined).toBe(runtime.descriptor.token);
                expect(current.forms.find((form) => form.id === 'customer_login')?.mutations).toEqual(['generateCustomerToken']);

                const login = await api.graphql<{ universalCaptchaFormConfig: { is_enabled: boolean } }>(
                    '{ universalCaptchaFormConfig(formId: "customer_login") { is_enabled } }',
                );
                const unknown = await api.graphql<{ universalCaptchaFormConfig: { is_enabled: boolean } }>(
                    '{ universalCaptchaFormConfig(formId: "no_such_form") { is_enabled } }',
                );

                expect(login.universalCaptchaFormConfig.is_enabled).toBe(true);
                expect(unknown.universalCaptchaFormConfig.is_enabled).toBe(false);
            });
        });

        test.describe('In the browser', () => {
            // A storefront page's own fetch() calls get the token from the page: no theme code is needed.
            test('adds the token to a protected fetch() GraphQL mutation', async ({ page, seedCustomer }) => {
                const customer = await seedCustomer();

                await page.goto('customer/account/login/');
                const errors = await page.evaluate(async (credentials) => {
                    const response = await fetch('/graphql', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            query: 'mutation ($email: String!, $password: String!) { generateCustomerToken(email: $email, password: $password) { token } }',
                            variables: credentials,
                        }),
                    });
                    const body = await response.json() as { errors?: { message: string }[] };

                    return (body.errors ?? []).map((error) => error.message);
                }, { email: customer.email, password: customer.password });

                expect(errors).toEqual([]);
            });

            test('leaves requests no form declares untouched', async ({ page }) => {
                const headers: Record<string, string>[] = [];

                page.on('request', (request) => {
                    if (request.url().includes('/graphql')) {
                        headers.push(request.headers());
                    }
                });
                await page.goto('customer/account/login/');
                await page.evaluate(() => fetch('/graphql', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ query: '{ storeConfig { store_code } }' }),
                }));

                expect(headers).toHaveLength(1);
                expect(headers[0][TOKEN_HEADER.toLowerCase()]).toBeUndefined();
            });
        });
    });
}
