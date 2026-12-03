import { expect, type Locator, type Page } from '@playwright/test';
import { storefrontUrl } from '../env';

/**
 * The customer forms the module protects by default, on Luma and Hyvä.
 */
export class Storefront {
    constructor(readonly page: Page) {}

    loginForm(): Locator {
        // Hyvä's id, Luma's; Luma's in its login container, as its authentication popup has a #login-form too.
        return this.page.locator('#customer-login-form, .login-container #login-form');
    }

    async openLogin(): Promise<void> {
        await this.page.goto(storefrontUrl('customer/account/login/'));
        await expect(this.loginForm()).toBeVisible();
    }

    /** Types the credentials like a visitor, which focuses the form and so loads the runtime first. */
    async fillLogin(email: string, password: string): Promise<void> {
        await this.loginForm().locator('input[name="login[username]"]').fill(email);
        await this.loginForm().locator('input[name="login[password]"]').fill(password);
    }

    /**
     * Clicks the form's button and waits for its POST: the captcha runtime holds the submit back until it has a
     * token, then submits again.
     */
    async submit(form: Locator): Promise<void> {
        await Promise.all([
            this.page.waitForResponse(
                (response) => response.request().method() === 'POST' && response.request().isNavigationRequest(),
            ),
            form.locator('button[type="submit"]').click(),
        ]);
        await this.page.waitForLoadState('load');
    }

    async submitLogin(): Promise<void> {
        await this.submit(this.loginForm());
    }

    async openRegistration(): Promise<Locator> {
        await this.page.goto(storefrontUrl('customer/account/create/'));
        const form = this.page.locator('form.form-create-account');

        await expect(form).toBeVisible();

        return form;
    }

    /** Whether the browser's session is a signed in customer's: the account page lets it in. */
    async isSignedIn(): Promise<boolean> {
        await this.page.goto(storefrontUrl('customer/account/'));

        return !this.page.url().includes('customer/account/login');
    }
}
