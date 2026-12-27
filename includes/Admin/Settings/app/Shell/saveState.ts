// Settings save as they change (SettingsInner). These events let the top bar say so.
export type SaveState = 'idle' | 'saving' | 'saved' | 'error';

const EVENT = 'wpsp:save-state';

export const emitSaveState = (state: SaveState) => {
    window.dispatchEvent(new CustomEvent(EVENT, { detail: state }));
};

export const onSaveState = (callback: (state: SaveState) => void) => {
    const listener = (event: Event) => callback((event as CustomEvent).detail);
    window.addEventListener(EVENT, listener);
    return () => window.removeEventListener(EVENT, listener);
};
