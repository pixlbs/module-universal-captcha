import { expect } from '@playwright/test';
import { type MagentoApi } from './api';

/** A US address Magento's default checkout accepts (flat rate shipping, check / money order). */
export const ADDRESS = {
    firstname: 'E2E',
    lastname: 'Guest',
    street: ['1 Test Street'],
    city: 'Austin',
    region: 'Texas',
    region_id: 57,
    region_code: 'TX',
    postcode: '73301',
    country_id: 'US',
    country_code: 'US',
    telephone: '5555555555',
};

/**
 * A guest cart over REST, with the product, a shipping address and flat rate shipping: ready for
 * savePaymentInformationAndPlaceOrder, the operation place_order protects.
 */
export async function readyRestGuestCart(api: MagentoApi, sku: string): Promise<string> {
    const cartId = (await (await api.rest('POST', 'guest-carts')).json()) as string;
    const { region_code: _code, country_code: _country, ...address } = ADDRESS;

    await expectOk(api.rest('POST', `guest-carts/${cartId}/items`, { cartItem: { sku, qty: 1, quote_id: cartId } }));
    await expectOk(api.rest('POST', `guest-carts/${cartId}/shipping-information`, {
        addressInformation: {
            shipping_address: { ...address, email: 'e2e-guest@example.com' },
            billing_address: { ...address, email: 'e2e-guest@example.com' },
            shipping_carrier_code: 'flatrate',
            shipping_method_code: 'flatrate',
        },
    }));

    return cartId;
}

/** The same over GraphQL, ready for placeOrder. */
export async function readyGraphQlGuestCart(api: MagentoApi, sku: string): Promise<string> {
    const cartId = (await api.graphql<{ createEmptyCart: string }>('mutation { createEmptyCart }')).createEmptyCart;
    const address = `{ firstname: "${ADDRESS.firstname}", lastname: "${ADDRESS.lastname}", street: ["${ADDRESS.street[0]}"],`
        + ` city: "${ADDRESS.city}", region: "${ADDRESS.region_code}", region_id: ${ADDRESS.region_id},`
        + ` postcode: "${ADDRESS.postcode}", country_code: "${ADDRESS.country_code}", telephone: "${ADDRESS.telephone}",`
        + ' save_in_address_book: false }';

    await api.graphql(`mutation { addSimpleProductsToCart(input: { cart_id: "${cartId}", cart_items: [{ data: { quantity: 1, sku: "${sku}" } }] }) { cart { id } } }`);
    await api.graphql(`mutation { setGuestEmailOnCart(input: { cart_id: "${cartId}", email: "e2e-guest@example.com" }) { cart { id } } }`);
    await api.graphql(`mutation { setShippingAddressesOnCart(input: { cart_id: "${cartId}", shipping_addresses: [{ address: ${address} }] }) { cart { id } } }`);
    await api.graphql(`mutation { setBillingAddressOnCart(input: { cart_id: "${cartId}", billing_address: { address: ${address} } }) { cart { id } } }`);
    await api.graphql(`mutation { setShippingMethodsOnCart(input: { cart_id: "${cartId}", shipping_methods: [{ carrier_code: "flatrate", method_code: "flatrate" }] }) { cart { id } } }`);
    await api.graphql(`mutation { setPaymentMethodOnCart(input: { cart_id: "${cartId}", payment_method: { code: "checkmo" } }) { cart { id } } }`);

    return cartId;
}

/** The REST payload that places a guest cart's order with check / money order. */
export function restPaymentInformation(): Record<string, unknown> {
    const { region_code: _code, country_code: _country, ...address } = ADDRESS;

    return {
        email: 'e2e-guest@example.com',
        paymentMethod: { method: 'checkmo' },
        billingAddress: { ...address, email: 'e2e-guest@example.com' },
    };
}

async function expectOk(response: ReturnType<MagentoApi['rest']>): Promise<void> {
    const resolved = await response;

    expect(resolved.ok(), `${resolved.url()}: ${resolved.status()} ${await resolved.text()}`).toBe(true);
}
