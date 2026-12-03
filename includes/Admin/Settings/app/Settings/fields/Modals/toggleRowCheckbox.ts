/**
 * Tick a picker row's checkbox when the author clicks anywhere on the row.
 *
 * The box is small and sits at the far edge, so a click on the name or the
 * picture used to do nothing. Clicking the row now clicks the box, which runs
 * its own onChange exactly as a direct click would.
 *
 * Clicks that land on a control are left alone: the box handles its own, and a
 * Pinterest row also holds the board's section dropdown.
 */
export const toggleRowCheckbox = (event: { target: EventTarget | null; currentTarget: EventTarget | null }) => {
    const target = event.target as HTMLElement | null;
    if (target?.closest?.('input, button, a, select, textarea, label, .pinterest-select')) {
        return;
    }
    const row = event.currentTarget as HTMLElement | null;
    row?.querySelector<HTMLInputElement>('input[type="checkbox"]')?.click();
};
