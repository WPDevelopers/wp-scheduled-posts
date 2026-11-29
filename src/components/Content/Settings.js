import React, { useContext } from 'react';
import { applyFilters } from '@wordpress/hooks'
import SchedulingOptions from '../Settings/SchedulingOptions';
import { AppContext } from '../../context/AppContext';
import ManageSchedule from '../Settings/ManageSchedule';
import ScheduleOn from '../Settings/ScheduleOn';

const Settings = () => {
    const { state, dispatch } = useContext(AppContext);
    return (
        <div className="wpsp-post-panel-modal-settings">
            <div className="wpsp-panel-section-head">
                <span className="wpsp-panel-section-icon" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" /><line x1="16" y1="2" x2="16" y2="6" /><line x1="8" y1="2" x2="8" y2="6" /><line x1="3" y1="10" x2="21" y2="10" /></svg>
                </span>
                <div>
                    <h2>{ wp.i18n.__('Schedule', 'wp-scheduled-posts') }</h2>
                    <p>{ wp.i18n.__('Set publish, unpublish and republish dates.', 'wp-scheduled-posts') }</p>
                </div>
            </div>
            {wp.hooks.applyFilters( 'wpsp_schedule_on', <ScheduleOn />, { state, dispatch }) }
            {wp.hooks.applyFilters( 'wpsp_manage_schedule', <ManageSchedule />, { state, dispatch }) }
            {wp.hooks.applyFilters( 'wpsp_schedule_options', <SchedulingOptions />, { state, dispatch }) }
        </div>
    );
};

export default Settings;
