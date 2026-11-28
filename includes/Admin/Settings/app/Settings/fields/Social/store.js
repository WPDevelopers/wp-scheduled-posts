import { useEffect, useState } from 'react';

/**
 * Shared state of the Social Profile page: each network card reports its state here, and the toolbar
 * (search, filter pills, counts) reads it. The cards are separate settings fields, so they share nothing else.
 */
const cards = {};
let filter = { search: '', state: 'all' };
const listeners = new Set();
const emit = () => listeners.forEach((fn) => fn());

export const reportCard = (platform, info) => {
    const prev = cards[platform];
    if (prev && prev.state === info.state && prev.profiles === info.profiles && prev.label === info.label) {
        return;
    }
    cards[platform] = info;
    emit();
};

export const dropCard = (platform) => {
    delete cards[platform];
    emit();
};

export const setFilter = (next) => {
    filter = { ...filter, ...next };
    emit();
};

export const matchesFilter = (info, f = filter) => {
    const q = f.search.trim().toLowerCase();
    const textOk = !q || (info.label || '').toLowerCase().includes(q) || (info.platform || '').includes(q);
    // a locked Pro network counts as off
    const state = info.state === 'locked' ? 'disabled' : info.state;
    return textOk && (f.state === 'all' || f.state === state);
};

// Re-renders the caller whenever a card or the filter changes.
export const useSocialStore = () => {
    const [, tick] = useState(0);
    useEffect(() => {
        const fn = () => tick((n) => n + 1);
        listeners.add(fn);
        return () => listeners.delete(fn);
    }, []);
    return { cards: Object.values(cards), filter };
};
