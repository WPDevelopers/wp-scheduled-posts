import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { getTheme, setTheme } from './theme';

const MoonIcon = () => (
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z" /></svg>
);
const SunIcon = () => (
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4" /><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41" /></svg>
);

// Dark mode on/off, as in the new design's header (also on the setup screen).
export const ThemeToggle = () => {
    const [theme, set] = useState(getTheme());
    const dark = theme === 'dark';
    return (
        <button
            type="button"
            className="wpsp-d-btn wpsp-d-theme"
            aria-pressed={dark}
            aria-label={__('Dark mode', 'wp-scheduled-posts')}
            title={dark ? __('Switch to light mode', 'wp-scheduled-posts') : __('Switch to dark mode', 'wp-scheduled-posts')}
            onClick={() => { const next = dark ? 'light' : 'dark'; setTheme(next); set(next); }}
        >
            {dark ? <SunIcon /> : <MoonIcon />}
        </button>
    );
};

// Crumbs, title and one line under it; buttons on the right. Same on every SchedulePress page.
const PageHeader = ({ title, sub, docs, dashboardUrl, actions }) => (
    <header className="wpsp-d-topbar">
        <div>
            <div className="wpsp-d-crumbs">
                {dashboardUrl ? <a href={dashboardUrl}>{__('Dashboard', 'wp-scheduled-posts')}</a> : 'SchedulePress'}
                {' · '}
                <b>{title}</b>
            </div>
            <h1 className="wpsp-d-title">{title}</h1>
            {sub && (
                <p className="wpsp-d-sub">
                    {sub}
                    {docs && (
                        <>
                            {' '}
                            <a href={docs} target="_blank" rel="noopener noreferrer">
                                {__('Read the docs', 'wp-scheduled-posts')} ↗
                                <span className="screen-reader-text">{__('(opens in a new tab)', 'wp-scheduled-posts')}</span>
                            </a>
                        </>
                    )}
                </p>
            )}
        </div>
        <div className="wpsp-d-actions">
            <ThemeToggle />
            {actions}
        </div>
    </header>
);

export default PageHeader;
