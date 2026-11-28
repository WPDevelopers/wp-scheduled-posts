import { useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Shell from '../Shell/Shell';
import PageHeader from '../Shell/PageHeader';
import { ArrowLeftIcon, CheckIcon } from '../Shell/icons';
import { pageInfo } from '../Shell/pages';
import SocialToolbar from './fields/Social/SocialToolbar';
import './settings-shell.css';
import './tabs.css';

// Shown once something was changed: settings save on their own, this says whether the last save went through.
const SaveStatus = ({ state }) => {
    if (!state) {
        return null;
    }
    const text = {
        saving: __('Saving…', 'wp-scheduled-posts'),
        saved: __('All changes are saved to your site database.', 'wp-scheduled-posts'),
        error: __('The last change could not be saved. Check your connection and change it again.', 'wp-scheduled-posts'),
    }[state];
    return (
        <div className={'wpsp-d-savebar is-' + state} role="status" aria-live="polite">
            <span className="wpsp-d-savebar-ic" aria-hidden="true">{state === 'error' ? '!' : <CheckIcon />}</span>
            {text}
        </div>
    );
};

const tabUrl = (shell, id) => (id === 'layout_calendar' ? shell.calendar_url : shell.settings_url + '&tab=' + id);

/**
 * The Dashboard's frame around the Settings app. Its tabs become the sidebar links and switch in place
 * (the address bar follows, so a reload or the Back button keeps the tab).
 */
const SettingsShell = ({ tabs, active, setActiveTab, shell = {}, freeVersion, proVersion, saveState, children }) => {
    const ids = tabs.map((t) => t.id);
    const nav = [
        { key: 'dashboard', label: __('Dashboard', 'wp-scheduled-posts'), url: shell.dashboard_url },
        ...tabs.map((t) => ({ key: t.id, label: t.label, url: tabUrl(shell, t.id) })),
    ];

    const onNavigate = (item, e) => {
        if (!ids.includes(item.key) || e.metaKey || e.ctrlKey || e.shiftKey || e.button === 1) {
            return; // the Dashboard, or a new tab/window: a normal link
        }
        e.preventDefault();
        setActiveTab(item.key);
        window.history.pushState({ wpspTab: item.key }, '', item.url);
        window.scrollTo(0, 0);
    };

    useEffect(() => {
        const onPop = () => {
            const params = new URLSearchParams(window.location.search);
            const id = params.get('page') === 'schedulepress-calendar' ? 'layout_calendar' : params.get('tab') || 'layout_general';
            if (ids.includes(id)) {
                setActiveTab(id);
            }
        };
        window.addEventListener('popstate', onPop);
        return () => window.removeEventListener('popstate', onPop);
    }, [ids.join()]);

    const current = tabs.find((t) => t.id === active);
    const { title, sub, docs } = pageInfo(active, current ? current.label : '');

    return (
        <Shell nav={nav} current={active} onNavigate={onNavigate} logo={shell.logo} freeVersion={freeVersion} proVersion={proVersion} isPro={shell.is_pro} upgradeUrl={shell.upgrade_url}>
            <PageHeader
                title={title}
                sub={sub}
                docs={docs}
                dashboardUrl={shell.dashboard_url}
                actions={shell.dashboard_url ? <a className="wpsp-d-btn" href={shell.dashboard_url}><ArrowLeftIcon /> {__('Back to Dashboard', 'wp-scheduled-posts')}</a> : null}
            />
            {active === 'layout_social_profile' && <SocialToolbar />}
            {children}
            <SaveStatus state={saveState} />
        </Shell>
    );
};

export default SettingsShell;
