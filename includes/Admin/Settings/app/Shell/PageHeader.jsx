import { __ } from '@wordpress/i18n';

// Crumbs, title and one line under it; buttons on the right. Same on every SchedulePress page.
const PageHeader = ({ title, sub, docs, dashboardUrl, actions }) => (
    <header className="wpsp-d-topbar">
        <div>
            <div className="wpsp-d-crumbs">
                {dashboardUrl ? <a href={dashboardUrl}>{__('Dashboard', 'wp-scheduled-posts')}</a> : 'SchedulePress'}
                {' · '}
                <b>{title}</b>
            </div>
            <h1 className="wpsp-d-title">{title}</h1>
            {sub && (
                <p className="wpsp-d-sub">
                    {sub}
                    {docs && (
                        <>
                            {' '}
                            <a href={docs} target="_blank" rel="noopener noreferrer">
                                {__('Read the docs', 'wp-scheduled-posts')} ↗
                                <span className="screen-reader-text">{__('(opens in a new tab)', 'wp-scheduled-posts')}</span>
                            </a>
                        </>
                    )}
                </p>
            )}
        </div>
        {actions && <div className="wpsp-d-actions">{actions}</div>}
    </header>
);

export default PageHeader;
