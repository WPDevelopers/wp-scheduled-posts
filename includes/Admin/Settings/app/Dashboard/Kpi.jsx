import { __, sprintf } from '@wordpress/i18n';
import { CalendarIcon, CalendarCheckIcon, CheckIcon, ClockIcon, AlertIcon, RefreshIcon, BellOffIcon, LockIcon } from '../Shell/icons';
import { relative } from './helpers';

const Cell = ({ icon, tone, value, label, chip, chipTone, chipTitle, locked, loading }) => (
    <div className={'wpsp-d-stat' + (locked ? ' is-locked' : '')}>
        <div className={'wpsp-d-stat-icon' + (tone ? ' is-' + tone : '')}>{icon}</div>
        <div className="wpsp-d-stat-value">{loading ? <span className="wpsp-d-skel" aria-hidden="true" /> : value}</div>
        {chip && !loading && <span className={'wpsp-d-chip' + (chipTone ? ' is-' + chipTone : '')} title={chipTitle}>{locked ? <LockIcon /> : null}{chip}{chipTitle ? <span className="screen-reader-text">{' ' + chipTitle}</span> : null}</span>}
        <div className="wpsp-d-stat-label" title={label}>{label}</div>
    </div>
);

/** "+8%" / "−3%": this month so far against the same days of last month; empty when last month had none. */
const trend = (now, before) => {
    if (!before || now === undefined) {
        return '';
    }
    const pct = Math.round(((now - before) / before) * 100);
    const signed = (pct > 0 ? '+' : pct < 0 ? '−' : '') + Math.abs(pct);
    /* translators: %s: change in percent with its sign, for example +8 or −3 */
    return sprintf(__('%s%%', 'wp-scheduled-posts'), signed);
};

// Four numbers come from SchedulePress itself; the next three exist only with Pro and count what is waiting
// (Pro keeps no record of runs that already happened, so there is no "republished" total).
const Kpi = ({ data, loading, isPro }) => {
    const kpi = data ? data.kpi : {};
    const pro = data ? data.pro_kpi : null;
    const next = data && data.upcoming.length ? data.upcoming[0] : null;
    const proValue = (key) => (pro && pro[key] !== undefined && pro[key] !== null ? pro[key] : '–');
    const locked = !isPro;
    // Pro older than this page sends no numbers: say why the cell is empty.
    const outdated = !!data && isPro && proValue('advanced_scheduled') === '–';
    const proChip = locked ? __('Pro', 'wp-scheduled-posts') : (outdated ? __('Update Pro', 'wp-scheduled-posts') : '');
    const proTitle = outdated ? __('Update SchedulePress Pro to see this number', 'wp-scheduled-posts') : undefined;

    return (
        <section className="wpsp-d-glance" aria-label={__('At a glance', 'wp-scheduled-posts')}>
            <Cell loading={loading} icon={<CalendarIcon />} value={kpi.scheduled} label={__('Scheduled Posts', 'wp-scheduled-posts')} />
            <Cell loading={loading} icon={<CheckIcon />} value={kpi.published_this_month} label={__('Published This Month', 'wp-scheduled-posts')} chip={trend(kpi.published_this_month, kpi.published_last_month)} chipTitle={__('Compared with the same days last month', 'wp-scheduled-posts')} />
            <Cell loading={loading} icon={<ClockIcon />} value={kpi.going_live_today} label={__('Going Live Today', 'wp-scheduled-posts')} chip={kpi.going_live_today > 0 && next ? relative(next.date_gmt) : ''} />
            <Cell loading={loading} icon={<AlertIcon />} tone="miss" value={kpi.missed} label={__('Missed Schedule', 'wp-scheduled-posts')} chip={kpi.missed > 0 ? __('Needs review', 'wp-scheduled-posts') : ''} chipTone="miss" />
            <Cell loading={loading} locked={locked} icon={<CalendarCheckIcon />} value={locked ? '–' : proValue('advanced_scheduled')} label={__('Advanced Schedules', 'wp-scheduled-posts')} chip={proChip} chipTitle={proTitle} />
            <Cell loading={loading} locked={locked} icon={<BellOffIcon />} value={locked ? '–' : proValue('unpublish_pending')} label={__('Scheduled to Unpublish', 'wp-scheduled-posts')} chip={proChip} chipTitle={proTitle} />
            <Cell loading={loading} locked={locked} icon={<RefreshIcon />} value={locked ? '–' : proValue('republish_pending')} label={__('Scheduled to Republish', 'wp-scheduled-posts')} chip={proChip} chipTitle={proTitle} />
        </section>
    );
};

export default Kpi;
