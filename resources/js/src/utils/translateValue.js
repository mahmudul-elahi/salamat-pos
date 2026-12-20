import i18n from '@/i18n';

/**
 * Translate a value that comes from data (e.g. a status like "Paid" or
 * "partially_paid") when a matching i18n key exists; otherwise return it as is.
 */
export function tv(value) {
    if (value === null || value === undefined || value === '') return value;
    const key = String(value).trim().toLowerCase().replace(/[\s-]+/g, '_');
    return i18n.global.te(key, 'en') ? i18n.global.t(key) : value;
}

export default tv;

const MONTHS = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];

/**
 * Show an English month label ("Jan", "January", "Jan 2026") in the current
 * language. Anything that isn't a month is returned unchanged.
 */
export function localizeMonth(label) {
    const locale = i18n.global.locale.value ?? i18n.global.locale;
    if (locale === 'en' || typeof label !== 'string') return label;
    const m = label.trim().match(/^([A-Za-z]{3})[A-Za-z]*\.?(?:\s+(\d{4}))?$/);
    if (!m) return label;
    const idx = MONTHS.indexOf(m[1].toLowerCase());
    if (idx === -1) return label;
    const long = label.trim().split(/\s+/)[0].length > 4;
    const name = new Intl.DateTimeFormat(locale, { month: long ? 'long' : 'short' }).format(new Date(2000, idx, 1));
    return m[2] ? `${name} ${m[2]}` : name;
}
