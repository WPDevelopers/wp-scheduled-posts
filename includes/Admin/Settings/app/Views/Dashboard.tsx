import apiFetch from '@wordpress/api-fetch';
import { __, _n, sprintf } from '@wordpress/i18n';
import classNames from 'classnames';
import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import Icon from '../Shell/Icon';
import { ReleaseItems } from '../Shell/WhatsNew';
import { formatReleaseDate, Release } from './Changelog';

type Post = {
    id: number; title: string; type_label: string; category: string; author: string;
    date: string; date_gmt: string; edit_url: string; share: boolean;
};
type Profile = { network: string; label: string; enabled: boolean; total: number; active: number };
type Data = {
    now: string;
    user: string;
    is_pro: boolean;
    kpi: {
        scheduled: number; next: Post | null; published_30d: number; drafts: number;
        late_posts: number; late_shares: number; cron_disabled: boolean;
    };
    upcoming: Post[];
    upcoming_days: number;
    published_daily: { date: string; count: number }[];
    profiles: Profile[];
    setup: { post_types: boolean; profile: boolean; scheduled: boolean; email: boolean; license: boolean };
    links: { new_post: string; drafts: string };
};

type Props = { wpspObject: any; onGo: (id: string) => void };

const PRICING_URL = 'https://schedulepress.com/#pricing';
const NETWORK_ICON: Record<string, string> = { twitter: 'twitter-x.svg', google_business: 'google_business.svg' };

// Site-time "Y-m-d H:i:s" → parts, without letting the browser's time zone move it.
const siteDay = (date: string) => date.slice(0, 10);
const parseDay = (day: string) => {
    const [y, m, d] = day.split('-').map(Number);
    return new Date(y, m - 1, d);
};
const addDays = (day: string, n: number) => {
    const date = parseDay(day);
    date.setDate(date.getDate() + n);
    const pad = (v: number) => String(v).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
};
const timeOf = (date: string) => {
    const [h, min] = date.slice(11, 16).split(':').map(Number);
    const d = new Date(2000, 0, 1, h, min);
    return d.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
};

const greeting = (now: string) => {
    const hour = Number(now.slice(11, 13));
    if (hour < 12) {
        return __('Good morning', 'wp-scheduled-posts');
    }
    if (hour < 18) {
        return __('Good afternoon', 'wp-scheduled-posts');
    }
    return __('Good evening', 'wp-scheduled-posts');
};

const Status = ({ kind, icon, children }: { kind: 'ok' | 'warn' | 'bad'; icon: string; children: React.ReactNode }) => (
    <span className={`wpsp-status wpsp-status--${kind}`}><Icon name={icon} strokeWidth={3} />{children}</span>
);

/* ---------- KPI row ---------- */

const Kpi = ({ label, icon, value, children }: { label: string; icon: string; value: React.ReactNode; children?: React.ReactNode }) => (
    <div className="wpsp-card wpsp-kpi">
        <div className="wpsp-kpi__top">
            <span>{label}</span>
            <span className="wpsp-kpi__icon"><Icon name={icon} /></span>
        </div>
        <div className="wpsp-kpi__value">{value}</div>
        <div className="wpsp-kpi__sub">{children}</div>
    </div>
);

/* ---------- Upcoming week ---------- */

const Upcoming = ({ data, onGo }: { data: Data; onGo: Props['onGo'] }) => {
    const today = siteDay(data.now);
    const days = useMemo(() => Array.from({ length: data.upcoming_days }, (_, i) => addDays(today, i)), [today, data.upcoming_days]);
    const byDay = useMemo(() => {
        const map: Record<string, Post[]> = {};
        data.upcoming.forEach((post) => {
            const key = siteDay(post.date);
            (map[key] = map[key] || []).push(post);
        });
        return map;
    }, [data.upcoming]);
    const firstBusy = days.find((day) => byDay[day]?.length) || today;
    const [selected, setSelected] = useState(firstBusy);
    const posts = byDay[selected] || [];
    const selectedLabel = parseDay(selected).toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric' });

    return (
        <div className="wpsp-card wpsp-upcoming">
            <div className="wpsp-card__head">
                <div>
                    <h2>{__('Upcoming', 'wp-scheduled-posts')}</h2>
                    <p>{__('Scheduled posts for the next 7 days', 'wp-scheduled-posts')}</p>
                </div>
                <button type="button" className="wpsp-link" onClick={() => onGo('layout_calendar')}>{__('View calendar', 'wp-scheduled-posts')} →</button>
            </div>
            <div className="wpsp-card__body">
                <div className="wpsp-week" role="group" aria-label={__('Pick a day', 'wp-scheduled-posts')}>
                    {days.map((day, i) => {
                        const count = (byDay[day] || []).length;
                        const date = parseDay(day);
                        const name = i === 0 ? __('Today', 'wp-scheduled-posts') : date.toLocaleDateString(undefined, { weekday: 'short' });
                        // translators: 1: day, e.g. "Monday, 28 December", 2: number of posts.
                        const label = sprintf(_n('%1$s, %2$d post', '%1$s, %2$d posts', count, 'wp-scheduled-posts'), date.toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric' }), count);
                        return (
                            <button key={day} type="button" aria-pressed={day === selected} aria-label={label} onClick={() => setSelected(day)}>
                                <small>{name}</small>
                                <b>{date.getDate()}</b>
                                <span className="wpsp-week__pips" aria-hidden="true">
                                    {Array.from({ length: Math.min(count, 4) }, (_, n) => <i key={n} />)}
                                </span>
                            </button>
                        );
                    })}
                </div>
                <h3 className="screen-reader-text">{selectedLabel}</h3>
                {posts.length ? (
                    <ul className="wpsp-post-list">
                        {posts.map((post) => (
                            <li key={post.id}>
                                <div className="wpsp-post-list__time">{timeOf(post.date)}</div>
                                <div className="wpsp-post-list__main">
                                    {post.edit_url
                                        ? <a className="wpsp-post-list__title" href={post.edit_url}>{post.title}</a>
                                        : <span className="wpsp-post-list__title">{post.title}</span>}
                                    <div className="wpsp-post-list__meta">
                                        <span>{post.category || post.type_label}</span>
                                        {post.author && <span>{sprintf(__('by %s', 'wp-scheduled-posts'), post.author)}</span>}
                                        {post.share && <span className="wpsp-post-list__share"><Icon name="share" />{__('Shares on publish', 'wp-scheduled-posts')}</span>}
                                    </div>
                                </div>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <div className="wpsp-empty">
                        {__('Nothing scheduled this day.', 'wp-scheduled-posts')}{' '}
                        <button type="button" className="wpsp-link" onClick={() => onGo('layout_calendar')}>{__('Plan a post', 'wp-scheduled-posts')} →</button>
                    </div>
                )}
            </div>
            <div className="wpsp-card__foot">
                <span>
                    {data.kpi.drafts > 0
                        // translators: %d: number of drafts.
                        ? sprintf(_n('%d draft is waiting for a date', '%d drafts are waiting for a date', data.kpi.drafts, 'wp-scheduled-posts'), data.kpi.drafts)
                        : __('No drafts waiting for a date', 'wp-scheduled-posts')}
                </span>
                {data.kpi.drafts > 0 && (
                    <button type="button" className="wpsp-btn wpsp-btn--ghost wpsp-btn--sm" onClick={() => onGo('layout_calendar')}>
                        {__('Schedule drafts', 'wp-scheduled-posts')}
                    </button>
                )}
            </div>
        </div>
    );
};

/* ---------- Setup checklist ---------- */

const Setup = ({ data, onGo }: { data: Data; onGo: Props['onGo'] }) => {
    const steps = [
        { done: data.setup.post_types, title: __('Choose post types', 'wp-scheduled-posts'), text: __('Pick what SchedulePress manages', 'wp-scheduled-posts'), go: 'layout_general' },
        { done: data.setup.profile, title: __('Connect a social profile', 'wp-scheduled-posts'), text: __('Share posts when they go live', 'wp-scheduled-posts'), go: 'layout_social_profile' },
        { done: data.setup.scheduled, title: __('Schedule your first post', 'wp-scheduled-posts'), text: __('Drag a draft onto the calendar', 'wp-scheduled-posts'), go: 'layout_calendar' },
        { done: data.setup.email, title: __('Turn on email notifications', 'wp-scheduled-posts'), text: __('Tell editors when posts need review', 'wp-scheduled-posts'), go: 'layout_email_notify' },
    ];
    if (data.is_pro) {
        steps.push({ done: data.setup.license, title: __('Activate your Pro license', 'wp-scheduled-posts'), text: __('Get Pro updates and support', 'wp-scheduled-posts'), go: 'layout_license' });
    }
    const done = steps.filter((s) => s.done).length;
    if (done === steps.length) {
        return null;
    }
    return (
        <div className="wpsp-card wpsp-setup">
            <div className="wpsp-card__head">
                <div>
                    <h2>{__('Get set up', 'wp-scheduled-posts')}</h2>
                    <p>{
                        // translators: 1: steps done, 2: all steps.
                        sprintf(__('%1$d of %2$d done', 'wp-scheduled-posts'), done, steps.length)
                    }</p>
                </div>
            </div>
            <div className="wpsp-card__body">
                <div className="wpsp-progress" role="progressbar" aria-valuemin={0} aria-valuemax={steps.length} aria-valuenow={done} aria-label={__('Setup progress', 'wp-scheduled-posts')}>
                    <i style={{ width: `${(done / steps.length) * 100}%` }} />
                </div>
                <ul className="wpsp-checklist">
                    {steps.map((step) => (
                        <li key={step.title} className={classNames({ 'is-done': step.done })}>
                            <span className="wpsp-checklist__mark">{step.done && <Icon name="check" strokeWidth={3} />}</span>
                            <div>
                                <b>{step.title}</b>
                                <small>{step.done ? __('Done', 'wp-scheduled-posts') : step.text}</small>
                            </div>
                            {!step.done && (
                                <button type="button" className="wpsp-btn wpsp-btn--ghost wpsp-btn--sm" onClick={() => onGo(step.go)}>
                                    {__('Set up', 'wp-scheduled-posts')}
                                </button>
                            )}
                        </li>
                    ))}
                </ul>
            </div>
        </div>
    );
};

/* ---------- Published per day ---------- */

const PublishedChart = ({ series }: { series: Data['published_daily'] }) => {
    const [mode, setMode] = useState<'chart' | 'table'>('chart');
    const [hover, setHover] = useState<number | null>(null);
    const [width, setWidth] = useState(600);
    const boxRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const box = boxRef.current;
        if (!box) {
            return;
        }
        const measure = () => setWidth(Math.max(240, box.clientWidth));
        measure();
        // @ts-ignore ResizeObserver is in every browser WordPress supports.
        const observer = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(measure) : null;
        if (observer) {
            observer.observe(box);
        } else {
            window.addEventListener('resize', measure);
        }
        return () => (observer ? observer.disconnect() : window.removeEventListener('resize', measure));
    }, [mode]);

    const total = series.reduce((sum, d) => sum + d.count, 0);
    const peak = Math.max(...series.map((d) => d.count), 0);
    // A round top so the gridlines land on whole numbers.
    const step = Math.max(1, Math.ceil(peak / 4));
    const max = step * 4;
    const H = 190;
    const padL = 28;
    const padB = 22;
    const padT = 10;
    const slot = (width - padL) / Math.max(1, series.length);
    const barW = Math.max(6, Math.min(28, slot - 8));
    const y = (v: number) => padT + (H - padT - padB) * (1 - v / max);
    const dayLabel = (date: string, opts: Intl.DateTimeFormatOptions) => parseDay(date).toLocaleDateString(undefined, opts);

    return (
        <div className="wpsp-card wpsp-chart-card">
            <div className="wpsp-card__head">
                <div>
                    <h2>{__('Published', 'wp-scheduled-posts')}</h2>
                    <p>{
                        // translators: %d: posts published in the last 14 days.
                        sprintf(_n('%d post in the last 14 days', '%d posts in the last 14 days', total, 'wp-scheduled-posts'), total)
                    }</p>
                </div>
                <div className="wpsp-seg" role="group" aria-label={__('Show as', 'wp-scheduled-posts')}>
                    <button type="button" aria-pressed={mode === 'chart'} onClick={() => setMode('chart')}>{__('Chart', 'wp-scheduled-posts')}</button>
                    <button type="button" aria-pressed={mode === 'table'} onClick={() => setMode('table')}>{__('Table', 'wp-scheduled-posts')}</button>
                </div>
            </div>
            <div className="wpsp-card__body">
                {mode === 'chart' ? (
                    <div className="wpsp-chart" ref={boxRef} onMouseLeave={() => setHover(null)}>
                        <svg width={width} height={H} viewBox={`0 0 ${width} ${H}`} role="img" aria-label={__('Bar chart of posts published per day over the last 14 days', 'wp-scheduled-posts')}>
                            {[0, step, step * 2, step * 3, max].map((v) => (
                                <g key={v}>
                                    <line x1={padL} x2={width} y1={y(v)} y2={y(v)} className="wpsp-chart__grid" />
                                    <text x={padL - 8} y={y(v) + 4} textAnchor="end" className="wpsp-chart__axis">{v}</text>
                                </g>
                            ))}
                            {series.map((d, i) => {
                                const x = padL + i * slot + (slot - barW) / 2;
                                const top = y(d.count);
                                const r = Math.min(4, barW / 2, (y(0) - top) / 2);
                                const path = d.count > 0
                                    ? `M${x},${y(0)} V${top + r} Q${x},${top} ${x + r},${top} H${x + barW - r} Q${x + barW},${top} ${x + barW},${top + r} V${y(0)} Z`
                                    : '';
                                const showTick = series.length <= 8 || i % 2 === (series.length - 1) % 2 || width > 700;
                                return (
                                    <g key={d.date}>
                                        {path && <path d={path} className={classNames('wpsp-chart__bar', { 'is-hover': hover === i })} />}
                                        {showTick && <text x={x + barW / 2} y={H - 6} textAnchor="middle" className="wpsp-chart__axis">{parseDay(d.date).getDate()}</text>}
                                        <rect x={padL + i * slot} y={padT} width={slot} height={H - padT} fill="transparent" onMouseEnter={() => setHover(i)} />
                                    </g>
                                );
                            })}
                        </svg>
                        {hover !== null && series[hover] && (
                            <div className="wpsp-tooltip" style={{ left: padL + hover * slot + slot / 2, top: y(series[hover].count) }}>
                                {dayLabel(series[hover].date, { weekday: 'short', month: 'short', day: 'numeric' })}:{' '}
                                <b>{sprintf(_n('%d post', '%d posts', series[hover].count, 'wp-scheduled-posts'), series[hover].count)}</b>
                            </div>
                        )}
                        {total === 0 && <div className="wpsp-chart__empty">{__('Nothing published in the last 14 days.', 'wp-scheduled-posts')}</div>}
                    </div>
                ) : (
                    <table className="wpsp-data-table">
                        <thead><tr><th scope="col">{__('Day', 'wp-scheduled-posts')}</th><th scope="col">{__('Published', 'wp-scheduled-posts')}</th></tr></thead>
                        <tbody>
                            {series.map((d) => (
                                <tr key={d.date}><td>{dayLabel(d.date, { weekday: 'short', month: 'short', day: 'numeric' })}</td><td>{d.count}</td></tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </div>
        </div>
    );
};

/* ---------- Connected profiles ---------- */

const Profiles = ({ profiles, imagePath, onGo }: { profiles: Profile[]; imagePath: string; onGo: Props['onGo'] }) => {
    const connected = profiles.filter((p) => p.total > 0);
    const totalProfiles = connected.reduce((sum, p) => sum + p.total, 0);
    return (
        <div className="wpsp-card wpsp-profiles">
            <div className="wpsp-card__head">
                <div>
                    <h2>{__('Connected profiles', 'wp-scheduled-posts')}</h2>
                    <p>{connected.length
                        // translators: 1: number of profiles, 2: number of networks.
                        ? sprintf(__('%1$d on %2$d networks', 'wp-scheduled-posts'), totalProfiles, connected.length)
                        : __('No profiles connected yet', 'wp-scheduled-posts')}</p>
                </div>
                <button type="button" className="wpsp-link" onClick={() => onGo('layout_social_profile')}>{__('Manage', 'wp-scheduled-posts')} →</button>
            </div>
            <div className="wpsp-card__body">
                {connected.length ? (
                    <ul className="wpsp-accounts">
                        {connected.map((p) => (
                            <li key={p.network}>
                                <span className="wpsp-accounts__logo">
                                    <img src={`${imagePath}${NETWORK_ICON[p.network] || `${p.network}.svg`}`} alt="" onError={(e) => { (e.target as HTMLImageElement).style.visibility = 'hidden'; }} />
                                </span>
                                <div className="wpsp-accounts__name">
                                    <b>{p.label}</b>
                                    <small>{
                                        // translators: 1: profiles sharing, 2: profiles connected.
                                        sprintf(__('%1$d of %2$d sharing', 'wp-scheduled-posts'), p.active, p.total)
                                    }</small>
                                </div>
                                {p.enabled && p.active > 0
                                    ? <Status kind="ok" icon="check">{__('On', 'wp-scheduled-posts')}</Status>
                                    : <Status kind="warn" icon="alert">{__('Off', 'wp-scheduled-posts')}</Status>}
                            </li>
                        ))}
                    </ul>
                ) : (
                    <div className="wpsp-empty">
                        <p>{__('Connect Facebook, X, LinkedIn and more to share posts the moment they go live.', 'wp-scheduled-posts')}</p>
                        <button type="button" className="wpsp-btn wpsp-btn--primary wpsp-btn--sm" onClick={() => onGo('layout_social_profile')}>
                            {__('Connect a profile', 'wp-scheduled-posts')}
                        </button>
                    </div>
                )}
            </div>
        </div>
    );
};

/* ---------- Page ---------- */

const Skeleton = () => (
    <div className="wpsp-view wpsp-dashboard is-loading" aria-busy="true" aria-label={__('Loading the dashboard', 'wp-scheduled-posts')}>
        <div className="wpsp-skel wpsp-skel--title" />
        <div className="wpsp-kpis">{[0, 1, 2, 3].map((i) => <div key={i} className="wpsp-card wpsp-skel wpsp-skel--kpi" />)}</div>
        <div className="wpsp-dash-grid">
            <div className="wpsp-card wpsp-skel wpsp-skel--panel wpsp-span-8" />
            <div className="wpsp-card wpsp-skel wpsp-skel--panel wpsp-span-4" />
        </div>
    </div>
);

const Dashboard = ({ wpspObject, onGo }: Props) => {
    const [data, setData] = useState<Data | null>(null);
    const [error, setError] = useState<string | null>(null);
    const releases: Release[] = wpspObject?.changelog || [];
    const latest = releases[0];
    const imagePath = wpspObject?.image_path || '';

    const load = useCallback(() => {
        setError(null);
        apiFetch({ path: 'wp-scheduled-posts/v1/dashboard' })
            .then((res: any) => setData(res as Data))
            .catch((err: any) => setError(err?.message || __('The dashboard could not load.', 'wp-scheduled-posts')));
    }, []);
    useEffect(load, [load]);

    if (error) {
        return (
            <div className="wpsp-view">
                <div className="wpsp-card wpsp-error" role="alert">
                    <Icon name="alert" />
                    <div>
                        <h2>{__('The dashboard could not load', 'wp-scheduled-posts')}</h2>
                        <p>{error}</p>
                    </div>
                    <button type="button" className="wpsp-btn wpsp-btn--ghost" onClick={load}><Icon name="refresh" />{__('Try again', 'wp-scheduled-posts')}</button>
                </div>
            </div>
        );
    }
    if (!data) {
        return <Skeleton />;
    }

    const { kpi } = data;
    const weekCount = data.upcoming.length;
    const late = kpi.late_posts + kpi.late_shares;
    const summary = [
        // translators: %d: posts scheduled in the next 7 days.
        weekCount ? sprintf(_n('%d post goes out in the next 7 days.', '%d posts go out in the next 7 days.', weekCount, 'wp-scheduled-posts'), weekCount) : __('Nothing is scheduled for the next 7 days.', 'wp-scheduled-posts'),
        // translators: %d: posts or shares running late.
        late ? sprintf(_n('%d item is running late.', '%d items are running late.', late, 'wp-scheduled-posts'), late) : '',
    ].filter(Boolean).join(' ');

    return (
        <div className="wpsp-view wpsp-dashboard">
            <div className="wpsp-hello">
                <div>
                    <h2>{data.user ? `${greeting(data.now)}, ${data.user}` : greeting(data.now)}</h2>
                    <p>{summary}</p>
                </div>
                <div className="wpsp-actions">
                    <button type="button" className="wpsp-btn wpsp-btn--ghost" onClick={() => onGo('layout_calendar')}><Icon name="calendar" />{__('Open calendar', 'wp-scheduled-posts')}</button>
                    <a className="wpsp-btn wpsp-btn--primary" href={data.links.new_post}><Icon name="plus" />{__('Write a post', 'wp-scheduled-posts')}</a>
                </div>
            </div>

            {kpi.cron_disabled && (
                <div className="wpsp-notice wpsp-notice--warn" role="status">
                    <Icon name="alert" />
                    <span>{__('WP-Cron is turned off on this site (DISABLE_WP_CRON). Scheduled posts and shares only run if a server cron job calls wp-cron.php.', 'wp-scheduled-posts')}</span>
                </div>
            )}

            <div className="wpsp-kpis">
                <Kpi label={__('Scheduled', 'wp-scheduled-posts')} icon="clock" value={kpi.scheduled}>
                    {kpi.next
                        // translators: 1: date, 2: time of the next scheduled post.
                        ? sprintf(__('Next: %1$s, %2$s', 'wp-scheduled-posts'), parseDay(siteDay(kpi.next.date)).toLocaleDateString(undefined, { month: 'short', day: 'numeric' }), timeOf(kpi.next.date))
                        : __('Nothing queued', 'wp-scheduled-posts')}
                </Kpi>
                <Kpi label={__('Published · 30 days', 'wp-scheduled-posts')} icon="check" value={kpi.published_30d}>
                    {__('Across your post types', 'wp-scheduled-posts')}
                </Kpi>
                <Kpi label={__('Drafts', 'wp-scheduled-posts')} icon="file" value={kpi.drafts}>
                    <a className="wpsp-link" href={data.links.drafts}>{__('Review drafts', 'wp-scheduled-posts')}</a>
                </Kpi>
                <Kpi label={__('Running late', 'wp-scheduled-posts')} icon="alert" value={late}>
                    {late
                        // translators: 1: late posts, 2: late shares.
                        ? <Status kind="bad" icon="alert">{sprintf(__('%1$d posts · %2$d shares', 'wp-scheduled-posts'), kpi.late_posts, kpi.late_shares)}</Status>
                        : <Status kind="ok" icon="check">{__('All on time', 'wp-scheduled-posts')}</Status>}
                </Kpi>
            </div>

            <div className="wpsp-dash-grid">
                <div className="wpsp-span-8"><Upcoming data={data} onGo={onGo} /></div>
                <div className="wpsp-span-4 wpsp-stack">
                    <Setup data={data} onGo={onGo} />
                    <Profiles profiles={data.profiles} imagePath={imagePath} onGo={onGo} />
                </div>

                <div className="wpsp-span-8"><PublishedChart series={data.published_daily} /></div>
                <div className="wpsp-span-4">
                    {latest && (
                        <div className="wpsp-card wpsp-whatsnew-card">
                            <div className="wpsp-card__head">
                                <div>
                                    <h2>{sprintf(__("What's new in %s", 'wp-scheduled-posts'), latest.version)}</h2>
                                    {latest.date && <p>{sprintf(__('Released %s', 'wp-scheduled-posts'), formatReleaseDate(latest.date))}</p>}
                                </div>
                                <button type="button" className="wpsp-link" onClick={() => onGo('changelog')}>{__('Changelog', 'wp-scheduled-posts')} →</button>
                            </div>
                            <div className="wpsp-card__body">
                                <ReleaseItems items={latest.items.filter((item) => item.type !== 'other').slice(0, 4)} />
                            </div>
                        </div>
                    )}
                </div>

                {!data.is_pro && (
                    <div className="wpsp-span-12">
                        <div className="wpsp-card wpsp-promo wpsp-promo--wide">
                            <div className="wpsp-card__body">
                                <div>
                                    <h2>{__('Do more with SchedulePress Pro', 'wp-scheduled-posts')}</h2>
                                    <p>{__('Let SchedulePress pick the time slots, catch missed schedules and update published posts on a schedule.', 'wp-scheduled-posts')}</p>
                                </div>
                                <ul>
                                    <li><Icon name="check" strokeWidth={3} />{__('Auto & Manual Scheduler', 'wp-scheduled-posts')}</li>
                                    <li><Icon name="check" strokeWidth={3} />{__('Missed Schedule Handler', 'wp-scheduled-posts')}</li>
                                    <li><Icon name="check" strokeWidth={3} />{__('Advanced Schedule', 'wp-scheduled-posts')}</li>
                                    <li><Icon name="check" strokeWidth={3} />{__('Unlimited social profiles', 'wp-scheduled-posts')}</li>
                                </ul>
                                <div className="wpsp-actions">
                                    <a className="wpsp-btn wpsp-btn--light" href={PRICING_URL} target="_blank" rel="noopener noreferrer">{__('See Pro plans', 'wp-scheduled-posts')}</a>
                                    <button type="button" className="wpsp-link wpsp-link--light" onClick={() => onGo('license_free')}>{__('I have a license', 'wp-scheduled-posts')}</button>
                                </div>
                            </div>
                        </div>
                    </div>
                )}

                <div className="wpsp-span-12">
                    <div className="wpsp-card">
                        <div className="wpsp-card__head"><h2>{__('Help & resources', 'wp-scheduled-posts')}</h2></div>
                        <div className="wpsp-card__body wpsp-resources">
                            {[
                                ['book', __('Documentation', 'wp-scheduled-posts'), __('Guides for every feature', 'wp-scheduled-posts'), 'https://wpdeveloper.com/docs-category/wp-scheduled-posts/'],
                                ['chat', __('Get support', 'wp-scheduled-posts'), __('Talk to our team', 'wp-scheduled-posts'), 'https://wpdeveloper.com/support/'],
                                ['bug', __('Report a bug', 'wp-scheduled-posts'), __('Help us improve', 'wp-scheduled-posts'), 'https://wordpress.org/support/plugin/wp-scheduled-posts/'],
                                ['star', __('Rate us', 'wp-scheduled-posts'), __('Show your love', 'wp-scheduled-posts'), 'https://wordpress.org/support/plugin/wp-scheduled-posts/reviews/'],
                            ].map(([icon, title, text, href]) => (
                                <a key={href} className="wpsp-resource" href={href} target="_blank" rel="noopener noreferrer">
                                    <Icon name={icon} />
                                    <div><b>{title}</b><small>{text}</small></div>
                                </a>
                            ))}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
};

export default Dashboard;
