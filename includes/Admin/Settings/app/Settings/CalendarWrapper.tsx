import 'quickbuilder/dist/index.css';
import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import '../assets/sass/index.scss';
// @ts-ignore: plain JSX module
import Shell from '../Shell/Shell';
// @ts-ignore: plain JSX module
import PageHeader from '../Shell/PageHeader';
// @ts-ignore: plain JSX module
import { ArrowLeftIcon } from '../Shell/icons';
import Calendar from './fields/Calendar';

/**
 * A post type's own calendar (Posts → Calendar, Pages → Calendar, …): the Settings calendar for one post type,
 * in the same frame as the Dashboard and Settings.
 */
const CalendarWrapper = (props) => {
    const urlParams = new URLSearchParams(window.location.search);
    const postType = (urlParams.get('page') || '').replace('schedulepress-', '');
    const post_types = props.post_types.filter((post_type) => post_type.value === postType);
    const label = post_types[0]?.label || postType;
    const shell = props.shell || {};

    return (
        <Shell nav={props.nav || []} current="layout_calendar" onNavigate={undefined} logo={shell.logo} freeVersion={props.free_version} proVersion={props.pro_version} isPro={shell.is_pro} upgradeUrl={shell.upgrade_url}>
            <PageHeader
                /* translators: %s: post type name such as Posts */
                title={sprintf(__('%s Calendar', 'wp-scheduled-posts'), label)}
                /* translators: %s: post type name such as posts */
                sub={sprintf(__('Plan, drag-schedule and publish your %s.', 'wp-scheduled-posts'), label.toLowerCase())}
                docs={undefined}
                dashboardUrl={shell.dashboard_url}
                actions={shell.dashboard_url ? <a className="wpsp-d-btn" href={shell.dashboard_url}><ArrowLeftIcon /> {__('Back to Dashboard', 'wp-scheduled-posts')}</a> : null}
            />
            <Calendar {...props} _post_types={props.post_types} post_types={post_types} disablePostType={true} postType={postType} />
        </Shell>
    );
};

export default CalendarWrapper;
