import { useState, useEffect, useRef } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, _n, sprintf } from '@wordpress/i18n';
import { EditIcon, CrownIcon, SettingsIcon, PlayIcon, UndoIcon, CalendarIcon, EyeIcon } from '../Shell/icons';
import RowAction from './RowAction';
import { relative, whenLabel, tile, initials } from './helpers';

// "Scheduled type": the queue, plus what else happens to the post.
const TypeBadges = ({ post, missed }) => {
    const s = post.schedule || {};
    return (
        <div className="wpsp-d-badges">
            {missed ? <span className="wpsp-d-badge is-missed">{__('Missed', 'wp-scheduled-posts')}</span> : <span className="wpsp-d-badge is-sched">{__('Scheduled', 'wp-scheduled-posts')}</span>}
            {s.unpublish && <span className="wpsp-d-badge is-extra">{__('Unpublish', 'wp-scheduled-posts')}</span>}
            {s.republish && <span className="wpsp-d-badge is-extra">{__('Republish', 'wp-scheduled-posts')}</span>}
            {s.share && <span className="wpsp-d-badge is-share">{__('Auto-share', 'wp-scheduled-posts')}</span>}
        </div>
    );
};

const ActBtn = ({ label, title, onClick, href, children }) => (href
    ? <a className="wpsp-d-icon-btn" href={href} aria-label={label} title={title}>{children}</a>
    : <button type="button" className="wpsp-d-icon-btn" aria-label={label} title={title} onClick={onClick}>{children}</button>);

const Row = ({ post, missed, onAction }) => (
    <tr>
        <td>
            <div className="wpsp-d-post">
                <span className="wpsp-d-tile" aria-hidden="true">{tile(post.title)}</span>
                {post.edit_url ? <a href={post.edit_url}>{post.title}</a> : <span>{post.title}</span>}
            </div>
        </td>
        <td className="col-type"><span className="wpsp-d-badge">{post.type_label}</span></td>
        <td className="col-author">
            <div className="wpsp-d-author"><span className="wpsp-d-avatar" aria-hidden="true">{initials(post.author)}</span>{post.author}</div>
        </td>
        <td>
            <div className="wpsp-d-time">
                <span className="t1">{whenLabel(post.date_gmt)}</span>
                <span className={'t2' + (missed ? ' is-late' : '')}>{relative(post.date_gmt)}</span>
            </div>
        </td>
        <td className="col-stype"><TypeBadges post={post} missed={missed} /></td>
        <td className="col-act">
            <div className="wpsp-d-row-actions">
                {missed && post.view_url && (
                    /* translators: %s: post title */
                    <ActBtn href={post.view_url} label={sprintf(__('View “%s”', 'wp-scheduled-posts'), post.title)} title={__('View', 'wp-scheduled-posts')}><EyeIcon /></ActBtn>
                )}
                {!missed && post.edit_url && (
                    /* translators: %s: post title */
                    <ActBtn href={post.edit_url} label={sprintf(__('Edit “%s”', 'wp-scheduled-posts'), post.title)} title={__('Edit', 'wp-scheduled-posts')}><EditIcon /></ActBtn>
                )}
                {post.can_publish && (
                    /* translators: %s: post title */
                    <ActBtn onClick={() => onAction('publish', post)} label={sprintf(__('Publish “%s” now', 'wp-scheduled-posts'), post.title)} title={__('Publish now', 'wp-scheduled-posts')}><PlayIcon /></ActBtn>
                )}
                {missed && post.can_publish && (
                    /* translators: %s: post title */
                    <ActBtn onClick={() => onAction('reschedule', post)} label={sprintf(__('Reschedule “%s”', 'wp-scheduled-posts'), post.title)} title={__('Reschedule', 'wp-scheduled-posts')}><CalendarIcon /></ActBtn>
                )}
                {!missed && post.edit_url && (
                    /* translators: %s: post title */
                    <ActBtn onClick={() => onAction('unschedule', post)} label={sprintf(__('Move “%s” back to draft', 'wp-scheduled-posts'), post.title)} title={__('Move to draft', 'wp-scheduled-posts')}><UndoIcon /></ActBtn>
                )}
            </div>
        </td>
    </tr>
);

const Empty = ({ missed, newPostUrl }) => (
    <div className="wpsp-d-empty">
        <p>{missed ? __('Nothing missed. Every scheduled post has gone out on time.', 'wp-scheduled-posts') : __('No upcoming scheduled posts.', 'wp-scheduled-posts')}</p>
        {!missed && <a className="wpsp-d-btn is-primary" href={newPostUrl}>{__('Schedule a post', 'wp-scheduled-posts')}</a>}
    </div>
);

const PostsPanel = ({ data, loading, calendarUrl, newPostUrl, restPath, isPro, hubUrl, onChanged }) => {
    const [tab, setTab] = useState('upcoming');
    const [type, setType] = useState('');
    const [filtered, setFiltered] = useState(null);
    const [busy, setBusy] = useState(false);
    const [failed, setFailed] = useState('');
    const request = useRef(0);
    const missed = tab === 'missed';
    const [pending, setPending] = useState(null); // { action, post } while the confirm window is open
    const [notice, setNotice] = useState('');
    const [reloadKey, setReloadKey] = useState(0);
    const actionDone = (message) => {
        setPending(null);
        setNotice(message);
        setReloadKey((k) => k + 1);
        onChanged && onChanged();
    };

    // "All" uses the lists that came with the page; a post-type pill asks the server for that type only.
    useEffect(() => {
        setFiltered(null);
        setFailed('');
        if (!type) {
            return;
        }
        const id = ++request.current;
        setBusy(true);
        apiFetch({ path: restPath + '/posts?list=' + tab + '&type=' + encodeURIComponent(type) })
            .then((res) => id === request.current && setFiltered(res))
            .catch((e) => id === request.current && setFailed(e && e.message ? e.message : __('The list could not be loaded.', 'wp-scheduled-posts')))
            .then(() => id === request.current && setBusy(false));
    }, [tab, type, restPath, reloadKey]);

    const all = data ? { rows: missed ? data.missed : data.upcoming, total: missed ? data.kpi.missed : data.kpi.scheduled } : { rows: [], total: 0 };
    const { rows, total } = type && filtered ? filtered : all;
    const types = data && data.types ? data.types.filter((t) => t[tab] > 0) : [];
    const showPills = types.length > 1; // one type: nothing to filter

    const tabs = [
        { id: 'upcoming', label: __('Upcoming Scheduled', 'wp-scheduled-posts'), count: data ? data.kpi.scheduled : '' },
        { id: 'missed', label: __('Missed Scheduled', 'wp-scheduled-posts'), count: data ? data.kpi.missed : '' },
    ];
    const choose = (id) => {
        setTab(id);
        setType('');
    };
    // Left/Right move between the two tabs, as WAI-ARIA tabs do.
    const onKey = (e) => {
        if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
            const next = tab === 'upcoming' ? 'missed' : 'upcoming';
            choose(next);
            const el = document.getElementById('wpsp-d-tab-' + next);
            if (el) {
                el.focus();
            }
        }
    };

    return (
        <section className="wpsp-d-panel">
            <header className="wpsp-d-panel-head">
                <div className="wpsp-d-tabs" role="tablist" aria-label={__('Posts', 'wp-scheduled-posts')} onKeyDown={onKey}>
                    {tabs.map((t) => (
                        <button
                            key={t.id}
                            id={'wpsp-d-tab-' + t.id}
                            type="button"
                            role="tab"
                            aria-selected={tab === t.id}
                            aria-controls="wpsp-d-tabpanel"
                            tabIndex={tab === t.id ? 0 : -1}
                            className={'wpsp-d-tab' + (tab === t.id ? ' is-active' : '') + (t.id === 'missed' ? ' is-miss' : '')}
                            onClick={() => choose(t.id)}
                        >
                            {t.label}
                            {t.id === 'missed' && !isPro && (
                                <span className="wpsp-d-protag" title={__('Missed Schedule Handler is a Pro feature', 'wp-scheduled-posts')}><CrownIcon />{__('Pro', 'wp-scheduled-posts')}</span>
                            )}
                            <span className="wpsp-d-tab-count">{t.count}</span>
                        </button>
                    ))}
                </div>
                <div className="wpsp-d-panel-tools">
                    {showPills ? (
                        <div className="wpsp-d-pills" role="group" aria-label={__('Post type', 'wp-scheduled-posts')}>
                            {[{ type: '', label: __('All', 'wp-scheduled-posts') }, ...types].map((t) => (
                                <button key={t.type || 'all'} type="button" className={'wpsp-d-pill' + (type === t.type ? ' is-active' : '')} aria-pressed={type === t.type} onClick={() => setType(t.type)}>
                                    {t.label}
                                </button>
                            ))}
                        </div>
                    ) : null}
                    {missed && hubUrl && (
                        <a className="wpsp-d-btn is-small" href={hubUrl}><SettingsIcon /> {__('Recovery settings', 'wp-scheduled-posts')}</a>
                    )}
                </div>
            </header>
            <div id="wpsp-d-tabpanel" role="tabpanel" aria-labelledby={'wpsp-d-tab-' + tab}>
                <div className="wpsp-d-notice" role="status">{notice}</div>
                {loading || busy ? (
                    <div className="wpsp-d-empty"><p>{__('Loading…', 'wp-scheduled-posts')}</p></div>
                ) : failed ? (
                    <div className="wpsp-d-empty" role="alert"><p>{failed}</p></div>
                ) : !rows.length ? (
                    <Empty missed={missed} newPostUrl={newPostUrl} />
                ) : (
                    <div className="wpsp-d-table-wrap">
                        <table className="wpsp-d-table">
                            <thead>
                                <tr>
                                    <th>{__('Post title', 'wp-scheduled-posts')}</th>
                                    <th className="col-type">{__('Post type', 'wp-scheduled-posts')}</th>
                                    <th className="col-author">{__('Author', 'wp-scheduled-posts')}</th>
                                    <th>{missed ? __('Was scheduled for', 'wp-scheduled-posts') : __('Scheduled time', 'wp-scheduled-posts')}</th>
                                    <th className="col-stype">{__('Scheduled type', 'wp-scheduled-posts')}</th>
                                    <th className="col-act">{__('Action', 'wp-scheduled-posts')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((p) => <Row key={p.id} post={p} missed={missed} onAction={(action, post) => { setNotice(''); setPending({ action, post }); }} />)}
                            </tbody>
                        </table>
                    </div>
                )}
                {!loading && !busy && !failed && total > rows.length && (
                    <footer className="wpsp-d-panel-foot">
                        <span>
                            {
                                /* translators: 1: posts shown in the table, 2: all posts in this tab */
                                sprintf(_n('Showing %1$d of %2$d post.', 'Showing %1$d of %2$d posts.', total, 'wp-scheduled-posts'), rows.length, total)
                            }
                        </span>
                        <a href={calendarUrl}>{__('Open Calendar', 'wp-scheduled-posts')}</a>
                    </footer>
                )}
            </div>
            {pending && (
                <RowAction
                    action={pending.action}
                    post={pending.post}
                    restPath={restPath}
                    timezone={data ? data.timezone : ''}
                    onClose={() => setPending(null)}
                    onDone={actionDone}
                />
            )}
        </section>
    );
};

export default PostsPanel;
