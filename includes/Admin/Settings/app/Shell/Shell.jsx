import Sidebar from './Sidebar';
import Footer from './Footer';
import ProCard from './ProCard';
import { useEffect } from '@wordpress/element';
import { getTheme, applyTheme } from './theme';
import './shell.css';

/**
 * The frame of every SchedulePress page: sidebar, main column, footer bar.
 * `current` is the nav key of this page; `onNavigate(item, event)` may handle a click in place (Settings tabs).
 */
const Shell = ({ nav, current, onNavigate, logo, freeVersion, proVersion, isPro, upgradeUrl, proCard = true, children }) => {
    useEffect(() => applyTheme(getTheme()), []);
    return (
    <div className="wpsp-dash" data-theme={getTheme()}>
        <div className="wpsp-d-shell">
            <Sidebar nav={nav} current={current} onNavigate={onNavigate} logo={logo} freeVersion={freeVersion} proVersion={proVersion}>
                {!isPro && proCard && upgradeUrl ? <ProCard upgradeUrl={upgradeUrl} /> : null}
            </Sidebar>
            <div className="wpsp-d-main">{children}</div>
            <Footer />
        </div>
    </div>
    );
};

export default Shell;
