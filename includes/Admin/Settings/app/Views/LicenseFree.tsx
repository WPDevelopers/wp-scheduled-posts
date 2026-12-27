import { __ } from '@wordpress/i18n';
import React from 'react';
import Icon from '../Shell/Icon';

// The License page when Pro is not installed. Activation itself lives in Pro (it adds the
// License tab), so this page explains how to get there instead of offering a key field
// that could not work.

const PRICING_URL = 'https://schedulepress.com/#pricing';
const STORE_URL = 'https://store.wpdeveloper.com/';
const COMPARE_URL = 'https://schedulepress.com/free-vs-pro';
const DOCS_URL = 'https://wpdeveloper.com/docs/wp-scheduled-posts/';

const FEATURES: [string, boolean | string, boolean | string][] = [
    [__('Schedule Calendar & Dashboard widget', 'wp-scheduled-posts'), true, true],
    [__('Auto-share to social networks', 'wp-scheduled-posts'), true, true],
    [__('Social profiles per network', 'wp-scheduled-posts'), __('1', 'wp-scheduled-posts'), __('Unlimited', 'wp-scheduled-posts')],
    [__('Auto & Manual Scheduler', 'wp-scheduled-posts'), false, true],
    [__('Missed Schedule Handler', 'wp-scheduled-posts'), false, true],
    [__('Advanced Schedule for published posts', 'wp-scheduled-posts'), false, true],
    [__('Google Business Profile', 'wp-scheduled-posts'), false, true],
    [__('Republish & unpublish', 'wp-scheduled-posts'), false, true],
    [__('Premium support', 'wp-scheduled-posts'), false, true],
];

const Cell = ({ value }: { value: boolean | string }) => {
    if (value === true) {
        return <span className="wpsp-yes"><Icon name="check" strokeWidth={3} /><span className="screen-reader-text">{__('Included', 'wp-scheduled-posts')}</span></span>;
    }
    if (value === false) {
        return <span className="wpsp-no" aria-label={__('Not included', 'wp-scheduled-posts')}>—</span>;
    }
    return <b>{value}</b>;
};

const LicenseFree = () => (
    <div className="wpsp-view wpsp-license">
        <div className="wpsp-license__hero">
            <div className="wpsp-card wpsp-promo">
                <div className="wpsp-card__body">
                    <span className="wpsp-promo__eyebrow">{__('SchedulePress Pro', 'wp-scheduled-posts')}</span>
                    <h2>{__('Put your content calendar on autopilot', 'wp-scheduled-posts')}</h2>
                    <p>{__('Auto Scheduler, Missed Schedule Handler, Advanced Schedule, Google Business Profile and unlimited social profiles.', 'wp-scheduled-posts')}</p>
                    <a className="wpsp-btn wpsp-btn--light" href={PRICING_URL} target="_blank" rel="noopener noreferrer">
                        {__('See plans & pricing', 'wp-scheduled-posts')}
                    </a>
                </div>
            </div>
            <div className="wpsp-card">
                <div className="wpsp-card__body">
                    <div className="wpsp-license__status">
                        <span className="wpsp-license__badge is-warn"><Icon name="key" /></span>
                        <div>
                            <h2>{__('Already bought Pro?', 'wp-scheduled-posts')}</h2>
                            <p className="wpsp-muted">{__('Install the SchedulePress Pro plugin. This page then shows the field for your license key.', 'wp-scheduled-posts')}</p>
                        </div>
                    </div>
                    <ol className="wpsp-steps">
                        <li>
                            <span>
                                {__('Download SchedulePress Pro from your account at', 'wp-scheduled-posts')}{' '}
                                <a className="wpsp-link" href={STORE_URL} target="_blank" rel="noopener noreferrer">store.wpdeveloper.com</a>
                            </span>
                        </li>
                        <li><span>{__('Go to Plugins › Add New › Upload Plugin, then install and activate it.', 'wp-scheduled-posts')}</span></li>
                        <li><span>{__('Come back to SchedulePress › License, paste your key and press Activate.', 'wp-scheduled-posts')}</span></li>
                    </ol>
                    <div className="wpsp-actions">
                        <a className="wpsp-btn wpsp-btn--primary" href="plugin-install.php?tab=upload">{__('Upload Pro plugin', 'wp-scheduled-posts')}</a>
                        <a className="wpsp-btn wpsp-btn--ghost" href={DOCS_URL} target="_blank" rel="noopener noreferrer">{__('Read the guide', 'wp-scheduled-posts')}</a>
                    </div>
                </div>
            </div>
        </div>

        <div className="wpsp-card">
            <div className="wpsp-card__head">
                <div>
                    <h2>{__('Free vs Pro', 'wp-scheduled-posts')}</h2>
                    <p>{__('Everything in Free, plus automation', 'wp-scheduled-posts')}</p>
                </div>
                <a className="wpsp-link" href={COMPARE_URL} target="_blank" rel="noopener noreferrer">{__('Full comparison', 'wp-scheduled-posts')} →</a>
            </div>
            <div className="wpsp-table-scroll">
                <table className="wpsp-compare">
                    <thead>
                        <tr>
                            <th scope="col">{__('Feature', 'wp-scheduled-posts')}</th>
                            <th scope="col">{__('Free', 'wp-scheduled-posts')}</th>
                            <th scope="col">{__('Pro', 'wp-scheduled-posts')}</th>
                        </tr>
                    </thead>
                    <tbody>
                        {FEATURES.map(([label, free, pro]) => (
                            <tr key={label}>
                                <th scope="row">{label}</th>
                                <td><Cell value={free} /></td>
                                <td><Cell value={pro} /></td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    </div>
);

export default LicenseFree;
