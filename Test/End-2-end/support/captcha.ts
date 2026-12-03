import { expect, type APIResponse, type Locator, type Page } from '@playwright/test';
import { storefrontUrl } from './env';

/** What PixelLabs\UniversalCaptcha\Block\Runtime::getConfigJson() hands the client runtime. */
export interface RuntimeConfig {
    markerField: string;
    tokenField: string;
    descriptor: {
        style: 'field' | 'widget' | 'invisible';
        token?: string;
        script?: string;
        global?: string;
        render?: Record<string, string>;
    };
    forms: { id: string; selector: string; marker: string }[];
    messages: { required: string; failed: string };
}

/** The start of the message AbstractValidate::reject() shows. */
export const SECURITY_ERROR = /Security validation error/;

/** The client runtime's URL, as served from pub/static in either mode. */
export const RUNTIME_SCRIPT = /PixelLabs_UniversalCaptcha\/js\/universal-captcha(\.min)?\.js/;

/** The runtime config the page was rendered with, or null when the module rendered nothing. */
export async function runtimeConfig(page: Page): Promise<RuntimeConfig | null> {
    const config = page.locator('#uc-captcha-config');

    if (!await config.count()) {
        return null;
    }

    return JSON.parse(await config.textContent() ?? 'null') as RuntimeConfig;
}

/**
 * The page's flash error messages: Luma marks them data-ui-id="message-error" (the admin data-ui-id="messages-message-
 * error"), Hyvä ui-id="message-error". Not by class: Hyvä forms keep a hidden .message.error box for their own
 * validation.
 */
export function errorMessages(page: Page): Locator {
    return page.locator('[data-ui-id="message-error"], [data-ui-id="messages-message-error"], [ui-id="message-error"]');
}

/** The page's flash success messages, on Luma and Hyvä. */
export function successMessages(page: Page): Locator {
    return page.locator('[data-ui-id="message-success"], [ui-id="message-success"]');
}

/**
 * Posts a form the way a bot does: straight to its action, without running the page's JavaScript, and so
 * without the runtime's token unless one is given. The form key is read from the form page first (that's
 * Magento's CSRF protection, not the captcha's), and the post shares the page's cookies, so the message the
 * observer sets shows on the next page the browser opens.
 *
 * @param formPage Where the form is, e.g. 'customer/account/login/'.
 * @param action The form's action, e.g. 'customer/account/loginPost/'.
 */
export async function postLikeABot(
    page: Page,
    formPage: string,
    action: string,
    fields: Record<string, string>,
): Promise<APIResponse> {
    await page.goto(storefrontUrl(formPage));
    const formKey = await page.locator('input[name="form_key"]').first().inputValue();

    expect(formKey, `no form key on ${formPage}`).not.toBe('');

    return page.request.post(storefrontUrl(action), {
        form: { form_key: formKey, ...fields },
        maxRedirects: 0,
    });
}

/** A token with the KISS provider's shape, signed with a key that isn't the store's. */
export const FORGED_KISS_TOKEN = `kiss.${'0'.repeat(64)}`;
