// Light, dark or follow the OS, for the SchedulePress screens. Kept in this browser.
export type ThemePref = 'light' | 'dark' | 'system';
export type Theme = 'light' | 'dark';

const KEY = 'wpsp_theme';
const media = typeof window !== 'undefined' && window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

export const getThemePref = (): ThemePref => {
    try {
        const saved = window.localStorage.getItem(KEY);
        return saved === 'dark' || saved === 'system' ? saved : 'light';
    } catch (e) {
        return 'light';
    }
};

export const resolveTheme = (pref: ThemePref): Theme => {
    if (pref === 'system') {
        return media && media.matches ? 'dark' : 'light';
    }
    return pref;
};

export const saveThemePref = (pref: ThemePref) => {
    try {
        window.localStorage.setItem(KEY, pref);
    } catch (e) {
        // Private mode: the choice lasts for this page view.
    }
};

// Windows opened outside the app root (SweetAlert, react-modal, WP media) read the body class.
export const applyBodyTheme = (theme: Theme) => {
    document.body.classList.toggle('wpsp-dark', theme === 'dark');
};

export const onSystemThemeChange = (callback: () => void) => {
    if (!media) {
        return () => {};
    }
    const listener = () => callback();
    if (media.addEventListener) {
        media.addEventListener('change', listener);
        return () => media.removeEventListener('change', listener);
    }
    // Safari < 14
    media.addListener(listener);
    return () => media.removeListener(listener);
};
