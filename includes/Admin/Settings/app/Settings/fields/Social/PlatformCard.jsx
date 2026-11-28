import { __, _n, sprintf } from '@wordpress/i18n';
import React, { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { allowsMultipleProfiles, handleImageError } from '../../helper/helper';
import SelectedProfile from '../utils/SelectedProfile';
import { ArrowRightIcon, CheckIcon, CloseIcon, CrownIcon, PlusIcon, SearchIcon, TemplateIcon } from '../../../Shell/icons';
import { accountTypes, summary } from './meta';
import { dropCard, matchesFilter, reportCard, useSocialStore } from './store';
import './social.css';

const profileName = (platform, item) => (platform === 'pinterest' ? item?.default_board_name?.label : item?.name) || '';
const profileKey = (item, i) => item?.id || item?.default_board_name?.value || i;

// "Template" opens the Social Templates tab in place (SettingsShell listens to popstate).
const openTemplates = (platform) => {
    const url = new URL(window.location.href);
    url.searchParams.set('tab', 'layout_social_template');
    url.searchParams.set('network', platform);
    window.history.pushState({ wpspTab: 'layout_social_template' }, '', url.toString());
    window.dispatchEvent(new PopStateEvent('popstate'));
    window.scrollTo(0, 0);
};

const Toggle = ({ id, checked, onChange, label }) => (
    <span className="wpsp-sp-toggle">
        <input id={id} type="checkbox" checked={!!checked} onChange={onChange} aria-label={label} />
        <span className="wpsp-sp-toggle-slider" aria-hidden="true" />
    </span>
);

/**
 * One network on the Social Profile page: a compact card (on/off, how many profiles, Template / Manage)
 * and a side drawer with its profiles. The network's own component keeps all the logic (status
 * caching, the one-profile rule, connect modals) and passes its handlers in.
 */
const PlatformCard = ({ field, platform, enabled = false, onToggle = null, profiles = [], onConnect = null, profileHandlers = /** @type {any} */ ({}), locked = false, onUpgrade = null, lockedLabel = '' }) => {
    const list = profiles || [];
    const label = field?.label || platform;
    const types = locked ? null : accountTypes(platform);
    const [open, setOpen] = useState(false);
    const [accountType, setAccountType] = useState(types ? types[0].value : undefined);
    const [search, setSearch] = useState('');
    const [show, setShow] = useState('all');
    const opener = useRef(null);
    const closeBtn = useRef(null);

    const isOn = (item) => !!(enabled && item?.status);
    const active = list.filter(isOn).length;
    const state = locked ? 'locked' : !enabled ? 'disabled' : list.length ? 'connected' : 'empty';

    const { filter } = useSocialStore();
    useEffect(() => {
        reportCard(platform, { platform, label, state, profiles: list.length });
    }, [platform, label, state, list.length]);
    useEffect(() => () => dropCard(platform), [platform]);
    const hidden = !matchesFilter({ platform, label, state }, filter);

    // Free connects one profile per network (Helper::social_profile_limit()); the count shows it.
    // @ts-ignore
    const limit = Number(wpspSettingsGlobal?.social_profile_limit) || 1;
    const count = !allowsMultipleProfiles() && list.length <= limit ? `${list.length}/${limit}` : `${list.length}`;

    const openDrawer = (e) => {
        opener.current = e?.currentTarget || null;
        setSearch('');
        setShow('all');
        setOpen(true);
    };
    const closeDrawer = () => {
        setOpen(false);
        opener.current?.focus?.();
    };

    useEffect(() => {
        if (!open) {
            return undefined;
        }
        closeBtn.current?.focus();
        const root = document.documentElement;
        const before = root.style.overflow;
        root.style.overflow = 'hidden';
        const onKey = (e) => {
            // a connect modal or a confirm box on top handles its own Escape
            if (e.key === 'Escape' && !document.querySelector('.ReactModal__Overlay, .swal2-container')) {
                closeDrawer();
            }
        };
        document.addEventListener('keydown', onKey);
        return () => {
            root.style.overflow = before;
            document.removeEventListener('keydown', onKey);
        };
    }, [open]);

    const connect = (e) => {
        // networks with an account type pick it in the drawer first
        if (types && !open) {
            openDrawer(e);
            return;
        }
        onConnect && onConnect(accountType);
    };

    const enable = () => onToggle && onToggle({ target: { checked: true } });

    // ---- card ----
    const stateBox = {
        connected: (
            <>
                <div className="wpsp-sp-state-h">
                    <span className="wpsp-sp-dot" aria-hidden="true" />
                    {sprintf(
                        /* translators: 1: active profiles, 2: paused profiles */
                        __('%1$d active · %2$d paused', 'wp-scheduled-posts'),
                        active,
                        list.length - active
                    )}
                    <span className="wpsp-sp-count">{count}</span>
                </div>
                <div className="wpsp-sp-stack">
                    {list.slice(0, 4).map((item, i) => (
                        <img key={profileKey(item, i)} className="wpsp-sp-av" src={item?.thumbnail_url} alt="" title={profileName(platform, item)} onError={handleImageError} />
                    ))}
                    {list.length > 4 && <span className="wpsp-sp-av is-more">+{list.length - 4}</span>}
                    <span className="wpsp-sp-stack-lbl">
                        {sprintf(
                            /* translators: %d: number of connected profiles */
                            _n('%d connected profile', '%d connected profiles', list.length, 'wp-scheduled-posts'),
                            list.length
                        )}
                    </span>
                </div>
            </>
        ),
        empty: (
            <>
                <div className="wpsp-sp-state-h">
                    <span className="wpsp-sp-dot" aria-hidden="true" />
                    {__('No profiles yet', 'wp-scheduled-posts')}
                    <span className="wpsp-sp-count">{count}</span>
                </div>
                <p className="wpsp-sp-state-msg">
                    {/* translators: %s: network name */}
                    {sprintf(__('Connect a %s profile to start sharing.', 'wp-scheduled-posts'), label)}
                </p>
            </>
        ),
        disabled: (
            <>
                <div className="wpsp-sp-state-h">
                    <span className="wpsp-sp-dot" aria-hidden="true" />
                    {__('Off', 'wp-scheduled-posts')}
                    {list.length > 0 && <span className="wpsp-sp-count">{count}</span>}
                </div>
                <p className="wpsp-sp-state-msg">
                    {list.length > 0
                        ? /* translators: %s: network name */ sprintf(__('Turn it on to share to your %s profiles again.', 'wp-scheduled-posts'), label)
                        : /* translators: %s: network name */ sprintf(__('Turn it on to connect %s profiles.', 'wp-scheduled-posts'), label)}
                </p>
            </>
        ),
        locked: (
            <>
                <div className="wpsp-sp-state-h">
                    <span className="wpsp-sp-dot" aria-hidden="true" />
                    {__('Available in Pro', 'wp-scheduled-posts')}
                </div>
                <p className="wpsp-sp-state-msg">
                    {/* translators: %s: network name */}
                    {sprintf(__('Share your posts to %s with SchedulePress Pro.', 'wp-scheduled-posts'), label)}
                </p>
            </>
        ),
    }[state];

    const templateBtn = (
        <button type="button" className="wpsp-sp-btn" onClick={() => openTemplates(platform)} disabled={state === 'disabled'}>
            <TemplateIcon />
            {__('Template', 'wp-scheduled-posts')}
        </button>
    );

    const actions = {
        connected: (
            <>
                {templateBtn}
                <button type="button" className="wpsp-sp-btn is-primary" onClick={openDrawer} aria-haspopup="dialog">
                    {__('Manage', 'wp-scheduled-posts')}
                    <ArrowRightIcon />
                </button>
            </>
        ),
        empty: (
            <>
                {templateBtn}
                <button type="button" className="wpsp-sp-btn is-primary" onClick={connect}>
                    <PlusIcon />
                    {__('Connect', 'wp-scheduled-posts')}
                </button>
            </>
        ),
        disabled: (
            <>
                {templateBtn}
                <button type="button" className="wpsp-sp-btn is-primary" onClick={enable}>
                    <CheckIcon />
                    {__('Enable', 'wp-scheduled-posts')}
                </button>
            </>
        ),
        locked: (
            <button type="button" className="wpsp-sp-btn is-primary is-wide" onClick={onUpgrade}>
                <CrownIcon />
                {lockedLabel || __('Upgrade to Pro', 'wp-scheduled-posts')}
            </button>
        ),
    }[state];

    // ---- drawer ----
    const q = search.trim().toLowerCase();
    const shown = list.filter((item) => {
        if (show === 'active' && !isOn(item)) return false;
        if (show === 'paused' && isOn(item)) return false;
        return !q || profileName(platform, item).toLowerCase().includes(q);
    });
    const typeLabel = types ? (types.find((t) => t.value === accountType) || types[0]).label : '';
    const headId = `wpsp-sp-drawer-${platform}`;
    const host = typeof document !== 'undefined' ? document.querySelector('.wpsp-dash') || document.body : null;

    const drawer = open && host
        ? createPortal(
              <>
                  <div className="wpsp-sp-backdrop" onClick={closeDrawer} aria-hidden="true" />
                  <aside className="wpsp-sp-drawer" role="dialog" aria-modal="true" aria-labelledby={headId}>
                      <header className="wpsp-sp-drawer-head">
                          <span className="wpsp-sp-logo">
                              <img src={field?.logo} alt="" />
                          </span>
                          <div className="wpsp-sp-drawer-title">
                              <h2 id={headId}>{label}</h2>
                              <p>
                                  {sprintf(
                                      /* translators: 1: number of profiles, 2: number of active profiles */
                                      _n('%1$d profile · %2$d active', '%1$d profiles · %2$d active', list.length, 'wp-scheduled-posts'),
                                      list.length,
                                      active
                                  )}
                              </p>
                          </div>
                          <button type="button" ref={closeBtn} className="wpsp-sp-close" onClick={closeDrawer} aria-label={__('Close', 'wp-scheduled-posts')}>
                              <CloseIcon />
                          </button>
                      </header>
                      <div className="wpsp-sp-drawer-tools">
                          {types && types.length > 1 && (
                              <div className="wpsp-sp-seg" role="radiogroup" aria-label={__('Account type', 'wp-scheduled-posts')}>
                                  {types.map((t) => (
                                      <button key={t.value} type="button" role="radio" aria-checked={accountType === t.value} className={accountType === t.value ? 'is-active' : ''} onClick={() => setAccountType(t.value)}>
                                          {t.label}
                                      </button>
                                  ))}
                              </div>
                          )}
                          <button type="button" className="wpsp-sp-btn is-primary is-wide" onClick={connect}>
                              <PlusIcon />
                              {types
                                  ? /* translators: 1: network name, 2: account type (Page, Group, Profile) */ sprintf(__('Connect a %1$s %2$s', 'wp-scheduled-posts'), label, typeLabel.toLowerCase())
                                  : /* translators: %s: network name */ sprintf(__('Connect a %s profile', 'wp-scheduled-posts'), label)}
                          </button>
                          {list.length > 3 && (
                              <div className="wpsp-sp-row">
                                  <label className="wpsp-sp-search is-small">
                                      <SearchIcon />
                                      <input type="search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder={__('Search profiles…', 'wp-scheduled-posts')} aria-label={__('Search profiles', 'wp-scheduled-posts')} />
                                  </label>
                                  <div className="wpsp-sp-seg is-small">
                                      {[
                                          ['all', __('All', 'wp-scheduled-posts')],
                                          ['active', __('Active', 'wp-scheduled-posts')],
                                          ['paused', __('Paused', 'wp-scheduled-posts')],
                                      ].map(([key, text]) => (
                                          <button key={key} type="button" aria-pressed={show === key} className={show === key ? 'is-active' : ''} onClick={() => setShow(key)}>
                                              {text}
                                          </button>
                                      ))}
                                  </div>
                              </div>
                          )}
                      </div>
                      <div className="wpsp-sp-drawer-body">
                          {list.length === 0 && (
                              <div className="wpsp-sp-empty">
                                  <h3>{__('Connect your first profile', 'wp-scheduled-posts')}</h3>
                                  <p>{__('You will be asked to sign in and allow SchedulePress to post for you.', 'wp-scheduled-posts')}</p>
                              </div>
                          )}
                          {list.length > 0 && shown.length === 0 && (
                              <div className="wpsp-sp-empty">
                                  <h3>{__('No profiles match', 'wp-scheduled-posts')}</h3>
                                  <p>{__('Try a different search or filter.', 'wp-scheduled-posts')}</p>
                              </div>
                          )}
                          {shown.map((item, i) => (
                              <div key={profileKey(item, i)} className={`wpsp-sp-profile ${isOn(item) ? 'is-active' : 'is-paused'}`}>
                                  <SelectedProfile
                                      allProfiles={list}
                                      platform={platform}
                                      item={item}
                                      profileStatus={enabled}
                                      handleSelectedProfileStatusChange={profileHandlers.handleSelectedProfileStatusChange}
                                      handleDeleteSelectedProfile={profileHandlers.handleDeleteSelectedProfile}
                                      handleEditSelectedProfile={profileHandlers.handleEditSelectedProfile || ''}
                                  />
                              </div>
                          ))}
                      </div>
                      {field?.desc && <footer className="wpsp-sp-drawer-foot" dangerouslySetInnerHTML={{ __html: field.desc }} />}
                  </aside>
              </>,
              host
          )
        : null;

    return (
        <article className={`wpsp-sp-card is-${state}`} data-platform={platform} hidden={hidden}>
            {!locked && (
                <label className="wpsp-sp-master">
                    {/* translators: %s: network name */}
                    <Toggle id={field?.id} checked={enabled} onChange={onToggle} label={sprintf(__('Share to %s', 'wp-scheduled-posts'), label)} />
                </label>
            )}
            <header className="wpsp-sp-head">
                <span className="wpsp-sp-logo">
                    <img src={field?.logo} alt="" />
                </span>
                <div className="wpsp-sp-info">
                    <div className="wpsp-sp-name">
                        {label}
                        {locked && <span className="wpsp-sp-pro">{__('Pro', 'wp-scheduled-posts')}</span>}
                    </div>
                    <div className="wpsp-sp-desc">{summary(platform)}</div>
                </div>
            </header>
            <div className="wpsp-sp-state">{stateBox}</div>
            <div className="wpsp-sp-actions">{actions}</div>
            {drawer}
        </article>
    );
};

export default PlatformCard;
