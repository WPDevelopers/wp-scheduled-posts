import { useLayoutEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useBuilderContext } from 'quickbuilder';
import './hub.css';

/**
 * Auto / Manual switch at the top of Manage Schedule. It only picks which scheduler's settings show
 * (the card's `data-mode`); each scheduler keeps its own on/off switch and saved value.
 */
const HubModes = () => {
    const ref = useRef(null);
    const schedule = useBuilderContext().values?.manage_schedule || {};
    const active = schedule.manual_schedule?.is_active_status ? 'manual' : schedule.auto_schedule?.is_active_status ? 'auto' : '';
    const [mode, setMode] = useState(active || 'auto');

    // Re-applied on every render: quickbuilder may re-render the section.
    useLayoutEffect(() => {
        ref.current?.closest('.wpsp-hub-manage')?.setAttribute('data-mode', mode);
    });

    const modes = [
        { key: 'auto', label: __('Auto Scheduler', 'wp-scheduled-posts') },
        { key: 'manual', label: __('Manual Scheduler', 'wp-scheduled-posts') },
    ];

    return (
        <div className="wpsp-hub-modes" ref={ref}>
            <div className="wpsp-hub-seg" role="group" aria-label={__('Scheduler to set up', 'wp-scheduled-posts')}>
                {modes.map((m) => (
                    <button key={m.key} type="button" data-mode={m.key} className={mode === m.key ? 'is-active' : ''} aria-pressed={mode === m.key} onClick={() => setMode(m.key)}>
                        {m.label}
                        {active === m.key && <span className="wpsp-hub-on">{__('On', 'wp-scheduled-posts')}</span>}
                    </button>
                ))}
            </div>
            <span className="wpsp-hub-modes-note">
                {active
                    ? __('Only one scheduler can be on at a time.', 'wp-scheduled-posts')
                    : __('Both schedulers are off. Turn one on to let SchedulePress pick the time.', 'wp-scheduled-posts')}
            </span>
        </div>
    );
};

export default HubModes;
