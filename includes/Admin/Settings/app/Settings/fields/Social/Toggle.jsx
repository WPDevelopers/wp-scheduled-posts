import React from 'react';

/** The small on/off switch used on the Social Profile cards and in its modals. */
const Toggle = ({ id = undefined, checked, onChange, label }) => (
    <span className="wpsp-sp-toggle">
        <input id={id} type="checkbox" checked={!!checked} onChange={onChange} aria-label={label} />
        <span className="wpsp-sp-toggle-slider" aria-hidden="true" />
    </span>
);

export default Toggle;
