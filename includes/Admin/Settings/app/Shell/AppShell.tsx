import { __, sprintf } from '@wordpress/i18n';
import classNames from 'classnames';
import { useBuilderContext } from 'quickbuilder';
import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import Icon from './Icon';
import { buildNav, CHANGELOG, DASHBOARD, GROUPS, LICENSE_FREE, NavItem, urlFor, viewFromLocation } from './nav';
import { onSaveState, SaveState } from './saveState';
import SettingsSearch from './SettingsSearch';
import { applyBodyTheme, getThemePref, onSystemThemeChange, resolveTheme, saveThemePref, ThemePref } from './theme';
import WhatsNew, { hasUnseenRelease } from './WhatsNew';
import Dashboard from '../Views/Dashboard';
import Changelog from '../Views/Changelog';
import LicenseFree from '../Views/LicenseFree';

const PRICING_URL = 'https://schedulepress.com/#pricing';

type Props = { wpspObject: any; children: React.ReactNode };

// Keep WordPress's own SchedulePress submenu in step with the page shown.
const syncWpSubmenu = (item: NavItem) => {
    const menu = document.querySelector('#toplevel_page_schedulepress .wp-submenu');
    if (!menu) {
        return;
    }
    const want = item.id === DASHBOARD ? 'page=schedulepress' : item.id === 'layout_calendar' ? 'page=schedulepress-calendar' : 'tab=general';
    const links = Array.from(menu.querySelectorAll('a'));
    const match = links.find((link) => {
        const href = link.getAttribute('href') || '';
        return want === 'page=schedulepress' ? /page=schedulepress($|&(?!tab))/.test(href) && !/tab=/.test(href) : href.indexOf(want) !== -1;
    });
    if (!match) {
        return;
    }
    links.forEach((link) => {
        link.classList.remove('current');
        if (link.parentElement) {
            link.parentElement.classList.remove('current');
        }
    });
    match.classList.add('current');
    if (match.parentElement) {
        match.parentElement.classList.add('current');
    }
};

const AppShell = ({ wpspObject, children }: Props) => {
    const builder = useBuilderContext();
    const tabs = (wpspObject?.settings?.tabs || []) as any[];
    const isPro = Boolean(wpspObject?.pro_version);
    const nav = useMemo(() => buildNav(tabs, isPro), [tabs, isPro]);

    const [view, setView] = useState(() => viewFromLocation(nav, window.location.search));
    const [navOpen, setNavOpen] = useState(false);
    const [drawerOpen, setDrawerOpen] = useState(false);
    const [unseen, setUnseen] = useState(() => hasUnseenRelease(wpspObject?.changelog));
    const [themePref, setThemePref] = useState<ThemePref>(getThemePref);
    const [systemTick, setSystemTick] = useState(0);
    const [saveState, setSaveState] = useState<SaveState>('idle');
    const burgerRef = useRef<HTMLButtonElement>(null);
    const navRef = useRef<HTMLElement>(null);
    const requested = useRef<string | null>(null);

    const theme = resolveTheme(themePref);
    const current = nav.find((item) => item.id === view) || nav[0];
    const group = GROUPS.find((g) => g.id === current.group);

    // Theme
    useEffect(() => {
        applyBodyTheme(theme);
    }, [theme, systemTick]);
    useEffect(() => onSystemThemeChange(() => setSystemTick((n) => n + 1)), []);
    const chooseTheme = (pref: ThemePref) => {
        saveThemePref(pref);
        setThemePref(pref);
    };

    // Save indicator
    useEffect(() => {
        let timer: number | undefined;
        const off = onSaveState((state) => {
            window.clearTimeout(timer);
            setSaveState(state);
            if (state === 'saved') {
                timer = window.setTimeout(() => setSaveState('idle'), 2500);
            }
        });
        return () => {
            off();
            window.clearTimeout(timer);
        };
    }, []);

    // Page changes: quickbuilder shows the tab, the URL and WP's submenu follow.
    const go = useCallback((id: string, options: { replace?: boolean } = {}) => {
        const item = nav.find((entry) => entry.id === id) || nav[0];
        setView(item.id);
        setNavOpen(false);
        if (!item.native) {
            requested.current = item.id;
            builder.setActiveTab(item.id);
        }
        const url = urlFor(item);
        if (options.replace) {
            window.history.replaceState({ wpspView: item.id }, '', url);
        } else if (url !== window.location.pathname + window.location.search + window.location.hash) {
            window.history.pushState({ wpspView: item.id }, '', url);
        }
        syncWpSubmenu(item);
        window.scrollTo(0, 0);
    }, [nav, builder]);

    useEffect(() => {
        go(view, { replace: true });
        const onPop = () => go(viewFromLocation(nav, window.location.search), { replace: true });
        window.addEventListener('popstate', onPop);
        return () => window.removeEventListener('popstate', onPop);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    // quickbuilder can switch tabs itself (in-field links call setActiveTab); follow it.
    // Only a change counts: on load quickbuilder still holds its default tab.
    const qbActive = builder?.config?.active;
    const lastQbActive = useRef(qbActive);
    useEffect(() => {
        if (qbActive === lastQbActive.current) {
            return;
        }
        lastQbActive.current = qbActive;
        if (qbActive && qbActive !== requested.current && nav.some((item) => item.id === qbActive && !item.native)) {
            go(qbActive, { replace: true });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [qbActive]);

    // Mobile drawer: Escape closes, focus moves in and back.
    useEffect(() => {
        if (!navOpen && !drawerOpen) {
            return;
        }
        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setNavOpen(false);
                setDrawerOpen(false);
            }
        };
        document.addEventListener('keydown', onKey);
        return () => document.removeEventListener('keydown', onKey);
    }, [navOpen, drawerOpen]);
    useEffect(() => {
        if (navOpen) {
            const first = navRef.current?.querySelector('button');
            if (first) {
                (first as HTMLButtonElement).focus();
            }
        } else if (document.activeElement && navRef.current?.contains(document.activeElement)) {
            burgerRef.current?.focus();
        }
    }, [navOpen]);

    const openWhatsNew = () => {
        setDrawerOpen(true);
        setUnseen(false);
    };

    const nativeView = current.native ? current.id : null;
    const releases = wpspObject?.changelog || [];
    const version = wpspObject?.free_version;

    return (
        <div className={classNames('wpsp-app', { 'is-nav-open': navOpen })} data-theme={theme}>
            <aside className="wpsp-app__side" aria-label={__('SchedulePress', 'wp-scheduled-posts')}>
                <div className="wpsp-app__brand">
                    <img src={`${wpspObject?.image_path}wpsp-icon.svg`} alt="" width={32} height={32} />
                    <div>
                        <strong>SchedulePress</strong>
                        <small>{isPro ? __('Pro', 'wp-scheduled-posts') : __('Free', 'wp-scheduled-posts')}</small>
                    </div>
                </div>
                <nav className="wpsp-app__nav" ref={navRef}>
                    {GROUPS.map((g) => {
                        const items = nav.filter((item) => item.group === g.id);
                        if (!items.length) {
                            return null;
                        }
                        return (
                            <div className="wpsp-app__nav-group" key={g.id} role="group" aria-label={g.label}>
                                <h6>{g.label}</h6>
                                {items.map((item) => (
                                    <button
                                        key={item.id}
                                        type="button"
                                        title={item.label}
                                        aria-current={item.id === current.id ? 'page' : undefined}
                                        onClick={() => go(item.id)}
                                    >
                                        <Icon name={item.icon} />
                                        <span className="wpsp-app__nav-label">{item.label}</span>
                                        {item.tag === 'pro' && <span className="wpsp-tag wpsp-tag--pro">{__('PRO', 'wp-scheduled-posts')}</span>}
                                        {item.tag === 'new' && <span className="wpsp-tag wpsp-tag--new">{__('NEW', 'wp-scheduled-posts')}</span>}
                                    </button>
                                ))}
                            </div>
                        );
                    })}
                </nav>
                <div className="wpsp-app__side-foot">
                    <div className="wpsp-theme-switch" role="group" aria-label={__('Color theme', 'wp-scheduled-posts')}>
                        {([
                            ['light', 'sun', __('Light', 'wp-scheduled-posts')],
                            ['dark', 'moon', __('Dark', 'wp-scheduled-posts')],
                            ['system', 'monitor', __('Auto', 'wp-scheduled-posts')],
                        ] as [ThemePref, string, string][]).map(([pref, icon, label]) => (
                            <button key={pref} type="button" aria-pressed={themePref === pref} title={pref === 'system' ? __('Match your system', 'wp-scheduled-posts') : label} onClick={() => chooseTheme(pref)}>
                                <Icon name={icon} />
                                <span>{label}</span>
                            </button>
                        ))}
                    </div>
                    <div className="wpsp-app__version">
                        <span>
                            {version && sprintf(__('v%s', 'wp-scheduled-posts'), version)}
                            {isPro && ` · ${sprintf(__('Pro %s', 'wp-scheduled-posts'), wpspObject.pro_version)}`}
                        </span>
                        <button type="button" className="wpsp-link" onClick={openWhatsNew}>{__("What's new", 'wp-scheduled-posts')}</button>
                    </div>
                </div>
            </aside>

            <div className="wpsp-app__main">
                <header className="wpsp-app__top">
                    <button
                        ref={burgerRef}
                        type="button"
                        className="wpsp-icon-btn wpsp-app__burger"
                        aria-label={__('Open SchedulePress menu', 'wp-scheduled-posts')}
                        aria-expanded={navOpen}
                        onClick={() => setNavOpen((open) => !open)}
                    >
                        <Icon name="menu" />
                    </button>
                    <div className="wpsp-app__title">
                        <div className="wpsp-app__crumb">{`SchedulePress / ${group ? group.label : ''}`}</div>
                        <h1>{current.label}</h1>
                    </div>
                    <SettingsSearch tabs={tabs} nav={nav} onGo={go} />
                    <div className={classNames('wpsp-save-state', `is-${saveState}`)} role="status" title={__('Settings save as you change them', 'wp-scheduled-posts')}>
                        <i aria-hidden="true" />
                        <span>
                            {saveState === 'saving' && __('Saving…', 'wp-scheduled-posts')}
                            {saveState === 'error' && __('Not saved', 'wp-scheduled-posts')}
                            {(saveState === 'idle' || saveState === 'saved') && __('All changes saved', 'wp-scheduled-posts')}
                        </span>
                    </div>
                    <button
                        type="button"
                        className="wpsp-icon-btn"
                        aria-label={theme === 'dark' ? __('Switch to light mode', 'wp-scheduled-posts') : __('Switch to dark mode', 'wp-scheduled-posts')}
                        title={theme === 'dark' ? __('Light mode', 'wp-scheduled-posts') : __('Dark mode', 'wp-scheduled-posts')}
                        onClick={() => chooseTheme(theme === 'dark' ? 'light' : 'dark')}
                    >
                        <Icon name={theme === 'dark' ? 'sun' : 'moon'} />
                    </button>
                    <button type="button" className="wpsp-icon-btn" aria-label={__("What's new", 'wp-scheduled-posts')} title={__("What's new", 'wp-scheduled-posts')} onClick={openWhatsNew}>
                        <Icon name="bell" />
                        {unseen && <span className="wpsp-icon-btn__dot" />}
                    </button>
                    {!isPro && (
                        <a className="wpsp-btn wpsp-btn--pro wpsp-app__upgrade" href={PRICING_URL} target="_blank" rel="noopener noreferrer">
                            {__('Upgrade to Pro', 'wp-scheduled-posts')}
                        </a>
                    )}
                </header>

                <main className="wpsp-app__content">
                    {nativeView === DASHBOARD && <Dashboard wpspObject={wpspObject} onGo={go} />}
                    {nativeView === CHANGELOG && <Changelog releases={releases} installed={version} />}
                    {nativeView === LICENSE_FREE && <LicenseFree />}
                    {/* quickbuilder stays mounted: it holds the values and saves them. */}
                    <div className={classNames('wpsp-app__settings', `wpsp-view-${current.id}`)} hidden={Boolean(nativeView)}>
                        {children}
                    </div>
                </main>
            </div>

            <div className={classNames('wpsp-scrim', { 'is-open': navOpen || drawerOpen })} onClick={() => { setNavOpen(false); setDrawerOpen(false); }} />
            <WhatsNew open={drawerOpen} releases={releases} onClose={() => setDrawerOpen(false)} onViewAll={() => { setDrawerOpen(false); go(CHANGELOG); }} />
        </div>
    );
};

export default AppShell;
