import React, { useContext, useState, useEffect, useMemo } from 'react';
import { createPortal } from 'react-dom';
import { AppContext } from '../../context/AppContext';
import {
    facebook,
    twitter_x,
    linkedin,
    pinterest,
    instagram,
    medium,
    threads,
    authorIcon,
    facebookWithBG,
    twitterWithBG,
    linkedinWithBG,
    pinterestWithBG,
    instagramWithBG,
    mediumWithBG,
    threadsWithBG,
    bluesky,
    blueskyWithBG,
    mastodon,
    mastodonWithBG,
} from '../../icons/icons';
import ShareNowButton from './ShareNowButton';
import WPSPCustomTemplateModal from '../modals/socialTemplates/CustomTemplateModal';
import templateSaver from '../../helper/templateSaver';
import { registeredPlatforms, registeredSlugs, platformIconImg, platformListKey, withExtensionSlugs } from '../../helper/platforms';
const { __ } = wp.i18n;

const BUILTIN_PLATFORM_CONFIG = {
    facebook: { label: 'Facebook', icon: facebook, iconWithBG: facebookWithBG },
    twitter: { label: 'Twitter', icon: twitter_x, iconWithBG: twitterWithBG },
    linkedin: { label: 'LinkedIn', icon: linkedin, iconWithBG: linkedinWithBG },
    pinterest: { label: 'Pinterest', icon: pinterest, iconWithBG: pinterestWithBG },
    instagram: { label: 'Instagram', icon: instagram, iconWithBG: instagramWithBG },
    medium: { label: 'Medium', icon: medium, iconWithBG: mediumWithBG },
    threads: { label: 'Threads', icon: threads, iconWithBG: threadsWithBG },
    bluesky: { label: 'Bluesky', icon: bluesky, iconWithBG: blueskyWithBG },
    mastodon: { label: 'Mastodon', icon: mastodon, iconWithBG: mastodonWithBG },
};

const BUILTIN_PLATFORM_ORDER = [
    'facebook',
    'twitter',
    'linkedin',
    'pinterest',
    'instagram',
    'medium',
    'threads',
    'bluesky',
    'mastodon',
];

/**
 * A network registered by an extension supplies an icon URL instead of the
 * inline SVGs the built-in networks carry, so wrap it in an <img> to give the
 * cards one shape to render.
 */
const extensionPlatformConfig = () =>
    Object.fromEntries(
        Object.entries(registeredPlatforms()).map(([slug, definition]) => [
            slug,
            {
                label: definition.label || slug,
                icon: platformIconImg(slug),
                iconWithBG: platformIconImg(slug, true),
            },
        ])
    );

/** Built-in networks plus whatever an extension is serving right now. */
const platformConfig = () => ({ ...BUILTIN_PLATFORM_CONFIG, ...extensionPlatformConfig() });

const platformOrder = () => withExtensionSlugs(BUILTIN_PLATFORM_ORDER, registeredSlugs());

const processProfiles = (list) => {
    if (!Array.isArray(list)) return [];

    const uniqueMap = new Map();
    list.forEach((item) => {
        if (item && item.id !== undefined && item.id !== null) {
            uniqueMap.set(String(item.id), item);
        }
    });

    return Array.from(uniqueMap.values());
};

const SocialShare = () => {
    // The per-network editor (formerly the "Manage Social Sharing" window) lives in this column now. It mounts the
    // first time the window opens, so an editor page load does not fetch templates and profiles for nothing.
    const [panelOpened, setPanelOpened] = useState(false);
    const [templatesSavedTick, setTemplatesSavedTick] = useState(0);
    const [previewTarget, setPreviewTarget] = useState(null);
    const [drawerTarget, setDrawerTarget] = useState(null);
    const [shareSlot, setShareSlot] = useState(null);
    useEffect(() => {
        const modal = document.getElementById('wpsp-post-panel-modal');
        if (!modal) {
            setPanelOpened(true);
            return;
        }
        const check = () => {
            if (modal.classList.contains('wpsp-post-panel-active')) {
                setPanelOpened(true);
            }
        };
        check();
        const observer = new MutationObserver(check);
        observer.observe(modal, { attributes: true, attributeFilter: ['class'] });
        return () => observer.disconnect();
    }, []);
    useEffect(() => {
        if (panelOpened) {
            setPreviewTarget(document.getElementById('wpsp-panel-preview'));
            setDrawerTarget(document.getElementById('wpsp-post-panel'));
            setShareSlot(document.getElementById('wpsp-panel-share-slot'));
        }
    }, [panelOpened]);
    const { state, dispatch } = useContext(AppContext);

    const { socialShareSettings } = state;
    const { isSocialShareDisabled, socialBannerUrl } = socialShareSettings;
    const [selectedProfilesByPlatform, setSelectedProfilesByPlatform] = useState({});
    const [isProfilesLoading, setIsProfilesLoading] = useState(false);
    const [isRemoveBanner, setIsRemoveBanner] = useState(false);
    // Use useSelect to reactively fetch meta
    const meta = wp.data.useSelect((select) => {
        const store = select('core/editor');
        return store ? store.getEditedPostAttribute('meta') : null;
    }, []);
    const postId = wp.data.useSelect((select) => {
        const store = select('core/editor');
        return store ? store.getCurrentPostId() : null;
    }, []);

    useEffect(() => {
        let imageId = null;
        let disabled = false;
        let bannerUrl = '';
        let isClassic = false;

        if (meta) {
            imageId = meta._wpscppro_custom_social_share_image;
            disabled = meta._wpscppro_dont_share_socialmedia;
        } else if (typeof window.WPSchedulePostsFree !== 'undefined') {
            imageId = window.WPSchedulePostsFree._wpscppro_custom_social_share_image_id;
            // Handle string/boolean mismatch from PHP localization
            disabled = window.WPSchedulePostsFree._wpscppro_dont_share_socialmedia === '1' || window.WPSchedulePostsFree._wpscppro_dont_share_socialmedia === true;
            bannerUrl = window.WPSchedulePostsFree._wpscppro_custom_social_share_image || '';
            isClassic = true;
        }

        const updateState = (url) => {
            dispatch({
                type: 'SET_SOCIAL_SHARE_SETTINGS',
                payload: {
                    isSocialShareDisabled: disabled || false,
                    socialBannerId: imageId,
                    socialBannerUrl: url,
                },
            });
        };

        if (imageId) {
            if (isClassic && bannerUrl) {
                updateState(bannerUrl);
            } else if (typeof wp.media !== 'undefined') {
                const attachment = wp.media.attachment(imageId);
                attachment.fetch().then(() => {
                    updateState(attachment.get('url'));
                }).catch(() => {
                    updateState('');
                });
            } else {
                updateState(bannerUrl);
            }
        } else {
            dispatch({
                type: 'SET_SOCIAL_SHARE_SETTINGS',
                payload: {
                    isSocialShareDisabled: disabled || false,
                    socialBannerId: null,
                    socialBannerUrl: '',
                },
            });
        }
    }, [meta, dispatch]);

    useEffect(() => {
        const resolvedPostId = postId || (window.WPSchedulePostsFree ? window.WPSchedulePostsFree.current_post_id : null);

        if (!resolvedPostId || !wp?.apiFetch) {
            setSelectedProfilesByPlatform({});
            return;
        }

        let isMounted = true;

        const fetchSelectedProfiles = async () => {
            try {
                setIsProfilesLoading(true);

                const templateResponse = await wp.apiFetch({
                    path: `/wp-scheduled-posts/v1/custom-templates/${resolvedPostId}`,
                    method: 'GET',
                });

                const templateData = templateResponse?.data || templateResponse || {};
                const mappedData = {};

                platformOrder().forEach((platform) => {
                    const selectedIds = Array.isArray(templateData?.[platform]?.profiles)
                        ? templateData[platform].profiles.map((id) => String(id))
                        : [];

                    if (!selectedIds.length) {
                        return;
                    }

                    mappedData[platform] = selectedIds.map((profileId) => ({
                        id: profileId,
                        name: profileId,
                        thumbnail_url: '',
                    }));
                });

                // Set from saved template data first so cards always appear.
                if (isMounted) {
                    setSelectedProfilesByPlatform(mappedData);
                }

                try {
                    const optionDataRaw = await wp.apiFetch({
                        path: '/wp-scheduled-posts/v1/get-option-data',
                        method: 'GET',
                    });

                    const optionData = typeof optionDataRaw === 'string' ? JSON.parse(optionDataRaw) : optionDataRaw;

                    const pinterestData = (optionData?.pinterest_profile_list || [])
                        .map((user) => ({
                            id: user?.default_board_name?.value,
                            name: user?.default_board_name?.label,
                            thumbnail_url: user?.thumbnail_url,
                            ...user,
                        }))
                        .filter((item) => item.id);

                    const allProfiles = {
                        facebook: processProfiles(optionData?.facebook_profile_list),
                        twitter: processProfiles(optionData?.twitter_profile_list),
                        linkedin: processProfiles(optionData?.linkedin_profile_list),
                        pinterest: processProfiles(pinterestData),
                        instagram: processProfiles(optionData?.instagram_profile_list),
                        medium: processProfiles(optionData?.medium_profile_list),
                        threads: processProfiles(optionData?.threads_profile_list),
                        bluesky: processProfiles(optionData?.bluesky_profile_list),
                        mastodon: processProfiles(optionData?.mastodon_profile_list),
                    };

                    // A network from an extension names its own option key, so take
                    // it from the registry rather than hardcoding one per platform.
                    registeredSlugs().forEach((slug) => {
                        const listKey = platformListKey(slug);
                        if (listKey) {
                            allProfiles[slug] = processProfiles(optionData?.[listKey]);
                        }
                    });

                    // Treat the post as having a saved selection when its custom
                    // template has been configured at all — i.e. ANY platform has a
                    // template OR selected profiles. This mirrors how the backend sets
                    // _wpsp_enable_custom_social_template and how the Manage Social
                    // Sharing modal computes hasSavedCustomTemplate. Checking profiles
                    // alone is wrong: a post can have a saved template with every
                    // profile deselected, and it must NOT fall back to defaulting every
                    // enabled platform back on (which made deselected platforms reappear
                    // under "Selected Social Platforms").
                    const hasSavedSelection = platformOrder().some((platform) => {
                        const data = templateData?.[platform];
                        if (!data) return false;
                        const hasTemplate = typeof data.template === 'string' && data.template.trim() !== '';
                        const hasProfiles = Array.isArray(data.profiles) && data.profiles.length > 0;
                        return hasTemplate || hasProfiles;
                    });

                    if (hasSavedSelection) {
                        const enrichedData = {};

                        platformOrder().forEach((platform) => {
                            const selectedIds = mappedData[platform]?.map((profile) => String(profile.id)) || [];
                            if (!selectedIds.length) {
                                return;
                            }

                            const availableProfiles = allProfiles[platform] || [];
                            const availableById = new Map(
                                availableProfiles.map((profile) => [String(profile.id), profile])
                            );

                            enrichedData[platform] = selectedIds.map((profileId) => {
                                const profile = availableById.get(profileId);
                                return profile || {
                                    id: profileId,
                                    name: profileId,
                                    thumbnail_url: '',
                                };
                            });
                        });

                        if (isMounted) {
                            setSelectedProfilesByPlatform(enrichedData);
                        }
                    } else {
                        // No saved selection (new post): default to enabled platforms with
                        // their enabled profiles, up to the per-network profile limit —
                        // mirroring Helper::get_social_profile() so the UI honestly reflects
                        // what will actually be shared.
                        const socialEnabled = window.WPSchedulePostsFree?.social_media_enabled || {};
                        const profileLimit = Number(window.WPSchedulePostsFree?.social_profile_limit) || 1;
                        const defaultData = {};

                        platformOrder().forEach((platform) => {
                            if (!socialEnabled[platform]) {
                                return;
                            }
                            const enabledProfiles = (allProfiles[platform] || []).filter(
                                (profile) => profile.status !== false
                            );
                            if (!enabledProfiles.length) {
                                return;
                            }
                            defaultData[platform] = enabledProfiles.slice(0, profileLimit);
                        });

                        if (isMounted) {
                            setSelectedProfilesByPlatform(defaultData);
                        }
                    }
                } catch (profilesError) {
                    // Keep already-mapped IDs if profile option data fails.
                    // eslint-disable-next-line no-console
                    console.error('Error fetching profile option data:', profilesError);
                }
            } catch (error) {
                if (isMounted) {
                    setSelectedProfilesByPlatform({});
                }
                // eslint-disable-next-line no-console
                console.error('Error fetching selected social profiles:', error);
            } finally {
                if (isMounted) {
                    setIsProfilesLoading(false);
                }
            }
        };

        fetchSelectedProfiles();

        return () => {
            isMounted = false;
        };
    }, [postId, state.isOpenCustomSocialMessageModal, templatesSavedTick]);

    const selectedPlatformCards = useMemo(() => {
        // Only surface platforms that are currently enabled in the global settings
        // ("Manage Social Sharing"). A platform may still have profiles saved in the
        // post's custom template after being disabled — without this guard those
        // disabled platforms would keep showing here even though they are greyed out
        // (and not shared to) inside the Manage Social Sharing modal.
        const socialEnabled = window.WPSchedulePostsFree?.social_media_enabled || {};

        return platformOrder()
            .filter((platform) => socialEnabled[platform])
            .filter((platform) => Array.isArray(selectedProfilesByPlatform[platform]) && selectedProfilesByPlatform[platform].length > 0)
            .map((platform) => ({
                platform,
                ...platformConfig()[platform],
                profiles: selectedProfilesByPlatform[platform],
            }));
    }, [selectedProfilesByPlatform]);
    const hasSavedSocialMessage = selectedPlatformCards.length > 0;
    const resolvedPostId = postId || (window.WPSchedulePostsFree ? window.WPSchedulePostsFree.current_post_id : null);

    // Helper to update global state
    const updateSettings = (updates) => {
        dispatch({
            type: 'SET_SOCIAL_SHARE_SETTINGS',
            payload: updates,
        });
    };

    const openMediaUploader = () => {
        if (typeof wp === 'undefined' || !wp.media) return;

        const custom_uploader = wp.media({
            title: 'Upload Social Banner',
            button: {
                text: 'Use this media',
            },
            multiple: false,
            library: {
                type: 'image',
            },
        });

        custom_uploader.on('select', () => {
            const attachment = custom_uploader.state().get('selection').first().toJSON();
            updateSettings({
                socialBannerId: attachment.id,
                socialBannerUrl: attachment.url,
            });
        });

        custom_uploader.open();
    };

    const removeSocialBanner = () => {
        setIsRemoveBanner(false);
        updateSettings({
            socialBannerId: null,
            socialBannerUrl: '',
        });
    };

    const handleRemoveBanner = () => {
        setIsRemoveBanner(true);
    }

    const handleDisableSocialShare = (e) => {
        updateSettings({
            isSocialShareDisabled: e.target.checked,
        });
    };

    const handleCustomSocialMessage = () => {
        dispatch({ type: 'SET_CUSTOM_SOCIAL_MESSAGE_MODAL', payload: !state.isOpenCustomSocialMessageModal });
    };

    return (
        <div className="wpsp-modal-social-share">
            <div className="wpsp-panel-section-head">
                <span className="wpsp-panel-section-icon" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><circle cx="18" cy="5" r="3" /><circle cx="6" cy="12" r="3" /><circle cx="18" cy="19" r="3" /><line x1="8.59" y1="13.51" x2="15.42" y2="17.49" /><line x1="15.41" y1="6.51" x2="8.59" y2="10.49" /></svg>
                </span>
                <div>
                    <h2>{ __('Social Share', 'wp-scheduled-posts') }</h2>
                    <p>{ __('Where and how this post is shared.', 'wp-scheduled-posts') }</p>
                </div>
            </div>
            <div className="wpsp-post--card">
                <div className="wpsp-disabled-social-share-checkbox">
                    <div className="wpsp-share-checkbox">
                        <input
                            type="checkbox"
                            id="socialShareDisable"
                            name="socialShareDisable"
                            checked={isSocialShareDisabled}
                            onChange={handleDisableSocialShare}
                        />
                        <label htmlFor="socialShareDisable">{ __('Disable Social Share', 'wp-scheduled-posts') }</label>
                    </div>
                </div>
                <div className={`wpsp-custom-social-message-with-banner`}>
                    <div className="wpsp-upload-social-banner">
                        { !socialBannerUrl &&
                            <div className="wpsp-upload-social-banner-btn">
                                <button className="wpsp-upload-social-share-btn" onClick={openMediaUploader}>Upload Social Banner</button>
                                <p>{ __('The featured image will be used by default', 'wp-scheduled-posts') }</p>
                            </div>
                        }
                        
                        { !isRemoveBanner ? <div className="wpsp-upload-social-banner-preview">
                            <div className="wpsp-upload-social-banner-preview-inner">
                                {socialBannerUrl && <img style={{ width: '100%', height: 'auto' }} src={socialBannerUrl} alt="Social Banner" />}
                            </div>
                        </div> : <div className="wpsp-upload-social-banner-remove-confirm">
                            <h3>{ __('Remove Social Banner?', 'wp-scheduled-posts') }</h3>
                            <p>{ __('Delete this banner image? The featured image will be used when sharing', 'wp-scheduled-posts') }</p>
                            <div className='wpsp-remove-social-banner-btn-wrapper'>
                                <button className="wpsp-cancel-remove-banner-btn" onClick={() => setIsRemoveBanner(false)}>{ __('Cancel', 'wp-scheduled-posts') }</button>
                                <button className="wpsp-remove-banner-btn" onClick={removeSocialBanner}>{ __('Yes, Remove', 'wp-scheduled-posts') }</button>
                            </div>
                        </div> }
                        { (socialBannerUrl && !isRemoveBanner) && <div className="wpsp-upload-social-banner-remove">
                            <button className="wpsp-upload-social-share-btn" onClick={openMediaUploader}>{ __('Update Banner', 'wp-scheduled-posts') }</button>
                            <button className="wpsp-remove-banner-social-share-btn" onClick={handleRemoveBanner}>{ __('Remove Banner', 'wp-scheduled-posts') }</button>
                        </div> }
                    </div>
                    {panelOpened && !isSocialShareDisabled && (
                        <WPSPCustomTemplateModal
                            inline
                            postId={resolvedPostId}
                            onRegister={(api) => Object.assign(templateSaver, api)}
                            onSaved={() => setTemplatesSavedTick((n) => n + 1)}
                            previewTarget={previewTarget}
                            drawerTarget={drawerTarget}
                        />
                    )}
                    <div className='wpsp-social-platforms-card-wrapper'>
                        <div className='wpsp-social-btn--wrapper'>
                            {(() => {
                                const shareNow = <ShareNowButton selectedProfilesByPlatform={selectedProfilesByPlatform} postId={resolvedPostId} hasSavedSocialMessage={hasSavedSocialMessage} />;
                                // In the window's footer, next to Save, as in the new design.
                                return shareSlot ? createPortal(shareNow, shareSlot) : shareNow;
                            })()}
                        </div>
                    </div>
                    {isSocialShareDisabled &&
                        <div className="wpsp-social-share-disabled-message">
                            <svg width="32" height="32" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <g clip-path="url(#clip0_5703_6004)">
                                <path d="M15.9993 2.66797C23.3633 2.66797 29.3327 8.6373 29.3327 16.0013C29.3355 19.5019 27.9614 22.8632 25.5072 25.3595C23.053 27.8558 19.7156 29.2867 16.2154 29.3434C12.7152 29.4002 9.33313 28.0781 6.79935 25.6626C4.26556 23.2472 2.78333 19.9322 2.67268 16.4333L2.66602 16.0013L2.67135 15.628C2.86868 8.4373 8.75935 2.66797 15.9993 2.66797ZM16.0127 20.0013L15.8433 20.0106C15.5193 20.0492 15.2206 20.2052 15.0039 20.4493C14.7872 20.6933 14.6675 21.0083 14.6675 21.3346C14.6675 21.661 14.7872 21.976 15.0039 22.22C15.2206 22.464 15.5193 22.6201 15.8433 22.6586L15.9993 22.668L16.1687 22.6586C16.4927 22.6201 16.7914 22.464 17.0081 22.22C17.2248 21.976 17.3445 21.661 17.3445 21.3346C17.3445 21.0083 17.2248 20.6933 17.0081 20.4493C16.7914 20.2052 16.4927 20.0492 16.1687 20.0106L16.0127 20.0013ZM15.9993 9.33464C15.6728 9.33468 15.3576 9.45458 15.1135 9.67159C14.8695 9.8886 14.7136 10.1876 14.6753 10.512L14.666 10.668V16.0013L14.6753 16.1573C14.7139 16.4814 14.87 16.78 15.114 16.9968C15.358 17.2135 15.673 17.3332 15.9993 17.3332C16.3257 17.3332 16.6407 17.2135 16.8847 16.9968C17.1287 16.78 17.2848 16.4814 17.3233 16.1573L17.3327 16.0013V10.668L17.3233 10.512C17.2851 10.1876 17.1292 9.8886 16.8852 9.67159C16.6411 9.45458 16.3259 9.33468 15.9993 9.33464Z" fill="#EF963C"/>
                                </g>
                                <defs>
                                <clipPath id="clip0_5703_6004">
                                <rect width="32" height="32" fill="white"/>
                                </clipPath>
                                </defs>
                            </svg>
                            <h3>{ __('Social sharing is disabled','wp-scheduled-posts') }</h3>
                            <p>{ __('Enable it to manage platforms.','wp-scheduled-posts') }</p>
                        </div>
                    }
                </div>
            </div>
        </div>
    );
};

export default SocialShare;
