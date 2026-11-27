import { useState, useEffect, useCallback } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import Sidebar from './Sidebar';
import Header from './Header';
import ProPromo from './ProPromo';
import Kpi from './Kpi';
import PostsPanel from './PostsPanel';
import Footer from './Footer';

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

    const hub = nav ? nav.find((item) => item.key === 'scheduling-hub') : null;
    const hubUrl = hub ? hub.url : '';

    return (
        <div className="wpsp-d-shell">
            <Sidebar nav={nav} logo={logo} freeVersion={free_version} proVersion={pro_version} />
            <div className="wpsp-d-main">
                <Header settingsUrl={settings_url} />
                {error && (
                    <div className="wpsp-d-error" role="alert">
                        <span>{error}</span>
                        <button type="button" className="wpsp-d-btn" onClick={load}>{__('Try again', 'wp-scheduled-posts')}</button>
                    </div>
                )}
                {!is_pro && <ProPromo upgradeUrl={upgrade_url} />}
                <Kpi data={data} loading={loading && !data} isPro={is_pro} />
                <PostsPanel data={data} loading={loading && !data} calendarUrl={calendar_url} newPostUrl={new_post_url} restPath={rest_path} isPro={is_pro} hubUrl={hubUrl} />
            </div>
            <Footer />
        </div>
    );
};

export default DashboardApp;
