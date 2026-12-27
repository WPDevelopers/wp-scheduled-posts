import { __ } from '@wordpress/i18n';
import React, { useMemo, useState } from 'react';

export type ChangeType = 'added' | 'improved' | 'fixed' | 'other';
export type ChangeItem = { type: ChangeType; text: string };
export type Release = { version: string; date: string; items: ChangeItem[] };

const TYPE_LABELS: Record<ChangeType, string> = {
    added: __('Added', 'wp-scheduled-posts'),
    improved: __('Improved', 'wp-scheduled-posts'),
    fixed: __('Fixed', 'wp-scheduled-posts'),
    other: __('Other', 'wp-scheduled-posts'),
};

export const TypeTag = ({ type }: { type: ChangeType }) => (
    <span className={`wpsp-tag wpsp-tag--${type}`}>{TYPE_LABELS[type] || TYPE_LABELS.other}</span>
);

export const formatReleaseDate = (date: string) => {
    const parsed = new Date(`${date}T00:00:00`);
    if (isNaN(parsed.getTime())) {
        return date;
    }
    return parsed.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
};

// Wrap matches in <mark> without building HTML strings.
const highlight = (text: string, query: string) => {
    if (!query) {
        return text;
    }
    const lower = text.toLowerCase();
    const out: React.ReactNode[] = [];
    let from = 0;
    let at = lower.indexOf(query);
    while (at !== -1) {
        out.push(text.slice(from, at), <mark key={at}>{text.slice(at, at + query.length)}</mark>);
        from = at + query.length;
        at = lower.indexOf(query, from);
    }
    out.push(text.slice(from));
    return out;
};

const FILTERS: (ChangeType | 'all')[] = ['all', 'added', 'improved', 'fixed'];

type Props = { releases: Release[]; installed?: string };

const Changelog = ({ releases, installed }: Props) => {
    const [filter, setFilter] = useState<ChangeType | 'all'>('all');
    const [query, setQuery] = useState('');
    const q = query.trim().toLowerCase();

    const shown = useMemo(() => releases
        .map((release) => ({
            ...release,
            items: release.items.filter((item) => (filter === 'all' || item.type === filter) && (!q || item.text.toLowerCase().includes(q))),
        }))
        .filter((release) => release.items.length), [releases, filter, q]);

    return (
        <div className="wpsp-view wpsp-changelog">
            <div className="wpsp-toolbar">
                <div className="wpsp-seg" role="group" aria-label={__('Filter by type of change', 'wp-scheduled-posts')}>
                    {FILTERS.map((f) => (
                        <button key={f} type="button" aria-pressed={filter === f} onClick={() => setFilter(f)}>
                            {f === 'all' ? __('All', 'wp-scheduled-posts') : TYPE_LABELS[f]}
                        </button>
                    ))}
                </div>
                <input
                    className="wpsp-input wpsp-changelog__search"
                    type="search"
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    placeholder={__('Search changes…', 'wp-scheduled-posts')}
                    aria-label={__('Search the changelog', 'wp-scheduled-posts')}
                />
            </div>

            <div className="wpsp-card">
                <div className="wpsp-card__body">
                    {!releases.length && <p className="wpsp-empty">{__('No release notes found.', 'wp-scheduled-posts')}</p>}
                    {releases.length > 0 && !shown.length && <p className="wpsp-empty">{__('No changes match your filter.', 'wp-scheduled-posts')}</p>}
                    {shown.map((release) => (
                        <section className="wpsp-release" key={release.version} aria-labelledby={`wpsp-release-${release.version}`}>
                            <div className="wpsp-release__meta">
                                <h2 id={`wpsp-release-${release.version}`}>
                                    {release.version}
                                    {release.version === installed && <span className="wpsp-status wpsp-status--ok">{__('Installed', 'wp-scheduled-posts')}</span>}
                                </h2>
                                {release.date && <time dateTime={release.date}>{formatReleaseDate(release.date)}</time>}
                            </div>
                            <ul>
                                {release.items.map((item, i) => (
                                    <li key={i}>
                                        <TypeTag type={item.type} />
                                        <span>{highlight(item.text, q)}</span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ))}
                </div>
            </div>
            <p className="wpsp-muted wpsp-changelog__more">
                <a className="wpsp-link" href="https://wordpress.org/plugins/wp-scheduled-posts/#developers" target="_blank" rel="noopener noreferrer">
                    {__('Older releases on WordPress.org', 'wp-scheduled-posts')}
                </a>
            </p>
        </div>
    );
};

export default Changelog;
