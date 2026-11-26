import { createRoot } from '@wordpress/element';
import DashboardApp from './Dashboard/DashboardApp';
import './Dashboard/dashboard.css';

document.addEventListener('DOMContentLoaded', function () {
    const root = document.getElementById('wpsp-dashboard-page');
    if (!root) {
        return;
    }
    createRoot(root).render(<DashboardApp {...window.wpspDashboardGlobal} />);
});
