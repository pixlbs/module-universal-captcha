/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 *
 * Universal Captcha client runtime.
 *
 * Provider-agnostic (no RequireJS/Alpine dependency, and no knowledge of any specific captcha
 * service). It reads the JSON emitted by the Runtime block, auto-attaches to any matching form —
 * including third-party and late-rendered (Alpine/Magewire) forms — and intercepts submit so a
 * token is present before the form posts. Works alongside Hyva's `@submit.prevent="submitForm()"`.
 *
 * All provider behaviour comes from the server as a declarative `descriptor`; this core only
 * interprets it through a few generic strategies keyed by `descriptor.style`. Adding a provider is
 * a PHP concern — nothing here changes.
 */
(() => {
    'use strict';

    const configEl = document.getElementById('uc-captcha-config');
    if (!configEl) {
        return;
    }

    let config;
    try {
        config = JSON.parse(configEl.textContent);
    } catch {
        return;
    }
    if (!config?.forms?.length || !config.descriptor) {
        return;
    }

    const DESCRIPTOR = config.descriptor;
    const TOKEN_FIELD = config.tokenField;
    const MESSAGES = config.messages ?? {};
    const FIELD_SELECTOR = 'input:not([type="hidden"]):not([type="submit"]):not([type="button"])'
        + ':not([type="reset"]):not([type="image"]), select, textarea';
    const PROVIDER_TIMEOUT = 10000;
    const WIDGET_TIMEOUT = 15000;
    const UNAVAILABLE = { failed: true, getToken: () => null };

    // An invalid custom selector only drops its own form instead of breaking every form on the page.
    const FORMS = config.forms.filter(({ selector }) => {
        try {
            document.createDocumentFragment().querySelector(selector);
            return true;
        } catch {
            console.warn(`Universal captcha: ignoring invalid form selector "${selector}"`);
            return false;
        }
    });

    // Per-form state kept off the DOM so re-scans and framework re-renders stay clean.
    const attached = new WeakSet();
    const passthrough = new WeakSet();
    const pending = new WeakSet();
    const instances = new WeakMap();
    // Forms being re-submitted with their token: a framework handler that then calls form.submit() goes through.
    const tokenized = new WeakSet();

    // The submit() before ours: the page bootstrap's, which hands protected forms over to this runtime.
    const nativeSubmit = HTMLFormElement.prototype.submit;

    // ---------------------------------------------------------------------------------------------
    // Small DOM helpers
    // ---------------------------------------------------------------------------------------------

    const ensureHiddenField = (form, name, value) => {
        let input = form.querySelector(`input[data-uc-field="${name}"]`);
        if (!input) {
            input = Object.assign(document.createElement('input'), { type: 'hidden', name });
            input.setAttribute('data-uc-field', name);
            form.appendChild(input);
        }
        if (value !== undefined) {
            input.value = value;
        }
        return input;
    };

    const findAnchor = (form) => {
        const field = [...form.querySelectorAll(FIELD_SELECTOR)]
            .filter((el) => el.getClientRects().length)
            .pop();
        if (!field) {
            return null;
        }
        const wrapper = field.closest('.field, .admin__field');
        if (wrapper !== form && form.contains(wrapper)) {
            return wrapper;
        }
        let block = field;
        while (block.parentElement !== form) {
            block = block.parentElement;
        }
        return block;
    };

    const getContainer = (form) => {
        const placeholder = form.querySelector('[data-uc-captcha]');
        if (placeholder) {
            return placeholder;
        }
        const container = document.createElement('div');
        container.setAttribute('data-uc-captcha', '');
        container.className = 'uc-captcha';
        container.style.paddingTop = '12px';
        const anchor = findAnchor(form);
        if (anchor) {
            anchor.after(container);
        } else {
            form.appendChild(container);
        }
        return container;
    };

    const showError = (form, text) => {
        if (typeof window.dispatchMessages === 'function') {
            window.dispatchMessages([{ type: 'error', text }], 5000);
            return;
        }
        const container = getContainer(form);
        let note = container.parentNode.querySelector('[data-uc-error]');
        if (!note) {
            note = document.createElement('div');
            note.setAttribute('data-uc-error', '');
            note.className = 'uc-captcha-error';
            note.style.color = '#b91c1c';
            note.style.marginTop = '0.5rem';
            container.parentNode.insertBefore(note, container.nextSibling);
        }
        note.textContent = text;
    };

    const clearError = (form) => {
        const note = form.querySelector('[data-uc-captcha]')?.parentNode?.querySelector('[data-uc-error]');
        if (note) {
            note.textContent = '';
        }
    };

    const setSubmitDisabled = (form, disabled) => {
        for (const el of form.elements) {
            if (el.type === 'submit') {
                el.disabled = disabled;
            }
        }
    };

    // ---------------------------------------------------------------------------------------------
    // Provider script loading + readiness (driven purely by the descriptor, no provider names)
    // ---------------------------------------------------------------------------------------------

    const providerGlobal = () => (DESCRIPTOR.global ? window[DESCRIPTOR.global] : null);

    const isReady = () => {
        if (!DESCRIPTOR.script) {
            return true;
        }
        const api = providerGlobal();
        if (!api) {
            return false;
        }
        return DESCRIPTOR.style === 'invisible' ? !!api.execute : !!api.render;
    };

    const waitUntil = (predicate, timeout) => new Promise((resolve, reject) => {
        const deadline = Date.now() + timeout;
        const poll = () => {
            if (predicate()) {
                resolve();
            } else if (Date.now() >= deadline) {
                reject(new Error('Universal captcha: provider did not load in time'));
            } else {
                setTimeout(poll, 100);
            }
        };
        poll();
    });

    let readyPromise = null;

    const ensureReady = () => {
        if (!readyPromise) {
            readyPromise = new Promise((resolve, reject) => {
                if (isReady()) {
                    resolve();
                    return;
                }
                const origin = DESCRIPTOR.script.split('?')[0];
                if (!document.querySelector(`script[src^="${origin}"]`)) {
                    document.head.appendChild(Object.assign(document.createElement('script'), {
                        src: DESCRIPTOR.script,
                        async: true,
                        onerror: reject,
                    }));
                }
                waitUntil(isReady, PROVIDER_TIMEOUT).then(resolve, reject);
            });
        }
        return readyPromise;
    };

    // ---------------------------------------------------------------------------------------------
    // Token strategies — one per descriptor `style`; each returns an instance with getToken(), and
    // optionally `failed` (provider unusable) and consume() (invalidate a token handed to a submit).
    // ---------------------------------------------------------------------------------------------

    const strategies = {
        field: () => ({
            getToken: () => DESCRIPTOR.token ?? null,
        }),
        widget: (form) => {
            const instance = { failed: false };
            let fallback;
            // Disabled until the widget responds, but never indefinitely: a dead widget must still
            // let the visitor submit and see why it failed.
            const lock = () => {
                setSubmitDisabled(form, true);
                clearTimeout(fallback);
                fallback = setTimeout(() => setSubmitDisabled(form, false), WIDGET_TIMEOUT);
            };
            const unlock = () => {
                clearTimeout(fallback);
                setSubmitDisabled(form, false);
            };

            lock();
            const id = providerGlobal().render(getContainer(form), {
                ...DESCRIPTOR.render,
                callback: () => {
                    instance.failed = false;
                    clearError(form);
                    unlock();
                },
                'expired-callback': lock,
                'error-callback': () => {
                    instance.failed = true;
                    unlock();
                },
            });

            instance.getToken = () => providerGlobal().getResponse(id) || null;
            instance.consume = () => {
                providerGlobal().reset(id);
                lock();
            };
            return instance;
        },
        invisible: () => ({
            getToken: () => new Promise((resolve) => {
                const api = providerGlobal();
                api.ready(() => api
                    .execute(DESCRIPTOR.execute.sitekey, { action: DESCRIPTOR.execute.action })
                    .then(resolve, () => resolve(null)));
            }),
        }),
    };

    const getInstance = (form) => {
        if (!instances.has(form)) {
            instances.set(form, ensureReady()
                .then(() => {
                    const build = strategies[DESCRIPTOR.style];
                    return build ? build(form) : UNAVAILABLE;
                })
                .catch((error) => {
                    console.error(error);
                    return UNAVAILABLE;
                }));
        }
        return instances.get(form);
    };

    // ---------------------------------------------------------------------------------------------
    // Per-form attachment
    // ---------------------------------------------------------------------------------------------

    const onSubmit = async (event) => {
        const form = event.currentTarget;

        // Let a programmatic re-submit (after we obtained a token) proceed untouched.
        if (passthrough.has(form)) {
            passthrough.delete(form);
            return;
        }

        // No token yet: stop this submit (and any framework @submit handler) from proceeding.
        event.preventDefault();
        event.stopImmediatePropagation();

        // A double click must not run a second intercept that would resend the same token.
        if (pending.has(form)) {
            return;
        }
        pending.add(form);

        const instance = await getInstance(form);
        const token = await instance.getToken();

        if (!token) {
            pending.delete(form);
            showError(form, instance.failed ? MESSAGES.failed : MESSAGES.required);
            return;
        }

        ensureHiddenField(form, TOKEN_FIELD, token);
        // Browsers ignore a resubmit while the intercepted submit event is still dispatching.
        setTimeout(() => {
            passthrough.add(form);
            tokenized.add(form);
            if (form.requestSubmit) {
                form.requestSubmit();
            } else {
                nativeSubmit.call(form);
            }
            passthrough.delete(form);
            tokenized.delete(form);
            pending.delete(form);
            // Single-use tokens: an AJAX-submitted form needs a fresh one for its next submit.
            instance.consume?.();
        });
    };

    // form.submit() fires no submit event, so onSubmit never sees it: jQuery's .submit() ends there (Luma's cart
    // coupon), as do validation widgets' submit handlers (Luma's and the admin's). A protected form gets its token
    // first.
    HTMLFormElement.prototype.submit = function () {
        const form = this;

        if (!attached.has(form) || tokenized.has(form)) {
            return nativeSubmit.call(form);
        }
        if (pending.has(form)) {
            return undefined;
        }
        pending.add(form);
        getInstance(form).then(async (instance) => {
            const token = await instance.getToken();

            pending.delete(form);
            if (!token) {
                showError(form, instance.failed ? MESSAGES.failed : MESSAGES.required);
                return;
            }
            ensureHiddenField(form, TOKEN_FIELD, token);
            nativeSubmit.call(form);
            instance.consume?.();
        });
        return undefined;
    };

    const attach = (form, formConfig) => {
        if (attached.has(form)) {
            return;
        }
        attached.add(form);

        // Signed marker identifies the form server-side, even for arbitrary/custom forms.
        ensureHiddenField(form, config.markerField, formConfig.marker);

        form.addEventListener('submit', onSubmit, true);
    };

    const engage = (el) => {
        const form = el?.closest?.('form');
        if (form && attached.has(form)) {
            getInstance(form);
        }
    };

    const onInteract = (event) => engage(event.target);

    const scan = () => {
        for (const formConfig of FORMS) {
            for (const el of document.querySelectorAll(formConfig.selector)) {
                const form = el.tagName === 'FORM' ? el : el.closest('form');
                if (form) {
                    attach(form, formConfig);
                }
            }
        }
    };

    // ---------------------------------------------------------------------------------------------
    // Tokens for requests without a form (fetch/XHR, which the page bootstrap intercepts): a field or invisible
    // provider needs nothing on screen; a widget renders in the theme's [data-uc-for="<form id>"] container when
    // one is visible, else in a small challenge overlay.
    // ---------------------------------------------------------------------------------------------

    const isVisible = (el) => !!el && el.getClientRects().length > 0;

    const inlineWidgets = new WeakMap();

    const renderWidget = (host, onToken, onFail) => providerGlobal().render(host, {
        ...DESCRIPTOR.render,
        callback: onToken,
        'error-callback': onFail,
    });

    const inlineToken = (container) => {
        let widget = inlineWidgets.get(container);
        if (!widget) {
            widget = { waiting: [] };
            widget.id = renderWidget(
                container,
                (token) => widget.waiting.splice(0).forEach((resolve) => resolve(token)),
                () => widget.waiting.splice(0).forEach((resolve) => resolve(null))
            );
            inlineWidgets.set(container, widget);
        }
        const solved = providerGlobal().getResponse(widget.id);
        const token = solved ? Promise.resolve(solved) : new Promise((resolve) => widget.waiting.push(resolve));

        // Single use: ready the widget for the next request once this one has its token.
        return token.then((value) => {
            if (value) {
                setTimeout(() => providerGlobal().reset(widget.id));
            }
            return value;
        });
    };

    const overlayToken = () => new Promise((resolve) => {
        const previousFocus = document.activeElement;
        const overlay = document.createElement('div');
        overlay.className = 'uc-captcha-overlay';
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-label', MESSAGES.required ?? '');
        Object.assign(overlay.style, {
            position: 'fixed',
            inset: '0',
            zIndex: '2147483647',
            display: 'flex',
            alignItems: 'center',
            justifyContent: 'center',
            background: 'rgba(0, 0, 0, 0.45)',
        });
        const box = document.createElement('div');
        box.tabIndex = -1;
        Object.assign(box.style, {
            background: '#fff',
            color: '#111',
            padding: '20px',
            borderRadius: '8px',
            maxWidth: 'calc(100vw - 32px)',
            boxShadow: '0 10px 30px rgba(0, 0, 0, 0.3)',
        });
        const text = document.createElement('p');
        text.textContent = MESSAGES.required ?? '';
        text.style.margin = '0 0 12px';
        const host = document.createElement('div');
        host.setAttribute('data-uc-captcha', '');
        const cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.textContent = MESSAGES.cancel ?? 'Cancel';
        cancel.style.marginTop = '12px';
        box.append(text, host, cancel);
        overlay.append(box);

        let done = false;
        const finish = (token) => {
            if (done) {
                return;
            }
            done = true;
            document.removeEventListener('keydown', onKey, true);
            overlay.remove();
            previousFocus?.focus?.();
            resolve(token || null);
        };
        const onKey = (event) => {
            if (event.key === 'Escape') {
                finish(null);
            } else if (event.key === 'Tab' && !box.contains(event.target)) {
                event.preventDefault();
                box.focus();
            }
        };
        cancel.addEventListener('click', () => finish(null));
        document.addEventListener('keydown', onKey, true);
        document.body.append(overlay);
        box.focus();
        renderWidget(host, (token) => finish(token), () => finish(null));
    });

    const getRequestToken = async (formId) => {
        if (!FORMS.some((form) => form.id === formId)) {
            return null;
        }
        try {
            await ensureReady();
        } catch (error) {
            console.error(error);
            return null;
        }
        const build = strategies[DESCRIPTOR.style];
        if (DESCRIPTOR.style !== 'widget') {
            return build ? build(null).getToken() : null;
        }
        const container = [...document.querySelectorAll(`[data-uc-for="${formId}"]`)].find(isVisible);

        return container ? inlineToken(container) : overlayToken();
    };

    // ---------------------------------------------------------------------------------------------
    // Boot
    // ---------------------------------------------------------------------------------------------

    const boot = () => {
        scan();
        engage(document.activeElement);

        document.addEventListener('focusin', onInteract, true);
        document.addEventListener('input', onInteract, true);

        // Re-scan (coalesced to one pass per frame) for forms rendered later by Alpine/Magewire.
        let scanScheduled = false;
        new MutationObserver(() => {
            if (scanScheduled) {
                return;
            }
            scanScheduled = true;
            requestAnimationFrame(() => {
                scanScheduled = false;
                scan();
            });
        }).observe(document.body, { childList: true, subtree: true });

        // The page bootstrap holds protected submits and requests until this runtime is ready, then hands them over.
        window.UniversalCaptcha = Object.freeze({ getToken: getRequestToken, headerName: config.headerName });
        document.dispatchEvent(new CustomEvent('universal-captcha:ready'));
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
