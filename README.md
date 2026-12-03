# PixelLabs_UniversalCaptcha

Universal, provider-agnostic captcha for any Magento 2 / Mage-OS form, on any theme (Luma, Hyvä, headless).

- **Any form, in a few lines.** A module declares a form in `etc/universal_captcha.xml`: where the browser runtime
  attaches (a CSS selector), and the requests the server requires a token on.
- **Every way in.** Form posts, AJAX and `fetch` calls, REST, SOAP and GraphQL: a bot can't skip the form by calling
  the endpoint behind it.
- **Theme agnostic.** One small vanilla runtime, loaded on the first interaction with a protected form. It attaches
  to forms by selector, also when they render late (Alpine, Magewire). It adds the token to the page's own
  `fetch`/XHR calls, so checkouts and AJAX logins need no theme code.
- **Four providers**, one per area:

  | Provider             | How it works                             | Needs                 |
  |----------------------|------------------------------------------|-----------------------|
  | KISS                 | A signed field set by JavaScript         | Nothing (the default) |
  | Cloudflare Turnstile | Widget                                   | Site key, secret key  |
  | Google reCAPTCHA v3  | Invisible, score based                   | Site key, secret key  |
  | hCaptcha             | Widget                                   | Site key, secret key  |

  KISS is a zero-configuration fallback, not a strong captcha: see "Known issues".

## Installation

```
composer require pixellabs/module-universal-captcha
bin/magento module:enable PixelLabs_UniversalCaptcha
bin/magento setup:upgrade
```

PHP 8.2 to 8.5; Magento Open Source 2.4.7 to 2.4.9 (`magento/framework` 103.0.7 to 103.0.9), Mage-OS 1.x to 4.x.

If Magento reCAPTCHA (Stores > Configuration > Security > Google reCAPTCHA) protects the same forms, switch it off
there: two captchas on one form ask the visitor twice.

## Configuration

**Stores > Configuration > Security > Universal Captcha**

- **Frontend Provider**, **Admin Provider**, and each provider's keys and look (theme, language, size).
- **Protected Forms**: every declared form, its selector and protected requests, with a Yes/No per form. A form
  with no protected request is marked: it is only checked through its signed marker, which a bot can leave out.
- **Debug Logging**: every verification to `var/log/universal_captcha.log`. Rejections, provider outages and
  configuration errors are always logged.
- **Web API failure messages**, answered to REST and GraphQL clients.

Forms are on unless their definition says otherwise. Customer account edit, resend confirmation email, share wish
list, coupon code and place order are off by default.

After switching a form or the provider, flush the full page cache. Cached pages keep the configuration they were
rendered with.

## Protect any form

In your module's `etc/universal_captcha.xml`:

```xml
<config xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
        xsi:noNamespaceSchemaLocation="urn:magento:module:PixelLabs_UniversalCaptcha:etc/universal_captcha.xsd">
    <form id="acme_quote" area="frontend">
        <label>Request a Quote</label>
        <selector>#acme-quote-form</selector>
        <request match="acme/quote/post"/>
        <request match="POST /V1/acme/quotes"/>
        <request match="graphql:submitAcmeQuote"/>
    </form>
</config>
```

Then `bin/magento cache:clean config`. That's all: the runtime attaches to `#acme-quote-form`, and the server
refuses the three requests without a valid token.

- **`selector`**: where the runtime attaches in the browser, comma separated for several themes. Without one, forms
  carrying `data-uc-form="acme_quote"` are attached, so a template you control can opt in by markup alone.
- **`request match`**: what the server requires a token on, one per element:

  | Kind                 | Syntax                                     | Matched on |
  |----------------------|--------------------------------------------|------------|
  | Form post or AJAX    | `acme/quote/post` (`*` within a part: `acme/quote/*post`) | The dispatched route, `frontName/controller/action`, whatever URL led there |
  | REST route           | `POST /V1/acme/quotes` (as in `webapi.xml`, `:param` included) | The matched route; on SOAP, the same service method (integrations only) |
  | GraphQL mutation     | `graphql:submitAcmeQuote`                  | The mutation's field name |
  | Event                | `event:acme_quote_submit_before`           | The current request, when the event is dispatched; your module's `events.xml` points the event to `PixelLabs\UniversalCaptcha\Observer\ValidateEvent` |
  | Controller class     | `controller:Acme\Quote\Controller\Post`    | The action class or a subclass |

- **`enabled="false"`**: off until the admin switches it on.
- Files merge by form id: a module can add requests to a built-in form, or switch it off by default, by declaring a
  form with the same id. A request is removed with `<request match="…" disabled="true"/>`.

To find what to declare, `bin/magento universal-captcha:forms` lists every form with its requests, and
`bin/magento universal-captcha:forms --scan https://shop.test/some-page/` lists a page's forms with their action
routes, and prints the XML for those nothing covers.

The `forms` argument of `PixelLabs\UniversalCaptcha\Model\Form\FormRegistry` in `di.xml` (label, area, selector,
controller) is still read, on top of the XML.

### Headless and API clients

Protected REST routes and GraphQL mutations need the token in the `X-Captcha-Token` header. Integrations
(integration tokens) are never asked. A headless storefront reads what to render and send from GraphQL:

```graphql
{ universalCaptchaConfig { is_enabled provider style script_url site_key token header_name forms { id mutations } } }
{ universalCaptchaFormConfig(formId: "customer_login") { is_enabled } }
```

For KISS, `token` is the value to send; for the other providers, render `script_url` with `site_key` and send the
token the widget gives.

### Widgets for requests without a form

Turnstile and hCaptcha render a widget. A form gets it inside, before its submit button. A request without a form
(a checkout placing an order) shows it in a small overlay when the request is made. A theme that wants it inline
places `<div data-uc-for="place_order"></div>` (the form id) where it should show.

## Development

```
composer update
composer test            # PHPUnit, PHPStan (level 8), PHP-CS-Fixer, PHPCS
```

The unit tests run standalone: `Test/Unit/bootstrap.php` generates the `*Factory` classes they mock. PHPCS reports
Magento's docblock warnings without failing on them; errors fail.

The integration tests in `Test/Integration` need a full install with a database. Run them from the store's
`dev/tests/integration`, with a test suite pointing at `vendor/pixellabs/module-universal-captcha/Test/Integration`.
They check the module's wiring, and that every built-in path, REST route and GraphQL mutation exists.

### End-to-end tests

`Test/End-2-end` is a [Playwright](https://playwright.dev) suite run against a live store. In the storefront and
the admin, it submits the protected forms in a real browser (they must go through), posts them like a bot (without
a token or with a forged one; they must be refused), and calls the REST, SOAP and GraphQL APIs. It also places
orders and applies coupons through Luma's checkout, and checks the admin configuration.

It has one project per provider configuration: `kiss`, the module's defaults, and `turnstile`, with
[Cloudflare's test keys](https://developers.cloudflare.com/turnstile/troubleshooting/testing/), which always pass
(needs outbound internet).

The store needs an admin user the suite signs in as, with no two-factor authentication, and some settings:

```
bin/magento admin:user:create --admin-user=e2e_admin --admin-password=E2eAdminPassword1 \
    --admin-email=e2e@example.com --admin-firstname=E2E --admin-lastname=Admin
bin/magento config:set admin/security/use_form_key 0          # the specs open admin pages by URL
bin/magento config:set admin/captcha/enable 0                 # Magento's image captcha after failed logins
bin/magento config:set checkout/options/enable_guest_checkout_login 1   # the checkout email step's login
bin/magento config:set universal_captcha/general/forms "$(cat Test/End-2-end/fixtures/forms-all-enabled.json)"
bin/magento indexer:set-mode realtime                         # seeded products saleable without cron
```

Then, from `Test/End-2-end`:

```
npm ci
npx playwright install chromium
BASE_URL=https://store.test/ npx playwright test --project=kiss
```

For the `turnstile` project, switch the store first, and back afterwards:

```
bin/magento config:set universal_captcha/general/frontend_provider turnstile
bin/magento config:set universal_captcha/turnstile/site_key 1x00000000000000000000AA
bin/magento config:set universal_captcha/turnstile/secret_key 1x0000000000000000000000000000000AA
bin/magento cache:flush
BASE_URL=https://store.test/ npx playwright test --project=turnstile
```

| Variable            | Default              | |
|---------------------|----------------------|-|
| `BASE_URL`          | `http://localhost/`  | The storefront's base URL. |
| `ADMIN_PATH`        | `admin`              | The admin's front name. |
| `ADMIN_USER`        | `e2e_admin`          | |
| `ADMIN_PASSWORD`    | `E2eAdminPassword1`  | |
| `E2E_CHROMIUM_PATH` |                      | A Chromium to use instead of Playwright's, e.g. `/usr/bin/chromium` on Alpine. |

Customers, products and coupons are seeded through the REST API and deleted afterwards. A test marked
`test.fail()` documents a known bug: it passes while the bug is there, and fails once it is fixed, to have its marker
removed.

### CI

- `.github/workflows/check-extension.yaml`:
  - `composer audit`;
  - PHPStan, PHP-CS-Fixer and PHPCS on PHP 8.2 to 8.5;
  - the unit tests against each `magento/framework` release allowed;
  - graycoreio's check-extension workflow (installation, DI compilation, Magento's coding standard, unit and
    integration tests) on the latest Mage-OS and on Magento Open Source 2.4.7 with PHP 8.2.
- `.github/workflows/end-2-end.yml`: both end-to-end projects against stores built from the
  [magento2-in-a-box](https://github.com/controlaltdelete-nl/magento2-in-a-box) images:
  - Magento Open Source 2.4.7 (PHP 8.2, production mode);
  - 2.4.9 (PHP 8.4, developer mode);
  - the newest Mage-OS (production mode, with Magento reCAPTCHA disabled);
  - the newest Mage-OS on Hyvä (production mode): the default theme and its Luma checkout fallback, installed from
    Hyvä's GitHub repositories.

### Releases

[release-please](https://github.com/googleapis/release-please) reads the
[Conventional Commits](https://www.conventionalcommits.org/) on `main` and keeps a release pull request open, which
bumps `composer.json`'s version and `CHANGELOG.md`; merging it tags `vX.Y.Z`. `.github/workflows/release-please.yml`
needs a `RELEASE_PLEASE_TOKEN` secret (a token allowed to write contents and pull requests), so the release pull
request runs CI.

## Known issues

- **KISS's token is static.** It is signed once per install and printed in every page, so a bot that copies it from
  the HTML passes without running JavaScript. Use a real provider where bots matter. (A `test.fail()` end-to-end test
  covers it.)
- **Hyvä Checkout (Magewire)** places orders through Magewire's own endpoint, which is neither a form post nor a web
  API call: `place_order` doesn't cover it.
