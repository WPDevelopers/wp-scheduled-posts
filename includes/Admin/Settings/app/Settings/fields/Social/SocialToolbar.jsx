import { __, _n, sprintf } from '@wordpress/i18n';
import React from 'react';
import { SearchIcon, ShareIcon } from '../../../Shell/icons';
import { matchesFilter, setFilter, useSocialStore } from './store';
import './social.css';

/** Search, filter pills and the profile count above the Social Profile cards (the cards report to the store). */
const SocialToolbar = () => {
    const { cards, filter } = useSocialStore();
    if (!cards.length) {
        return null;
    }
    const n = { all: cards.length, connected: 0, empty: 0, disabled: 0 };
    let profiles = 0;
    cards.forEach((c) => {
        n[c.state === 'locked' ? 'disabled' : c.state]++;
        profiles += c.profiles || 0;
    });
    const pills = [
        ['all', __('All', 'wp-scheduled-posts')],
        ['connected', __('Connected', 'wp-scheduled-posts')],
        ['empty', __('No profiles', 'wp-scheduled-posts')],
        ['disabled', __('Off', 'wp-scheduled-posts')],
    ];
    const none = !cards.some((c) => matchesFilter(c, filter));

    return (
        <>
            <div className="wpsp-sp-toolbar">
                <label className="wpsp-sp-search">
                    <SearchIcon />
                    <input
                        type="search"
                        value={filter.search}
                        onChange={(e) => setFilter({ search: e.target.value })}
                        placeholder={__('Search networks…', 'wp-scheduled-posts')}
                        aria-label={__('Search networks', 'wp-scheduled-posts')}
                    />
                </label>
                <div className="wpsp-sp-pills" role="group" aria-label={__('Show networks', 'wp-scheduled-posts')}>
                    {pills.map(([key, text]) => (
                        <button key={key} type="button" aria-pressed={filter.state === key} className={filter.state === key ? 'is-active' : ''} onClick={() => setFilter({ state: key })}>
                            {text} <span className="wpsp-sp-pill-n">{n[key]}</span>
                        </button>
                    ))}
                </div>
                <span className="wpsp-sp-total">
                    <ShareIcon />
                    {sprintf(
                        /* translators: %d: number of connected profiles on all networks */
                        _n('%d profile', '%d profiles', profiles, 'wp-scheduled-posts'),
                        profiles
                    )}
                </span>
            </div>
            {none && (
                <div className="wpsp-sp-none">
                    <h3>{__('No networks match', 'wp-scheduled-posts')}</h3>
                    <p>{__('Try a different search or filter.', 'wp-scheduled-posts')}</p>
                </div>
            )}
        </>
    );
};

export default SocialToolbar;
