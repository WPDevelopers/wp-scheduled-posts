import { __ } from '@wordpress/i18n';

// The app's pages. Settings tabs come from the PHP settings config (so tabs Pro or another
// extension adds show up on their own); Dashboard, Changelog and the Free License page are
// screens of this app.

export type GroupId = 'overview' | 'content' | 'social' | 'settings' | 'account';

export type NavItem = {
    id: string;          // quickbuilder tab id, or a native view id
    slug: string;        // the ?tab= value
    label: string;
    icon: string;
    group: GroupId;
    native: boolean;     // rendered by this app rather than by quickbuilder
    tag?: 'pro' | 'new';
};

export const DASHBOARD = 'dashboard';
export const CHANGELOG = 'changelog';
export const LICENSE_FREE = 'license_free';
const LICENSE_TAB = 'layout_license';

export const GROUPS: { id: GroupId; label: string }[] = [
    { id: 'overview', label: __('Overview', 'wp-scheduled-posts') },
    { id: 'content', label: __('Content', 'wp-scheduled-posts') },
    { id: 'social', label: __('Social', 'wp-scheduled-posts') },
    { id: 'settings', label: __('Settings', 'wp-scheduled-posts') },
    { id: 'account', label: __('Account', 'wp-scheduled-posts') },
];

// Where the known tabs live. `slug` keeps the ?tab= values older links and notices use.
const KNOWN: Record<string, { group: GroupId; icon: string; slug: string; tag?: 'new' }> = {
    layout_calendar: { group: 'content', icon: 'calendar', slug: 'calendar' },
    layout_scheduling_hub: { group: 'content', icon: 'clock', slug: 'advanced-schedule' },
    layout_social_profile: { group: 'social', icon: 'share', slug: 'social-profile' },
    layout_social_template: { group: 'social', icon: 'template', slug: 'social-template' },
    layout_general: { group: 'settings', icon: 'gear', slug: 'general' },
    layout_email_notify: { group: 'settings', icon: 'mail', slug: 'email-notify' },
    layout_ai: { group: 'settings', icon: 'sparkle', slug: 'ai' },
    layout_mcp: { group: 'settings', icon: 'plug', slug: 'mcp', tag: 'new' },
    [LICENSE_TAB]: { group: 'account', icon: 'key', slug: 'license' },
};

const plain = (label: any) => (typeof label === 'string' ? label.replace(/<[^>]*>/g, '').trim() : '');

export const buildNav = (tabs: any[], isPro: boolean): NavItem[] => {
    const items: NavItem[] = [{
        id: DASHBOARD, slug: 'dashboard', label: __('Dashboard', 'wp-scheduled-posts'), icon: 'dashboard', group: 'overview', native: true,
    }];

    (tabs || []).forEach((tab) => {
        if (!tab || !tab.id) {
            return;
        }
        const known = KNOWN[tab.id];
        items.push({
            id: tab.id,
            slug: known ? known.slug : String(tab.id).replace(/^layout_/, '').replace(/_/g, '-'),
            label: plain(tab.label) || String(tab.id),
            icon: known ? known.icon : 'gear',
            group: known ? known.group : 'settings',
            native: false,
            tag: tab.is_pro && !isPro ? 'pro' : known ? known.tag : undefined,
        });
    });

    // Without Pro there is no license tab; show the page that explains how to get one.
    if (!items.some((item) => item.id === LICENSE_TAB)) {
        items.push({
            id: LICENSE_FREE, slug: 'license', label: __('License', 'wp-scheduled-posts'), icon: 'key', group: 'account', native: true,
        });
    }
    items.push({
        id: CHANGELOG, slug: 'changelog', label: __('Changelog', 'wp-scheduled-posts'), icon: 'history', group: 'account', native: true,
    });

    return items;
};

// Which page a URL opens. The Calendar submenu page opens the calendar.
export const viewFromLocation = (items: NavItem[], search: string): string => {
    const params = new URLSearchParams(search);
    if ((params.get('page') || '').indexOf('-calendar') !== -1) {
        return 'layout_calendar';
    }
    // Some older links wrap the value in quotes (tab="general").
    const slug = (params.get('tab') || '').replace(/^["']|["']$/g, '');
    const match = slug && items.find((item) => item.slug === slug || item.id === slug);
    return match ? match.id : DASHBOARD;
};

export const urlFor = (item: NavItem): string => {
    const url = new URL(window.location.href);
    url.searchParams.set('page', 'schedulepress');
    if (item.id === DASHBOARD) {
        url.searchParams.delete('tab');
    } else {
        url.searchParams.set('tab', item.slug);
    }
    return url.pathname + url.search + url.hash;
};
