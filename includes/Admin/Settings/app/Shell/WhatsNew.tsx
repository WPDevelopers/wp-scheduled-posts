import { __, sprintf } from '@wordpress/i18n';
import classNames from 'classnames';
import React, { useEffect, useRef } from 'react';
import Icon from './Icon';
import { ChangeItem, formatReleaseDate, Release, TypeTag } from '../Views/Changelog';

const SEEN_KEY = 'wpsp_seen_release';

export const hasUnseenRelease = (releases?: Release[]) => {
    if (!releases || !releases.length) {
        return false;
    }
    try {
        return window.localStorage.getItem(SEEN_KEY) !== releases[0].version;
    } catch (e) {
        return false;
    }
};

const markSeen = (releases: Release[]) => {
    try {
        if (releases.length) {
            window.localStorage.setItem(SEEN_KEY, releases[0].version);
        }
    } catch (e) {
        // ignore
    }
};

export const ReleaseItems = ({ items }: { items: ChangeItem[] }) => (
    <ul className="wpsp-whatsnew__list">
        {items.map((item, i) => (
            <li key={i}>
                <TypeTag type={item.type} />
                <span>{item.text}</span>
            </li>
        ))}
    </ul>
);

type Props = { open: boolean; releases: Release[]; onClose: () => void; onViewAll: () => void };

const WhatsNew = ({ open, releases, onClose, onViewAll }: Props) => {
    const closeRef = useRef<HTMLButtonElement>(null);
    const latest = releases[0];
    const subtitle = !latest ? '' : latest.date
        // translators: 1: version number, 2: release date.
        ? sprintf(__('Version %1$s · %2$s', 'wp-scheduled-posts'), latest.version, formatReleaseDate(latest.date))
        // translators: %s: version number.
        : sprintf(__('Version %s', 'wp-scheduled-posts'), latest.version);

    useEffect(() => {
        if (open) {
            markSeen(releases);
            closeRef.current?.focus();
        }
    }, [open, releases]);

    return (
        <aside
            className={classNames('wpsp-drawer', { 'is-open': open })}
            aria-label={__("What's new", 'wp-scheduled-posts')}
            aria-hidden={!open}
            role="dialog"
            aria-modal={open}
        >
            <div className="wpsp-drawer__head">
                <div>
                    <h2>{__("What's new", 'wp-scheduled-posts')}</h2>
                    {latest && <p>{subtitle}</p>}
                </div>
                <button ref={closeRef} type="button" className="wpsp-icon-btn" aria-label={__('Close', 'wp-scheduled-posts')} onClick={onClose} tabIndex={open ? 0 : -1}>
                    <Icon name="close" />
                </button>
            </div>
            <div className="wpsp-drawer__body">
                {latest ? <ReleaseItems items={latest.items} /> : <p className="wpsp-muted">{__('No release notes found.', 'wp-scheduled-posts')}</p>}
            </div>
            <div className="wpsp-drawer__foot">
                <button type="button" className="wpsp-btn wpsp-btn--ghost wpsp-btn--block" onClick={onViewAll} tabIndex={open ? 0 : -1}>
                    {__('View full changelog', 'wp-scheduled-posts')}
                </button>
            </div>
        </aside>
    );
};

export default WhatsNew;
