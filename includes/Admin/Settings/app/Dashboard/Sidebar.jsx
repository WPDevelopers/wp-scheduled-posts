import { __, sprintf } from '@wordpress/i18n';
import { GridIcon, GearIcon, CalendarSmallIcon, MailIcon, UserIcon, TemplateIcon, SparkIcon, HubIcon, LockLargeIcon } from './icons';

const ICONS = {
    dashboard: GridIcon,
    general: GearIcon,
    calendar: CalendarSmallIcon,
    'email-notify': MailIcon,
    'social-profile': UserIcon,
    'social-templates': TemplateIcon,
    ai: SparkIcon,
    'scheduling-hub': HubIcon,
    license: LockLargeIcon,
};

// The links come from PHP (real pages and Settings tabs only). On this page "Dashboard" is the current one.
const Sidebar = ({ nav = [], logo, freeVersion, proVersion }) => (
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
                    const Icon = ICONS[item.key];
                    const current = item.key === 'dashboard';
                    return (
                        <li key={item.key}>
                            <a href={item.url} className={current ? 'is-current' : ''} aria-current={current ? 'page' : undefined}>
                                <span className="wpsp-d-nav-ic">{Icon ? <Icon /> : null}</span>
                                {item.label}
                            </a>
                        </li>
                    );
                })}
            </ul>
        </nav>
    </aside>
);

export default Sidebar;
