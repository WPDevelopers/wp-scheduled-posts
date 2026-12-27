import { __, sprintf } from '@wordpress/i18n';
import classNames from 'classnames';
import React, { useEffect, useMemo, useRef, useState } from 'react';
import Icon from './Icon';
import { NavItem } from './nav';
import { buildSearchIndex, SearchEntry, searchEntries } from './searchIndex';

type Props = { tabs: any[]; nav: NavItem[]; onGo: (id: string) => void };

const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform || '');

// Scroll to a field once its tab has rendered, and flash it so the eye finds it.
const reveal = (name?: string) => {
    if (!name) {
        return;
    }
    let tries = 0;
    const find = () => {
        const el = document.querySelector(`.wpsp-app__settings .wprf-name-${CSS.escape(name)}`) as HTMLElement | null;
        if (el && el.offsetParent !== null) {
            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            el.classList.remove('wpsp-flash');
            void el.offsetWidth;
            el.classList.add('wpsp-flash');
            return;
        }
        if (tries++ < 10) {
            window.setTimeout(find, 60);
        }
    };
    window.setTimeout(find, 30);
};

const SettingsSearch = ({ tabs, nav, onGo }: Props) => {
    const index = useMemo(() => buildSearchIndex(tabs, nav), [tabs, nav]);
    const [query, setQuery] = useState('');
    const [active, setActive] = useState(0);
    const [open, setOpen] = useState(false);
    const [mobileOpen, setMobileOpen] = useState(false);
    const wrapRef = useRef<HTMLDivElement>(null);
    const inputRef = useRef<HTMLInputElement>(null);
    const hits = useMemo(() => searchEntries(index, query), [index, query]);

    useEffect(() => {
        const onKey = (event: KeyboardEvent) => {
            if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                setMobileOpen(true);
                inputRef.current?.focus();
                inputRef.current?.select();
            }
        };
        const onClick = (event: MouseEvent) => {
            if (wrapRef.current && !wrapRef.current.contains(event.target as Node)) {
                setOpen(false);
                setMobileOpen(false);
            }
        };
        document.addEventListener('keydown', onKey);
        document.addEventListener('mousedown', onClick);
        return () => {
            document.removeEventListener('keydown', onKey);
            document.removeEventListener('mousedown', onClick);
        };
    }, []);

    const pick = (entry: SearchEntry) => {
        onGo(entry.page);
        reveal(entry.name);
        setQuery('');
        setOpen(false);
        setMobileOpen(false);
        inputRef.current?.blur();
    };

    const onKeyDown = (event: React.KeyboardEvent) => {
        if (event.key === 'Escape') {
            setOpen(false);
            setMobileOpen(false);
            inputRef.current?.blur();
            return;
        }
        if (!hits.length) {
            return;
        }
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            setActive((i) => (i + (event.key === 'ArrowDown' ? 1 : -1) + hits.length) % hits.length);
        } else if (event.key === 'Enter') {
            event.preventDefault();
            pick(hits[active] || hits[0]);
        }
    };

    const listId = 'wpsp-search-results';
    const showList = open && query.trim() !== '';
    // translators: %s: what the user searched for.
    const noMatch = sprintf(__('No settings match “%s”', 'wp-scheduled-posts'), query.trim());

    return (
        <div className="wpsp-search-wrap" ref={wrapRef}>
            <button
                type="button"
                className="wpsp-icon-btn wpsp-search-toggle"
                aria-label={__('Search settings', 'wp-scheduled-posts')}
                aria-expanded={mobileOpen}
                onClick={() => {
                    setMobileOpen((o) => !o);
                    window.setTimeout(() => inputRef.current?.focus(), 0);
                }}
            >
                <Icon name="search" />
            </button>
            <div className={classNames('wpsp-searchbox', { 'is-open': mobileOpen })} role="search">
                <Icon name="search" />
                <input
                    ref={inputRef}
                    type="search"
                    value={query}
                    placeholder={__('Search settings…', 'wp-scheduled-posts')}
                    aria-label={__('Search settings', 'wp-scheduled-posts')}
                    role="combobox"
                    aria-expanded={showList}
                    aria-controls={listId}
                    aria-autocomplete="list"
                    aria-activedescendant={showList && hits[active] ? `${listId}-${active}` : undefined}
                    autoComplete="off"
                    onChange={(event) => {
                        setQuery(event.target.value);
                        setActive(0);
                        setOpen(true);
                    }}
                    onFocus={() => setOpen(true)}
                    onKeyDown={onKeyDown}
                />
                <kbd aria-hidden="true">{isMac ? '⌘K' : 'Ctrl K'}</kbd>
                {showList && (
                    <div className="wpsp-search__results" id={listId} role="listbox">
                        {hits.length ? hits.map((hit, i) => (
                            <button
                                key={`${hit.page}-${hit.label}-${i}`}
                                id={`${listId}-${i}`}
                                type="button"
                                role="option"
                                aria-selected={i === active}
                                className={classNames({ 'is-active': i === active })}
                                onMouseEnter={() => setActive(i)}
                                onClick={() => pick(hit)}
                            >
                                {hit.label}
                                <small>{hit.section ? `${hit.pageLabel} · ${hit.section}` : hit.name ? hit.pageLabel : __('Page', 'wp-scheduled-posts')}</small>
                            </button>
                        )) : (
                            <div className="wpsp-search__empty">{noMatch}</div>
                        )}
                    </div>
                )}
            </div>
        </div>
    );
};

export default SettingsSearch;
