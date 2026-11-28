import { __ } from '@wordpress/i18n';
import { allowsMultipleProfiles } from '../../helper/helper';

// One line under each network's name on its card; a network added by an extension shows none.
export const summary = (platform) =>
    ({
        facebook: __('Pages and groups', 'wp-scheduled-posts'),
        twitter: __('Posts with link cards', 'wp-scheduled-posts'),
        linkedin: __('Your profile or company page', 'wp-scheduled-posts'),
        pinterest: __('Pins featured images to boards', 'wp-scheduled-posts'),
        instagram: __('Feed posts with captions', 'wp-scheduled-posts'),
        medium: __('Stories on your Medium profile', 'wp-scheduled-posts'),
        threads: __('Posts to your Threads profile', 'wp-scheduled-posts'),
        google_business: __('Updates on your Business Profile', 'wp-scheduled-posts'),
        bluesky: __('Posts to your Bluesky account', 'wp-scheduled-posts'),
        mastodon: __('Posts to your Mastodon instance', 'wp-scheduled-posts'),
    }[platform] || '');

// Networks that ask which kind of account to connect first (the old card had a select next to Add New).
export const accountTypes = (platform) => {
    if (platform === 'facebook') {
        return [
            { value: 'page', label: __('Page', 'wp-scheduled-posts') },
            { value: 'group', label: __('Group', 'wp-scheduled-posts') },
        ];
    }
    if (platform === 'linkedin') {
        const types = [{ value: 'profile', label: __('Profile', 'wp-scheduled-posts') }];
        // LinkedIn Pages come with multiple profiles.
        if (allowsMultipleProfiles()) {
            types.push({ value: 'page', label: __('Page', 'wp-scheduled-posts') });
        }
        return types;
    }
    return null;
};
