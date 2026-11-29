import { useState, useEffect, useCallback } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import Shell from '../Shell/Shell';
import PageHeader from '../Shell/PageHeader';
import { SettingsIcon } from '../Shell/icons';
import ProPromo from './ProPromo';
import Kpi from './Kpi';
import PostsPanel from './PostsPanel';

const DashboardApp = ({ rest_path, is_pro, settings_url, calendar_url, new_post_url, upgrade_url, nav, logo, free_version, pro_version }) => {
    const [data, setData] = useState(null);
    const [error, setError] = useState('');
    const [loading, setLoading] = useState(true);

    const load = useCallback(() => {
        setLoading(true);
        setError('');
        apiFetch({ path: rest_path })
            .then(setData)
            .catch((e) => setError(e && e.message ? e.message : __('The Dashboard could not be loaded.', 'wp-scheduled-posts')))
            .then(() => setLoading(false));
    }, [rest_path]);

    useEffect(load, [load]);

    const hub = nav ? nav.find((item) => item.key === 'layout_scheduling_hub') : null;
    const hubUrl = hub ? hub.url : '';

    return (
        <Shell nav={nav} current="dashboard" logo={logo} freeVersion={free_version} proVersion={pro_version} isPro={is_pro} upgradeUrl={upgrade_url} proCard={false}>
            <PageHeader
                title={__('Dashboard', 'wp-scheduled-posts')}
                sub={__('A snapshot of your scheduled content and account status.', 'wp-scheduled-posts')}
                actions={<a className="wpsp-d-btn" href={settings_url}><SettingsIcon /> {__('Open Settings', 'wp-scheduled-posts')}</a>}
            />
            {error && (
                <div className="wpsp-d-error" role="alert">
                    <span>{error}</span>
                    <button type="button" className="wpsp-d-btn" onClick={load}>{__('Try again', 'wp-scheduled-posts')}</button>
                </div>
            )}
            {!is_pro && <ProPromo upgradeUrl={upgrade_url} />}
            <Kpi data={data} loading={loading && !data} isPro={is_pro} />
            <PostsPanel data={data} loading={loading && !data} calendarUrl={calendar_url} newPostUrl={new_post_url} restPath={rest_path} isPro={is_pro} hubUrl={hubUrl} onChanged={load} />
        </Shell>
    );
};

export default DashboardApp;
