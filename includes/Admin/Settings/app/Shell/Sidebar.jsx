import { __, sprintf } from '@wordpress/i18n';
import { GridIcon, GearIcon, CalendarSmallIcon, MailIcon, UserIcon, TemplateIcon, SparkIcon, HubIcon, LockLargeIcon, PlugIcon } from './icons';

// Keys are the Settings tab ids, so a tab added by a filter still gets a link (with the default icon).
const ICONS = {
    dashboard: GridIcon,
    layout_general: GearIcon,
    layout_calendar: CalendarSmallIcon,
    layout_email_notify: MailIcon,
    layout_mcp: PlugIcon,
    layout_social_profile: UserIcon,
    layout_social_template: TemplateIcon,
    layout_ai: SparkIcon,
    layout_scheduling_hub: HubIcon,
    layout_license: LockLargeIcon,
};

const Sidebar = ({ nav = [], current, onNavigate, logo, freeVersion, proVersion, children }) => (
    <aside className="wpsp-d-side">
        <div className="wpsp-d-brand">
            {logo && <img className="wpsp-d-logo" src={logo} alt="" width="36" height="36" />}
            <div className="wpsp-d-brand-info">
                <strong>SchedulePress</strong>
                <span>
                    {freeVersion ? (
                        /* translators: %s: version of the free SchedulePress plugin */
                        sprintf(__('Core %s', 'wp-scheduled-posts'), freeVersion)
                    ) : null}
                    {proVersion ? (
                        <>
                            {' · '}
                            <b>
                                {
                                    /* translators: %s: version of SchedulePress Pro */
                                    sprintf(__('Pro %s', 'wp-scheduled-posts'), proVersion)
                                }
                            </b>
                        </>
                    ) : null}
                </span>
            </div>
        </div>
        <nav aria-label={__('SchedulePress', 'wp-scheduled-posts')}>
            <div className="wpsp-d-nav-title">{__('Main', 'wp-scheduled-posts')}</div>
            <ul className="wpsp-d-nav">
                {nav.map((item) => {
                    const Icon = ICONS[item.key] || GearIcon;
                    const on = item.key === current;
                    return (
                        <li key={item.key}>
                            <a
                                href={item.url}
                                className={on ? 'is-current' : ''}
                                aria-current={on ? 'page' : undefined}
                                onClick={onNavigate ? (e) => onNavigate(item, e) : undefined}
                            >
                                <span className="wpsp-d-nav-ic"><Icon /></span>
                                {item.label}
                            </a>
                        </li>
                    );
                })}
            </ul>
        </nav>
        {children}
    </aside>
);

export default Sidebar;
