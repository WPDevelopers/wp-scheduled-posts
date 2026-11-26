import { render, createRoot } from '@wordpress/element';
import DashboardApp from './Dashboard/DashboardApp';
import './Dashboard/dashboard.css';

document.addEventListener('DOMContentLoaded', function () {
    const root = document.getElementById('wpsp-dashboard-page');
    if (!root) {
        return;
    }
    const app = <DashboardApp {...window.wpspDashboardGlobal} />;
    // createRoot needs WordPress 6.2+; older sites fall back to render.
    if (createRoot) {
        createRoot(root).render(app);
    } else {
        render(app, root);
    }
});
