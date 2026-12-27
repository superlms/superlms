/*
 * Every date box reads day, month, year — "16/10/2026" — whatever language
 * the browser or the computer is set to (Chrome on an English-US machine shows
 * mm/dd/yyyy), and is typed in that order too: the digits are taken here, not
 * by the browser's own month-first parts, and the box gets its value once the
 * date is whole. The calendar opens from the icon (a finger's tap opens it
 * anywhere on the box).
 *
 * The box stays a native <input type="date"> (or datetime-local): its value
 * (Y-m-d), wire:model, min/max and calendar are untouched. Its own text is
 * hidden and the date is written over it from data-display (app.css). A box
 * with data-native-date is left as the browser draws it. Browsers without the
 * WebKit date parts (Firefox) keep their own format, which follows the
 * computer's.
 */

const SELECTOR = 'input[type="date"]:not([data-native-date]), input[type="datetime-local"]:not([data-native-date])';

function label(input) {
    const m = /^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}):(\d{2}))?/.exec(input.value || '');
    if (!m) {
        return '';
    }

    let text = `${m[3]}/${m[2]}/${m[1]}`;
    if (input.type === 'datetime-local' && m[4] !== undefined) {
        const hour = +m[4];
        text += `, ${String(hour % 12 || 12).padStart(2, '0')}:${m[5]} ${hour >= 12 ? 'PM' : 'AM'}`;
    }

    return text;
}

// ─── Typing ───

// A box being typed in → the digits so far (ddmmyyyy, then hhmm with a time).
const typing = new WeakMap();

// Firefox shows its own parts (nothing is drawn over them), so it keeps its own typing.
const CAN_TYPE = !/firefox/i.test(navigator.userAgent);

/** What is typed, with the rest still to come: "27/1M/YYYY". */
function draft(input, digits) {
    const shape = input.type === 'date' ? 'DD/MM/YYYY' : 'DD/MM/YYYY, HH:MM';
    let i = 0;

    return shape.replace(/[DMYH]/g, (letter) => digits[i++] ?? letter);
}

/** One more digit: a day over 3 or a month over 1 can only be 04, 05 … */
function add(digits, digit) {
    if ((digits.length === 0 && digit > '3') || (digits.length === 2 && digit > '1')) {
        return digits + '0' + digit;
    }

    return digits + digit;
}

/** The typed digits as the box's own value, or null for a day that does not exist. */
function toValue(input, digits) {
    const [d, m, y] = [digits.slice(0, 2), digits.slice(2, 4), digits.slice(4, 8)];
    const day = new Date(Date.UTC(+y, +m - 1, +d));
    if (+y < 1000 || day.getUTCMonth() !== +m - 1 || day.getUTCDate() !== +d) return null;
    if (input.type === 'date') return `${y}-${m}-${d}`;

    // The time typed after it, else the one already there.
    const time = digits.length === 12 ? `${digits.slice(8, 10)}:${digits.slice(10)}` : (input.value.split('T')[1] || '').slice(0, 5);

    return /^([01]\d|2[0-3]):[0-5]\d$/.test(time) ? `${y}-${m}-${d}T${time}` : null;
}

/** Give the box a value as the browser does when one is picked. */
function give(input, value) {
    typing.delete(input);
    if (input.value !== value) {
        input.value = value;
        ['input', 'change'].forEach((type) => {
            const event = new Event(type, { bubbles: true });
            event.lmsTyped = true;   // the person's own, for whoever asks (super-admin-theme)
            input.dispatchEvent(event);
        });
    }
    refresh(input);
}

function complain(input, message) {
    input.setCustomValidity(message);
    input.reportValidity();
}

const readable = (value) => value.slice(0, 10).split('-').reverse().join('/');

/** Take the whole date, unless it does not exist or the box does not allow it. */
function take(input, digits) {
    const value = toValue(input, digits);
    typing.set(input, digits);
    refresh(input);
    if (value === null) {
        complain(input, 'There is no such date. Type it as day/month/year.');
    } else if (input.min && value < input.min) {
        complain(input, `The date cannot be before ${readable(input.min)}.`);
    } else if (input.max && value > input.max) {
        complain(input, `The date cannot be after ${readable(input.max)}.`);
    } else {
        give(input, value);
    }
}

/** Leaving the box: "27/12/26" is 2026, a cleared box is empty, half a date goes back to what was there. */
function finish(input) {
    const digits = typing.get(input);
    if (digits === undefined) return;
    input.setCustomValidity('');

    const isDate = input.type === 'date';
    let whole = digits;
    if (isDate && digits.length === 6) {
        const year = 2000 + +digits.slice(4);
        whole = digits.slice(0, 4) + (year > new Date().getFullYear() + 20 ? year - 100 : year);
    }
    const value = whole.length === 8 ? toValue(input, whole) : null;
    const allowed = value !== null && !(input.min && value < input.min) && !(input.max && value > input.max);

    if (digits === '') give(input, '');
    else if (allowed) give(input, value);
    else {
        typing.delete(input);
        refresh(input);
    }
}

/** The value there as digits, to take the last ones back off it. */
function digitsOf(input) {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(input.value || '');

    return m ? m[3] + m[2] + m[1] : '';
}

const editable = (el) => CAN_TYPE && isDateBox(el) && !el.disabled && !el.readOnly;

document.addEventListener('keydown', (e) => {
    const input = e.target;
    if (!editable(input) || e.ctrlKey || e.metaKey || e.altKey) return;

    const digits = typing.get(input);
    const full = input.type === 'date' ? 8 : 12;

    if (/^[0-9]$/.test(e.key)) {
        e.preventDefault();
        input.setCustomValidity('');
        // A whole date that was refused is typed afresh.
        const next = add(digits === undefined || digits.length >= full ? '' : digits, e.key);
        if (next.length >= full) {
            take(input, next);
        } else {
            typing.set(input, next);
            refresh(input);
        }
    } else if (['/', '-', '.'].includes(e.key)) {
        e.preventDefault();
        // "5/" is 05.
        if (digits && (digits.length === 1 || digits.length === 3)) {
            typing.set(input, digits.slice(0, -1) + '0' + digits.slice(-1));
            refresh(input);
        }
    } else if (e.key === 'Backspace') {
        e.preventDefault();
        input.setCustomValidity('');
        typing.set(input, (digits ?? digitsOf(input)).slice(0, -1));
        refresh(input);
    } else if (e.key === 'Delete') {
        e.preventDefault();
        input.setCustomValidity('');
        give(input, '');
    } else if (/^[ap]$/i.test(e.key) && input.type === 'datetime-local' && digits === undefined && input.value) {
        // AM / PM of the time there.
        e.preventDefault();
        const [day, time] = input.value.split('T');
        const hour = +time.slice(0, 2) % 12 + (e.key.toLowerCase() === 'p' ? 12 : 0);
        give(input, `${day}T${String(hour).padStart(2, '0')}${time.slice(2)}`);
    } else if (e.key === 'Enter') {
        finish(input);   // then Enter does what it always does
    } else if (e.key === 'Escape' && digits !== undefined) {
        e.preventDefault();
        e.stopPropagation();
        input.setCustomValidity('');
        typing.delete(input);
        refresh(input);
    } else if (e.key === 'Tab') {
        // Straight to the next field, not through the browser's hidden day, month and year.
        const next = beside(input, e.shiftKey ? -1 : 1);
        if (next) {
            e.preventDefault();
            next.focus();
        }
    }
}, true);

function beside(input, step) {
    const root = input.closest('[role="dialog"], .fixed') || document;
    const all = [...root.querySelectorAll('a[href], button, input:not([type="hidden"]), select, textarea, [tabindex], [contenteditable="true"]')]
        .filter((el) => el === input || (!el.disabled && el.tabIndex >= 0 && el.getClientRects().length
            && getComputedStyle(el).visibility !== 'hidden' && !el.closest('[inert]')));

    return all[all.indexOf(input) + step];
}

document.addEventListener('paste', (e) => {
    const input = e.target;
    if (!editable(input)) return;
    const text = (e.clipboardData?.getData('text') || '').trim();
    const dmy = /^(\d{1,2})[/.\-\s](\d{1,2})[/.\-\s](\d{4})$/.exec(text);
    const ymd = /^(\d{4})-(\d{2})-(\d{2})$/.exec(text);
    if (!dmy && !ymd) return;
    e.preventDefault();
    input.setCustomValidity('');
    const [d, m, y] = dmy ? dmy.slice(1) : [ymd[3], ymd[2], ymd[1]];
    const digits = d.padStart(2, '0') + m.padStart(2, '0') + y;
    if (input.type === 'date' || input.value) {
        take(input, digits);
    } else {
        typing.set(input, digits);   // the time is still to be typed
        refresh(input);
    }
}, true);

document.addEventListener('focusout', (e) => {
    if (isDateBox(e.target)) finish(e.target);
}, true);

// ─── Showing ───

function refresh(input) {
    const digits = typing.get(input);
    const text = digits ? draft(input, digits) : digits === '' ? '' : label(input);
    if (input.hasAttribute('data-typing') !== !!digits) {
        input.toggleAttribute('data-typing', !!digits);
    }
    if (input.getAttribute('data-display') !== text) {
        input.setAttribute('data-display', text);
    }
    const empty = input.type === 'date' ? 'DD/MM/YYYY' : 'DD/MM/YYYY, HH:MM';
    if (input.getAttribute('data-empty') !== empty) {
        input.setAttribute('data-empty', empty);
    }
}

function refreshAll() {
    document.querySelectorAll(SELECTOR).forEach(refresh);
}

// Many changes at once (a Livewire update) refresh once, just after them.
let queued = false;
function schedule() {
    if (queued) return;
    queued = true;
    setTimeout(() => {
        queued = false;
        refreshAll();
    }, 0);
}

const isDateBox = (el) => el instanceof HTMLInputElement && el.matches(SELECTOR);

// Picked from the calendar (that ends anything half typed) or typed.
['input', 'change'].forEach((type) => document.addEventListener(type, (e) => {
    if (!isDateBox(e.target)) return;
    if (e.isTrusted) {
        typing.delete(e.target);
        e.target.setCustomValidity('');
    }
    refresh(e.target);
}, true));

// A mouse click is for typing (an open calendar would take the keys) and the
// icon opens the calendar; a finger's tap anywhere on the box opens it.
document.addEventListener('click', (e) => {
    const input = e.target;
    if (CAN_TYPE && e.pointerType === 'mouse') return;
    if (isDateBox(input) && !input.disabled && !input.readOnly && typeof input.showPicker === 'function') {
        try { input.showPicker(); } catch (_) { /* not allowed here — the icon still opens it */ }
    }
});

// Boxes Livewire or Alpine add or redraw (a morph takes data-display away
// again), and values Livewire sets after a request.
new MutationObserver((records) => {
    for (const r of records) {
        if (r.type === 'attributes' ? isDateBox(r.target) : r.addedNodes.length) {
            schedule();
            return;
        }
    }
}).observe(document.documentElement, { subtree: true, childList: true, attributes: true, attributeFilter: ['data-display', 'value', 'type'] });

let hooked = false;
function hookLivewire() {
    if (hooked || !window.Livewire?.hook) return;
    hooked = true;
    window.Livewire.hook('commit', ({ succeed }) => succeed(() => schedule()));
}
document.addEventListener('livewire:init', hookLivewire);
document.addEventListener('livewire:navigated', schedule);
document.addEventListener('DOMContentLoaded', () => {
    hookLivewire();
    refreshAll();
});
hookLivewire();
refreshAll();
