/**
 * Strength meter on every new-password field (docs/frontend.md, "Password strength"; D-62-01).
 *
 * Started by core/app.js for the whole page, and for fields added later (a MutationObserver),
 * like the show/hide button (core/forms/password-reveal.js): module views and the forms kpcrudy
 * renders need no script of their own.
 *
 * - Fields: `input[type="password"][autocomplete="new-password"]`, except those with
 *   `data-no-strength` and the confirmation of another field (a second new-password field of the
 *   same form, after one that already has a meter).
 * - Markup, after the field (after its show/hide group and validation messages): a bar of 4 steps
 *   (`aria-hidden`; colours and a text label, so it reads without colour), the label ("Very weak"
 *   … "Very strong") and at most one hint in an `aria-live="polite"` region, and, when the view
 *   prints `data-strength-min="<n>"` (the server's `Auth.minimumPasswordLength`), the minimum
 *   length as a requirement with a check mark. The meter carries `data-score` (0–4, empty while
 *   the field is empty), `data-hint` and `data-strength-field` (the field's id).
 * - The user's own data: elements marked `data-strength-user` in the same form (or the page): a
 *   form field gives its current value, any element its attribute's words.
 * - The bundled list of common passwords (`core::data/common-passwords.json`, a subset of Shield's
 *   dictionary, which the server refuses) is loaded once, when a field is first used.
 * - Never blocks the form: the server's validation is the only rule.
 */
import { config, t } from 'core/config.js';
import { estimate } from 'core/forms/password-estimate.js';

const SELECTOR = 'input[type="password"][autocomplete="new-password"]:not([data-no-strength])';
const LABELS = ['veryWeak', 'weak', 'fair', 'strong', 'veryStrong'];
let common = null;
let loading = null;
let counter = 0;
let started = false;

function loadStyles() {
    const url = config().passwordStrength?.css;

    if (url && document.querySelector('link[data-password-strength-css]') === null) {
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = url;
        link.dataset.passwordStrengthCss = '';
        document.head.append(link);
    }
}

/**
 * The list of common passwords, loaded once (an empty list when it cannot be loaded: the meter
 * still works with the other rules).
 */
function loadCommon() {
    if (loading === null) {
        const url = config().passwordStrength?.list;
        loading = (url ? fetch(url, { credentials: 'same-origin' }).then((response) => (response.ok ? response.json() : [])) : Promise.resolve([]))
            .catch(() => [])
            .then((list) => {
                common = new Set(Array.isArray(list) ? list.map((item) => String(item).toLowerCase()) : []);

                return common;
            });
    }

    return loading;
}

/** Whether the field confirms another one: a new-password field of its form already has a meter. */
function isConfirmation(input) {
    const form = input.form;

    if (form === null) {
        return false;
    }

    for (const other of form.querySelectorAll('input[type="password"][autocomplete="new-password"]')) {
        if (other === input) {
            return false;
        }

        if (other.passwordStrength !== undefined && other.passwordStrength !== null) {
            return true;
        }
    }

    return false;
}

function userValues(input) {
    const scope = input.form ?? document;
    const values = [];

    for (const element of scope.querySelectorAll('[data-strength-user]')) {
        if (element === input) {
            continue;
        }

        const words = element.getAttribute('data-strength-user') ?? '';
        values.push(...words.split(/\s+/).filter((word) => word !== ''));

        if (element instanceof HTMLInputElement || element instanceof HTMLSelectElement || element instanceof HTMLTextAreaElement) {
            values.push(element.value);
        }
    }

    return values;
}

/** The element the meter follows: the show/hide group, the floating label or the field. */
function anchorOf(input) {
    let anchor = input.closest('.input-group') ?? (input.parentElement?.classList.contains('form-floating') ? input.parentElement : input);
    let next = anchor.nextElementSibling;

    while (next !== null && (next.classList.contains('invalid-feedback') || next.classList.contains('valid-feedback'))) {
        anchor = next;
        next = next.nextElementSibling;
    }

    return anchor;
}

function element(tag, className, text = '') {
    const node = document.createElement(tag);
    node.className = className;

    if (text !== '') {
        node.textContent = text;
    }

    return node;
}

function build(input) {
    counter += 1;
    const id = 'password-strength-' + counter;
    const meter = element('div', 'password-strength');
    meter.id = id;

    if (input.id === '') {
        input.id = id + '-field';
    }

    // The field it measures (tests and styles of a theme can find it).
    meter.dataset.strengthField = input.id;
    meter.dataset.score = '';

    const bar = element('div', 'password-strength-bar');
    bar.setAttribute('aria-hidden', 'true');

    for (let step = 0; step < 4; step += 1) {
        bar.append(element('span', 'password-strength-step'));
    }

    const status = element('div', 'password-strength-status small');
    status.setAttribute('aria-live', 'polite');
    status.setAttribute('aria-atomic', 'true');
    const label = element('span', 'password-strength-label');
    const hint = element('span', 'password-strength-hint text-body-secondary');
    status.append(label, hint);
    meter.append(bar, status);

    let requirement = null;
    const min = Number.parseInt(input.dataset.strengthMin ?? '', 10);

    if (Number.isFinite(min) && min > 0) {
        requirement = element('div', 'password-strength-min small text-body-secondary');
        requirement.id = id + '-min';
        const icon = element('i', 'bi bi-circle');
        icon.setAttribute('aria-hidden', 'true');
        requirement.append(icon, element('span', '', t('strength.min', { 0: min })));
        meter.append(requirement);
        const described = (input.getAttribute('aria-describedby') ?? '').split(/\s+/).filter((token) => token !== '');
        described.push(requirement.id);
        input.setAttribute('aria-describedby', described.join(' '));
    }

    return { meter, bar, label, hint, requirement, min: Number.isFinite(min) ? min : 0, timer: 0 };
}

function render(input, state, result) {
    const { meter, label, hint, requirement } = state;
    const empty = result.length === 0;
    meter.dataset.score = empty ? '' : String(result.score);
    meter.dataset.hint = empty || result.hint === null ? '' : result.hint;
    meter.classList.toggle('is-empty', empty);

    if (requirement !== null) {
        const icon = requirement.querySelector('i');
        requirement.classList.toggle('is-met', result.meetsMin && !empty);

        if (icon !== null) {
            icon.className = result.meetsMin && !empty ? 'bi bi-check-circle-fill' : 'bi bi-circle';
        }

        requirement.querySelector('span').textContent = t(result.meetsMin && !empty ? 'strength.minMet' : 'strength.min', { 0: state.min });
    }

    // The text is announced: update it after a short pause in the typing.
    window.clearTimeout(state.timer);
    state.timer = window.setTimeout(() => {
        label.textContent = empty ? '' : t('strength.label', { 0: t('strength.' + LABELS[result.score]) });
        hint.textContent = empty || result.hint === null ? '' : ' ' + t('strength.hint.' + result.hint);
    }, empty ? 0 : 400);
}

function update(input) {
    const state = input.passwordStrength;

    if (!state) {
        return;
    }

    const value = input.value;
    const run = (list) => render(input, state, estimate(value, { common: list, user: userValues(input), min: state.min }));

    if (common !== null || value === '') {
        run(common);
    } else {
        loadCommon().then((list) => {
            if (input.value === value) {
                run(list);
            }
        });
    }
}

export function enhance(input) {
    if (!(input instanceof HTMLInputElement) || input.passwordStrength !== undefined || input.hasAttribute('data-no-strength') || input.parentElement === null) {
        return;
    }

    if (isConfirmation(input)) {
        input.passwordStrength = null;

        return;
    }

    loadStyles();
    const state = build(input);
    input.passwordStrength = state;
    anchorOf(input).after(state.meter);
    input.addEventListener('input', () => update(input));
    input.addEventListener('focus', () => loadCommon(), { once: true });

    // A value restored by the browser (back navigation) or typed before the script ran.
    if (input.value !== '') {
        update(input);
    }
}

export function initPasswordStrength(root = document) {
    for (const input of root.querySelectorAll(SELECTOR)) {
        enhance(input);
    }

    if (started) {
        return;
    }

    started = true;

    if (typeof MutationObserver === 'function' && document.body !== null) {
        new MutationObserver((records) => {
            for (const record of records) {
                for (const node of record.addedNodes) {
                    if (!(node instanceof Element)) {
                        continue;
                    }

                    if (node.matches(SELECTOR)) {
                        enhance(node);
                    }

                    for (const input of node.querySelectorAll(SELECTOR)) {
                        enhance(input);
                    }
                }
            }
        }).observe(document.body, { childList: true, subtree: true });
    }
}
