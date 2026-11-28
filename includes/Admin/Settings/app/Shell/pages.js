import { __ } from '@wordpress/i18n';

/** Title, one-line description and (some) docs link of each Settings tab, from the new design. Unknown tabs use their own label. */
export const pageInfo = (id, label) => {
    const pages = {
        layout_general: [__('General Settings', 'wp-scheduled-posts'), __('Configure the core behavior of SchedulePress across your site.', 'wp-scheduled-posts')],
        layout_calendar: [__('Editorial Calendar', 'wp-scheduled-posts'), __('Plan, drag-schedule, and publish across the entire month.', 'wp-scheduled-posts')],
        layout_email_notify: [__('Email Notifications', 'wp-scheduled-posts'), __('Decide who hears about each editorial event.', 'wp-scheduled-posts'), 'https://wpdeveloper.com/docs/email-notification-wordpress'],
        layout_mcp: [__('AI (MCP)', 'wp-scheduled-posts'), __('Let AI assistants schedule and manage your posts through this site’s MCP connection.', 'wp-scheduled-posts')],
        layout_social_profile: [__('Social Profile', 'wp-scheduled-posts'), __('Turn on the networks your posts are shared to and connect their profiles.', 'wp-scheduled-posts')],
        layout_social_template: [__('Social Templates', 'wp-scheduled-posts'), __('Set how the shared text looks on each network.', 'wp-scheduled-posts')],
        layout_ai: [__('Write With AI', 'wp-scheduled-posts'), __('Generate social media captions from your editor with your OpenAI account.', 'wp-scheduled-posts')],
        layout_scheduling_hub: [__('Scheduling Hub', 'wp-scheduled-posts'), __('Quick-toggle features on the top, then choose how new posts get scheduled below.', 'wp-scheduled-posts')],
        layout_license: [__('License', 'wp-scheduled-posts'), __('Activate your key to unlock SchedulePress Pro features and automatic updates.', 'wp-scheduled-posts')],
    };
    const [title, sub, docs] = pages[id] || [label || '', ''];
    return { title, sub, docs };
};
