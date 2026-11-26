import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { EditIcon } from './icons';
import { relative, whenLabel, tile, initials } from './helpers';

const Row = ({ post, missed }) => (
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
        <td className="col-act">
            {post.edit_url && (
                <a className="wpsp-d-icon-btn" href={post.edit_url} aria-label={
                    /* translators: %s: post title */
                    sprintf(__('Edit “%s”', 'wp-scheduled-posts'), post.title)
                } title={__('Edit', 'wp-scheduled-posts')}><EditIcon /></a>
            )}
        </td>
    </tr>
);

const Empty = ({ missed, newPostUrl }) => (
    <div className="wpsp-d-empty">
        <p>{missed ? __('Nothing missed. Every scheduled post has gone out on time.', 'wp-scheduled-posts') : __('No upcoming scheduled posts.', 'wp-scheduled-posts')}</p>
        {!missed && <a className="wpsp-d-btn is-primary" href={newPostUrl}>{__('Schedule a post', 'wp-scheduled-posts')}</a>}
    </div>
);

const PostsPanel = ({ data, loading, calendarUrl, newPostUrl }) => {
    const [tab, setTab] = useState('upcoming');
    const missed = tab === 'missed';
    const rows = data ? (missed ? data.missed : data.upcoming) : [];
    const total = data ? (missed ? data.kpi.missed : data.kpi.scheduled) : 0;

    const tabs = [
        { id: 'upcoming', label: __('Upcoming Scheduled', 'wp-scheduled-posts'), count: data ? data.kpi.scheduled : '' },
        { id: 'missed', label: __('Missed Scheduled', 'wp-scheduled-posts'), count: data ? data.kpi.missed : '' },
    ];
    // Left/Right move between the two tabs, as WAI-ARIA tabs do.
    const onKey = (e) => {
        if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
            const next = tab === 'upcoming' ? 'missed' : 'upcoming';
            setTab(next);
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
                            onClick={() => setTab(t.id)}
                        >
                            {t.label}<span className="wpsp-d-tab-count">{t.count}</span>
                        </button>
                    ))}
                </div>
            </header>
            <div id="wpsp-d-tabpanel" role="tabpanel" aria-labelledby={'wpsp-d-tab-' + tab}>
                {loading ? (
                    <div className="wpsp-d-empty"><p>{__('Loading…', 'wp-scheduled-posts')}</p></div>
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
                                    <th className="col-act"><span className="screen-reader-text">{__('Action', 'wp-scheduled-posts')}</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((p) => <Row key={p.id} post={p} missed={missed} />)}
                            </tbody>
                        </table>
                    </div>
                )}
                {!loading && total > rows.length && (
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
        </section>
    );
};

export default PostsPanel;
