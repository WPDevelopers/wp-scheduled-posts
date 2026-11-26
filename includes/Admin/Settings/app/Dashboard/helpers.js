import { __, _n, sprintf } from '@wordpress/i18n';
import { dateI18n } from '@wordpress/date';

/** "3h 12m", "45m", "2 days": a length of time, always positive. */
export function span(ms) {
    const mins = Math.max(1, Math.round(ms / 60000));
    if (mins < 60) {
        /* translators: %d: minutes, short form (45m) */
        return sprintf(__('%dm', 'wp-scheduled-posts'), mins);
    }
    if (mins < 1440) {
        const h = Math.floor(mins / 60);
        const m = mins % 60;
        /* translators: 1: hours, 2: minutes, short form (3h 12m) */
        const hm = __('%1$dh %2$dm', 'wp-scheduled-posts');
        /* translators: %d: hours, short form (3h) */
        const hOnly = __('%dh', 'wp-scheduled-posts');
        return m ? sprintf(hm, h, m) : sprintf(hOnly, h);
    }
    const d = Math.floor(mins / 1440);
    /* translators: %d: number of days */
    return sprintf(_n('%d day', '%d days', d, 'wp-scheduled-posts'), d);
}

/** "in 3h 12m", "5m ago", "Due now". */
export function relative(dateGmt, now = Date.now()) {
    const diff = new Date(dateGmt).getTime() - now;
    if (Math.abs(diff) < 60000) {
        return __('Due now', 'wp-scheduled-posts');
    }
    if (diff > 0) {
        /* translators: %s: a length of time, for example 3h 12m or 2 days */
        return sprintf(__('in %s', 'wp-scheduled-posts'), span(diff));
    }
    /* translators: %s: a length of time, for example 3h 12m or 2 days */
    return sprintf(__('%s ago', 'wp-scheduled-posts'), span(-diff));
}

/** "May 20, 2026 · 9:00 AM" in the site's timezone and language. */
export function whenLabel(dateGmt) {
    return dateI18n('M j, Y · g:i A', dateGmt);
}

const words = (text) => String(text || '').replace(/[^\p{L}\p{N}\s]/gu, ' ').trim().split(/\s+/).filter(Boolean);

/** First two characters of the first word: the tile in front of a post title. */
export function tile(title) {
    const w = words(title);
    return w.length ? w[0].slice(0, 2).toUpperCase() : '?';
}

/** First letters of up to two words: the circle in front of an author name. */
export function initials(name) {
    const w = words(name);
    return w.length ? w.slice(0, 2).map((x) => x[0]).join('').toUpperCase() : '?';
}
