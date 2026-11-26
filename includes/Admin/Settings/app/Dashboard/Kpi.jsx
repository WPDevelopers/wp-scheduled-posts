import { __ } from '@wordpress/i18n';
import { CalendarIcon, CalendarCheckIcon, CheckIcon, ClockIcon, AlertIcon, RefreshIcon, BellOffIcon, LockIcon } from './icons';
import { relative } from './helpers';

// Four numbers come from SchedulePress itself; the other four exist only with Pro.
const Cell = ({ icon, tone, value, label, chip, chipTone, locked, loading }) => (
    <div className={'wpsp-d-stat' + (locked ? ' is-locked' : '')}>
        <div className={'wpsp-d-stat-icon' + (tone ? ' is-' + tone : '')}>{icon}</div>
        <div className="wpsp-d-stat-value">{loading ? <span className="wpsp-d-skel" aria-hidden="true" /> : value}</div>
        {chip && !loading && <span className={'wpsp-d-chip' + (chipTone ? ' is-' + chipTone : '')}>{locked ? <LockIcon /> : null}{chip}</span>}
        <div className="wpsp-d-stat-label" title={label}>{label}</div>
    </div>
);

const Kpi = ({ data, loading, isPro }) => {
    const kpi = data ? data.kpi : {};
    const pro = data ? data.pro_kpi : null;
    const next = data && data.upcoming.length ? data.upcoming[0] : null;
    const proValue = (key) => (pro && pro[key] !== undefined && pro[key] !== null ? pro[key] : '–');
    const locked = !isPro;

    return (
        <section className="wpsp-d-glance" aria-label={__('At a glance', 'wp-scheduled-posts')}>
            <Cell loading={loading} icon={<CalendarIcon />} value={kpi.scheduled} label={__('Scheduled Posts', 'wp-scheduled-posts')} />
            <Cell loading={loading} icon={<CheckIcon />} value={kpi.published_this_month} label={__('Published This Month', 'wp-scheduled-posts')} />
            <Cell loading={loading} icon={<ClockIcon />} value={kpi.going_live_today} label={__('Going Live Today', 'wp-scheduled-posts')} chip={kpi.going_live_today > 0 && next ? relative(next.date_gmt) : ''} />
            <Cell loading={loading} icon={<AlertIcon />} tone="miss" value={kpi.missed} label={__('Missed Schedule', 'wp-scheduled-posts')} chip={kpi.missed > 0 ? __('Needs review', 'wp-scheduled-posts') : ''} chipTone="miss" />
            <Cell loading={loading} locked={locked} icon={<RefreshIcon />} value={locked ? '–' : proValue('auto_republished')} label={__('Auto-Republished', 'wp-scheduled-posts')} chip={locked ? __('Pro', 'wp-scheduled-posts') : ''} />
            <Cell loading={loading} locked={locked} icon={<CalendarCheckIcon />} value={locked ? '–' : proValue('advanced_scheduled')} label={__('Advanced Scheduled Posts', 'wp-scheduled-posts')} chip={locked ? __('Pro', 'wp-scheduled-posts') : ''} />
            <Cell loading={loading} locked={locked} icon={<BellOffIcon />} value={locked ? '–' : proValue('unpublished')} label={__('Unpublished Posts', 'wp-scheduled-posts')} chip={locked ? __('Pro', 'wp-scheduled-posts') : ''} />
            <Cell loading={loading} locked={locked} icon={<RefreshIcon />} value={locked ? '–' : proValue('republished')} label={__('Republished Posts', 'wp-scheduled-posts')} chip={locked ? __('Pro', 'wp-scheduled-posts') : ''} />
        </section>
    );
};

export default Kpi;
