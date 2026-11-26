import { __ } from '@wordpress/i18n';
import { SettingsIcon } from './icons';

const Header = ({ settingsUrl }) => (
    <header className="wpsp-d-topbar">
        <div>
            <div className="wpsp-d-crumbs">SchedulePress · <b>{__('Dashboard', 'wp-scheduled-posts')}</b></div>
            <h1 className="wpsp-d-title">{__('Dashboard', 'wp-scheduled-posts')}</h1>
            <p className="wpsp-d-sub">{__('A snapshot of your scheduled content and account status.', 'wp-scheduled-posts')}</p>
        </div>
        <div className="wpsp-d-actions">
            <a className="wpsp-d-btn" href={settingsUrl}><SettingsIcon /> {__('Open Settings', 'wp-scheduled-posts')}</a>
        </div>
    </header>
);

export default Header;
