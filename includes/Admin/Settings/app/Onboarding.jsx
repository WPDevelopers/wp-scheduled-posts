import { createRoot } from '@wordpress/element';
import OnboardingApp from './Onboarding/OnboardingApp';
import './Shell/shell.css';
import './Onboarding/onboarding.css';

document.addEventListener('DOMContentLoaded', function () {
    const root = document.getElementById('wpsp-onboarding-page');
    if (!root) {
        return;
    }
    createRoot(root).render(<OnboardingApp {...window.wpspOnboardingGlobal} />);
});
