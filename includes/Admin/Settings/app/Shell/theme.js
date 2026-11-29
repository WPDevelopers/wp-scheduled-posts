// Light or dark for the SchedulePress pages, chosen with the header button and remembered in this browser.
const KEY = 'wpsp-theme';

export const getTheme = () => {
    try {
        return window.localStorage.getItem(KEY) === 'dark' ? 'dark' : 'light';
    } catch (e) {
        return 'light';
    }
};

export const applyTheme = (theme) => {
    document.querySelectorAll('.wpsp-dash').forEach((el) => el.setAttribute('data-theme', theme));
    // Windows outside the page frame (SweetAlert, WP media) read this.
    document.body.classList.toggle('wpsp-dark', theme === 'dark');
};

export const setTheme = (theme) => {
    try {
        window.localStorage.setItem(KEY, theme);
    } catch (e) {
        // private mode: the choice lasts for this page only
    }
    applyTheme(theme);
};
