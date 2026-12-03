import { request, type APIRequestContext, type APIResponse } from '@playwright/test';
import { env } from './env';

export interface Customer {
    id: number;
    email: string;
    firstname: string;
    lastname: string;
}

export interface Product {
    id: number;
    sku: string;
    name: string;
    price: number;
    /** The product page's path, e.g. 'e2e-product-xyz.html'. */
    urlPath: string;
}

interface SearchResult<T> {
    items: T[];
}

/** The header the module reads tokens from. */
export const TOKEN_HEADER = 'X-Captcha-Token';

/** The token Cloudflare Turnstile's test site key yields, which its test secret accepts. */
const TURNSTILE_TEST_TOKEN = 'XXXX.DUMMY.TOKEN.XXXX';

/**
 * Magento's REST and GraphQL APIs: as the e2e admin user, to seed and clean up customers, products and coupons,
 * and as a guest, for the specs that check what the module asks of web API clients.
 *
 * Creating a customer through the API needs a captcha token when customer_create is enabled, even with an admin
 * token, as with core reCAPTCHA (only integrations are let through): seeding sends one.
 */
export class MagentoApi {
    private constructor(
        private readonly admin: APIRequestContext,
        readonly guest: APIRequestContext,
    ) {}

    static async create(): Promise<MagentoApi> {
        const guest = await request.newContext({ baseURL: env.baseURL, ignoreHTTPSErrors: true });
        const response = await guest.post('rest/V1/integration/admin/token', {
            data: { username: env.adminUser, password: env.adminPassword },
        });

        if (!response.ok()) {
            throw new Error(`Admin REST token for "${env.adminUser}" failed: ${response.status()} ${await response.text()}`);
        }
        const token = (await response.json()) as string;

        return new MagentoApi(await request.newContext({
            baseURL: env.baseURL,
            ignoreHTTPSErrors: true,
            extraHTTPHeaders: { Authorization: `Bearer ${token}` },
        }), guest);
    }

    /**
     * A token the store's storefront provider accepts: KISS's (from the universalCaptchaConfig query), or the one
     * Turnstile's test keys yield. Other providers can't be passed by a script.
     */
    async captchaToken(): Promise<string> {
        const config = (await this.graphql<{ universalCaptchaConfig: { provider: string; token: string | null } }>(
            '{ universalCaptchaConfig { provider token } }',
        )).universalCaptchaConfig;

        if (config.provider === 'kiss' && config.token) {
            return config.token;
        }
        if (config.provider === 'turnstile') {
            return TURNSTILE_TEST_TOKEN;
        }
        throw new Error(`No test token for the "${config.provider}" provider: run the kiss or turnstile project.`);
    }

    /** Runs a GraphQL query as a guest and returns its data, failing on errors. */
    async graphql<T>(query: string, variables: Record<string, unknown> = {}, headers: Record<string, string> = {}): Promise<T> {
        const body = await readGraphQl<T>(await this.graphqlRaw(query, variables, headers), query);

        if (body.errors?.length) {
            throw new Error(`GraphQL: ${body.errors.map((error) => error.message).join('; ')}`);
        }

        return body.data;
    }

    graphqlRaw(query: string, variables: Record<string, unknown> = {}, headers: Record<string, string> = {}): Promise<APIResponse> {
        return this.guest.post('graphql', { data: { query, variables }, headers });
    }

    /** A REST call as a guest, returned as is. */
    rest(method: string, path: string, data?: unknown, headers: Record<string, string> = {}): Promise<APIResponse> {
        return this.guest.fetch(`rest/V1/${path}`, { method, data, headers });
    }

    async createCustomer(customer: Omit<Customer, 'id'>, password: string): Promise<Customer> {
        return this.call<Customer>('POST', 'customers', { customer, password }, { [TOKEN_HEADER]: await this.captchaToken() });
    }

    async findCustomer(email: string): Promise<Customer | undefined> {
        const query = new URLSearchParams({
            'searchCriteria[filterGroups][0][filters][0][field]': 'email',
            'searchCriteria[filterGroups][0][filters][0][value]': email,
            'searchCriteria[filterGroups][0][filters][0][conditionType]': 'eq',
        });

        return (await this.call<SearchResult<Customer>>('GET', `customers/search?${query}`)).items[0];
    }

    async deleteCustomer(id: number): Promise<void> {
        await this.call('DELETE', `customers/${id}`);
    }

    /** A simple product in stock on the default website, at $10. */
    async createProduct(sku: string): Promise<Product> {
        const product = await this.call<{ id: number; sku: string; name: string; price: number }>('POST', 'products', {
            product: {
                sku,
                name: `E2E ${sku}`,
                attribute_set_id: 4,
                price: 10,
                status: 1,
                visibility: 4,
                type_id: 'simple',
                weight: 1,
                extension_attributes: {
                    website_ids: [1],
                    stock_item: { qty: 100, is_in_stock: true },
                },
                custom_attributes: [{ attribute_code: 'url_key', value: sku }],
            },
        });

        return { ...product, urlPath: `${sku}.html` };
    }

    async deleteProduct(sku: string): Promise<void> {
        await this.call('DELETE', `products/${encodeURIComponent(sku)}`);
    }

    /** A cart price rule taking $1 off, with one coupon code; resolves to the rule id. */
    async createCoupon(code: string): Promise<number> {
        const rule = await this.call<{ rule_id: number }>('POST', 'salesRules', {
            rule: {
                name: `E2E ${code}`,
                website_ids: [1],
                customer_group_ids: [0, 1, 2, 3],
                is_active: true,
                coupon_type: 'SPECIFIC_COUPON',
                simple_action: 'cart_fixed',
                discount_amount: 1,
                stop_rules_processing: false,
            },
        });

        await this.call('POST', 'coupons', { coupon: { rule_id: rule.rule_id, code, is_primary: true } });

        return rule.rule_id;
    }

    async deleteRule(id: number): Promise<void> {
        await this.call('DELETE', `salesRules/${id}`);
    }

    async dispose(): Promise<void> {
        await this.admin.dispose();
        await this.guest.dispose();
    }

    private async call<T>(method: string, path: string, data?: unknown, headers: Record<string, string> = {}): Promise<T> {
        const response = await this.admin.fetch(`rest/V1/${path}`, { method, data, headers });

        if (!response.ok()) {
            throw new Error(`${method} ${path}: ${response.status()} ${await response.text()}`);
        }

        return (await response.json()) as T;
    }
}

/**
 * A GraphQL response's JSON; anything else (a gateway error page) fails with its status and the query, not a JSON
 * syntax error.
 */
export async function readGraphQl<T>(response: APIResponse, query: string): Promise<{ data: T; errors?: { message: string }[] }> {
    const text = await response.text();

    try {
        return JSON.parse(text) as { data: T; errors?: { message: string }[] };
    } catch {
        throw new Error(`GraphQL answered ${response.status()} to ${query.slice(0, 80)}: ${text.slice(0, 200)}`);
    }
}
