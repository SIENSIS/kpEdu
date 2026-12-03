/**
 * Password strength estimator of the Core (D-62-01: own and lightweight, no library), used by
 * core/forms/password-strength.js. Pure: no DOM, no network, so it is tested directly
 * (tests/e2e/password-strength.spec.mjs imports it in Node).
 *
 * It only gives feedback while typing: the server's rules (minimum length, Shield's validators)
 * are the only rule (docs/frontend.md, "Password strength").
 *
 * The estimate, in bits of a guessing attack, from:
 * - the length and the character classes used (lower case, upper case, digits, symbols, others);
 * - runs that add almost nothing (`aaaa`, `1234`, `dcba`, `qwerty`, `asdf`): each counts as one
 *   character;
 * - the bundled list of common passwords (a password that is one of them, also after taking
 *   away digits and symbols at its ends or undoing `p4ssw0rd`-style substitutions, scores 0; one
 *   that is mostly one of them is capped);
 * - the user's own data (email, user name, name): each occurrence counts as one character.
 *
 * Score 0–4 (0 very weak … 4 very strong) and at most one hint (a key of `Core.js.strength.hint`).
 */

/** Bits needed for scores 1, 2, 3 and 4. */
export const THRESHOLDS = [30, 45, 60, 80];

const KEYBOARD_ROWS = ['1234567890', 'qwertyuiop', 'asdfghjkl', 'zxcvbnm', 'azertyuiop', 'qsdfghjklm', 'wxcvbn', 'qwertzuiop', 'yxcvbnm'];

const LEET = { 0: 'o', 1: 'i', 3: 'e', 4: 'a', 5: 's', 7: 't', 8: 'b', 9: 'g', '@': 'a', $: 's', '!': 'i', '|': 'i', '+': 't' };

/** Characters of a string (code points, so an emoji or an accented letter counts once). */
function chars(text) {
    return Array.from(text);
}

/** Size of the alphabet the characters come from. */
export function poolSize(password) {
    let pool = 0;

    if (/[a-z]/.test(password)) pool += 26;
    if (/[A-Z]/.test(password)) pool += 26;
    if (/[0-9]/.test(password)) pool += 10;
    if (/[\x20-\x2F\x3A-\x40\x5B-\x60\x7B-\x7E]/.test(password)) pool += 33;
    if (/[^\x20-\x7E]/.test(password)) pool += 100;

    return pool;
}

function classCount(password) {
    return [/[a-z]/, /[A-Z]/, /[0-9]/, /[^a-zA-Z0-9]/].filter((pattern) => pattern.test(password)).length;
}

/**
 * Length of the run starting at `index` that a guesser tries first: the same character
 * repeated, a sequence of code points going up or down by one (`abcd`, `4321`) or a part of a
 * keyboard row (`qwer`, `lkjh`). 1 when there is none of at least 3 characters.
 */
function runLength(list, index) {
    const lower = list.map((character) => character.toLowerCase());
    let best = 1;

    // Repeats and sequences.
    for (const step of [0, 1, -1]) {
        let length = 1;

        while (index + length < lower.length && lower[index + length].codePointAt(0) - lower[index + length - 1].codePointAt(0) === step) {
            length += 1;
        }

        best = Math.max(best, length);
    }

    // Keyboard rows, both directions.
    for (const row of KEYBOARD_ROWS) {
        for (const line of [row, chars(row).reverse().join('')]) {
            const start = line.indexOf(lower[index]);

            if (start < 0) {
                continue;
            }

            let length = 1;

            while (index + length < lower.length && line[start + length] === lower[index + length]) {
                length += 1;
            }

            best = Math.max(best, length);
        }
    }

    return best >= 3 ? best : 1;
}

/**
 * The length that counts once runs are reduced to one character, and whether there was a run.
 */
export function effectiveLength(password) {
    const list = chars(password);
    let length = 0;
    let runs = false;

    for (let index = 0; index < list.length;) {
        const run = runLength(list, index);
        runs = runs || run > 1;
        length += 1;
        index += run;
    }

    return { length, runs };
}

/** Undoes the usual substitutions: p4$$w0rd → password. */
export function unleet(text) {
    return chars(text).map((character) => LEET[character] ?? character).join('');
}

/**
 * Words of the user's own data: each value whole, and its parts of at least 3 characters
 * (an email split at `@`, `.`, `_`, `-`, `+` and spaces), in lower case, longest first.
 */
export function userWords(values) {
    const words = new Set();

    for (const value of values) {
        const text = String(value ?? '').trim().toLowerCase();

        if (text.length < 3) {
            continue;
        }

        words.add(text);

        for (const part of text.split(/[\s@._+\-]+/)) {
            if (part.length >= 3) {
                words.add(part);
            }
        }
    }

    return [...words].sort((a, b) => b.length - a.length);
}

/**
 * Whether a password is in the list of common passwords: as typed (in lower case), without the
 * digits and symbols at its ends (`Password123!`), and then with the substitutions undone
 * (`P@ssw0rd!`).
 */
export function isCommon(password, common) {
    if (!common || common.size === 0) {
        return false;
    }

    const lower = password.toLowerCase();
    const trimmed = lower.replace(/^[^\p{L}]+|[^\p{L}]+$/gu, '');

    for (const candidate of [lower, trimmed, unleet(trimmed)]) {
        if (candidate.length >= 3 && common.has(candidate)) {
            return true;
        }
    }

    return false;
}

/**
 * The longest common password (at least 4 characters) found inside the password, after undoing
 * the substitutions; its length, 0 when there is none.
 */
function longestCommonPart(lower, common) {
    if (!common || common.size === 0 || lower.length < 4) {
        return 0;
    }

    const text = unleet(lower);
    const list = chars(text);

    for (let size = list.length - 1; size >= 4; size -= 1) {
        for (let start = 0; start + size <= list.length; start += 1) {
            const part = list.slice(start, start + size).join('');

            if (common.has(part)) {
                return size;
            }
        }
    }

    return 0;
}

/**
 * @param {string} password
 * @param {{common?: Set<string>, user?: string[], min?: number}} options
 *   common: the list of common passwords (lower case); user: the user's own data on the page;
 *   min: the server's minimum length (0: none).
 * @returns {{score: number, bits: number, hint: string|null, length: number, meetsMin: boolean}}
 */
export function estimate(password, options = {}) {
    const text = String(password ?? '');
    const length = chars(text).length;
    const min = Number(options.min ?? 0) || 0;
    const meetsMin = length >= min;

    if (length === 0) {
        return { score: 0, bits: 0, hint: null, length, meetsMin };
    }

    if (isCommon(text, options.common)) {
        return { score: 0, bits: 0, hint: 'common', length, meetsMin };
    }

    // The user's own data counts as one character each time it appears.
    let rest = text.toLowerCase();
    let personal = false;

    for (const word of userWords(options.user ?? [])) {
        if (rest.includes(word)) {
            personal = true;
            rest = rest.split(word).join('\u0001');
        }
    }

    if (personal && chars(rest.replaceAll('\u0001', '')).length < 4) {
        return { score: 0, bits: 0, hint: 'personal', length, meetsMin };
    }

    const reduced = effectiveLength(rest);
    const bits = Math.round(reduced.length * Math.log2(Math.max(poolSize(text), 10)));
    let score = THRESHOLDS.filter((threshold) => bits >= threshold).length;
    let hint = null;

    // Mostly a common password with a few characters around it (Summer2024!).
    const part = longestCommonPart(text.toLowerCase(), options.common);
    const mostlyCommon = part > 0 && part * 2 >= length;

    if (mostlyCommon) {
        score = Math.min(score, 1);
    }

    // Below the server's minimum: never more than "weak" (the server refuses it anyway).
    if (!meetsMin) {
        score = Math.min(score, 1);
    }

    if (score < 3) {
        if (personal) {
            hint = 'personal';
        } else if (reduced.runs) {
            hint = 'sequence';
        } else if (mostlyCommon) {
            hint = 'common';
        } else if (length < 12 || classCount(text) > 1) {
            hint = 'longer';
        } else {
            hint = 'mix';
        }
    }

    return { score, bits, hint, length, meetsMin };
}
