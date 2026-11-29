import { useContext, useState } from 'react';
import { AppContext } from '../../context/AppContext';
import templateSaver from '../../helper/templateSaver';
const { __ } = wp.i18n;

const showCustomToast = (type, message) => {
    if (typeof document === 'undefined') return;
    let container = document.getElementById('wpsp-custom-toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'wpsp-custom-toast-container';
        document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.className = `wpsp-custom-toast ${type}`;
    toast.textContent = message;
    container.appendChild(toast);
    requestAnimationFrame(() => toast.classList.add('show'));

    setTimeout(() => {
        toast.classList.remove('show');
        setTimeout(() => {
            if (toast.parentNode) toast.parentNode.removeChild(toast);
        }, 220);
    }, 2600);
};

const Footer = () => {
    const { state } = useContext(AppContext);
    const { socialShareSettings } = state;
    const { unpublishOn, republishOn, advancedSchedule, advancedScheduleDate, isScheduled, scheduleDate, scheduleDateLocked } = state;
    const [isSaving, setIsSaving] = useState(false);
    // A post that is already scheduled keeps its date unless Publish On was changed (85063).
    const shouldSchedulePost = !!isScheduled && !!scheduleDate && !scheduleDateLocked;

    const getCurrentPostId = () => {
        // Gutenberg
        if (wp?.data?.select && wp.data.select('core/editor')) {
            const id = wp.data.select('core/editor').getCurrentPostId();
            if (id) return id;
        }

        // Localized globals (Classic / Elementor / builders)
        if (window.WPSchedulePostsFree?.current_post_id) {
            return window.WPSchedulePostsFree.current_post_id;
        }
        if (window.WPSchedulePosts?.current_post_id) {
            return window.WPSchedulePosts.current_post_id;
        }

        // Classic editor fallback
        const inputPostId = document.getElementById('post_ID')?.value;
        if (inputPostId) return parseInt(inputPostId, 10);

        // URL fallback
        const queryPostId = new URLSearchParams(window.location.search).get('post');
        if (queryPostId) return parseInt(queryPostId, 10);

        return null;
    };

    const handleSaveSettings = () => {
        if (typeof wp === 'undefined' || !wp.apiFetch) return;

        const postId = getCurrentPostId();

        if (!postId) return;

        setIsSaving(true);

        const data = {
            disable_social_share: socialShareSettings.isSocialShareDisabled,
            social_banner_id: socialShareSettings.socialBannerId
        };

        // The per-network share settings first (only when changed): if they fail (e.g. a caption over a network's
        // limit), the window stays open with the reason and nothing else is saved.
        const templatesSaved = templateSaver.save && templateSaver.isDirty() ? templateSaver.save() : Promise.resolve();

        templatesSaved.then(() => Promise.all([
            // Social settings (free plugin)
            wp.apiFetch({
                path: `/wp-scheduled-posts/v1/social-settings/${postId}`,
                method: 'POST',
                data: data
            }),
            // Post-panel settings: free plugin endpoint handles schedule_date,
            // then fires `schedulepress_after_free_settings_save` so the Pro
            // plugin picks up unpublish_on, republish_on, etc. via its hook.
            wp.apiFetch({
                path: `/wp-scheduled-posts/v1/post-panel/${postId}`,
                method: 'POST',
                data: {
                    is_scheduled: shouldSchedulePost,
                    schedule_date: shouldSchedulePost ? scheduleDate : '',
                    // Pro fields – forwarded to Pro via hook
                    unpublish_on: unpublishOn,
                    republish_on: republishOn,
                    advanced_schedule: advancedSchedule,
                    advanced_schedule_on: advancedScheduleDate,
                }
            })
        ])).then(() => {
            showCustomToast('success', 'Settings saved successfully.');

            // Sync Gutenberg editor so the Publish button, Status and Publish
            // fields reflect the scheduled date without requiring a reload.
            try {
                const editor = wp?.data?.select?.('core/editor');
                const dispatchEditor = wp?.data?.dispatch?.('core/editor');
                if (editor?.getCurrentPostType?.() && dispatchEditor?.editPost) {
                    if (shouldSchedulePost && scheduleDate) {
                        // Only update the displayed date so Gutenberg's primary
                        // action relabels to "Schedule". Do NOT mutate status —
                        // the user explicitly wants saving settings to leave the
                        // post status untouched (no flip to `future`).
                        const normalized = scheduleDate.includes('T')
                            ? scheduleDate
                            : scheduleDate.replace(' ', 'T');
                        dispatchEditor.editPost({ date: normalized });
                    }
                }
            } catch (e) {}

            const modal = document.getElementById('wpsp-post-panel-modal');
            if (modal) {
                modal.classList.remove('wpsp-post-panel-active');
                document.body.style.overflow = '';
            }
        }).catch((error) => {
            // Show the server's reason (e.g. a private post cannot be scheduled).
            showCustomToast('error', error?.message || 'Failed to save settings.');
            console.error(error);
        }).finally(() => {
            setIsSaving(false);
        });


    };
    // Cancel: the same as the window's X (nothing is saved).
    const handleCancel = () => {
        const modal = document.getElementById('wpsp-post-panel-modal');
        if (modal) {
            modal.classList.remove('wpsp-post-panel-active');
            document.body.style.overflow = '';
        }
    };

    return (
        <div className="wpsp-modal--footer">
            {/* Share Now (SocialShare renders it here through a portal) */}
            <div className="wpsp-modal--footer-share" id="wpsp-panel-share-slot" />
            <button type="button" className="btn secondary-btn" onClick={handleCancel} disabled={isSaving}>
                {__('Cancel', 'wp-scheduled-posts')}
            </button>
            <button 
                className="btn primary-btn" 
                id="wpsp-save-settings" 
                onClick={handleSaveSettings}
                disabled={isSaving}
            >
                {isSaving ? __('Saving…', 'wp-scheduled-posts') : __('Save Changes', 'wp-scheduled-posts')}
            </button>
        </div>
    );
};

export default Footer;
