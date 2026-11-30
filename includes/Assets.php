<?php

namespace WPSP;

use WPSP\Social\InstantShare;

class Assets
{
    public function __construct()
    {
        // admin script
        add_action('enqueue_block_assets', [$this, 'guten_scripts']);
        add_action('admin_enqueue_scripts', [$this, 'guten_scripts']);
        add_action('enqueue_block_editor_assets', [$this, 'gutenberg_sidebar_script']);
        add_action('admin_enqueue_scripts', [$this, 'plugin_scripts']);
        // adminbar enqueue
        add_action('admin_enqueue_scripts', [$this, 'adminbar_script']);
        add_action('admin_enqueue_scripts', [$this, 'dequeue_script']);
        add_action('wp_enqueue_scripts', [$this, 'adminbar_script']);

        add_action('elementor/editor/after_enqueue_scripts', function () {
            $allow_post_types = \WPSP\Helper::get_all_allowed_post_type();
            if (!Helper::is_user_allow()) {
                return;
            }
            // Like classic and Gutenberg: no button or panel for post types outside Show Post Types (85074).
            if (!self::is_elementor_post_type_allowed()) {
                return;
            }
            $post_id = isset($_GET['post']) ? absint($_GET['post']) : get_the_ID();
            $post = get_post($post_id);
            $post_type = $post ? $post->post_type : get_post_type(get_the_ID());
            $socialshareimage = $post_id ? get_post_meta($post_id, '_wpscppro_custom_social_share_image', true) : '';
            $imageUrl = '';
            if ($socialshareimage) {
                $image = wp_get_attachment_image_src($socialshareimage, 'full');
                $imageUrl = !empty($image[0]) ? $image[0] : '';
            }
            $disableSocialShare = $post_id ? get_post_meta($post_id, '_wpscppro_dont_share_socialmedia', true) : '';
            $featured_img_url = $post_id ? get_the_post_thumbnail_url($post_id, 'full') : '';
            wp_enqueue_style(
                'wp-components',
                includes_url( 'css/dist/components/style.css' ),
                array(),
                get_bloginfo( 'version' )
            );
            wp_enqueue_script('jquery-kylefoxModal', WPSP_ASSETS_URI . 'js/vendor/jquery.modal.min.js', array('jquery'), WPSP_VERSION, false);
            wp_enqueue_script('wpscp-el-editor', WPSP_ASSETS_URI . 'js/elementor-editor.js', array('jquery', 'tipsy'), WPSP_VERSION, true);
            wp_enqueue_style('jquery-kylefoxModal', WPSP_ASSETS_URI . 'css/vendor/jquery.modal.min.css', array(), WPSP_VERSION, 'all');
            wp_enqueue_style('wpscp-el-editor', WPSP_ASSETS_URI . 'css/elementor-editor.css', array(), WPSP_VERSION, 'all');
            wp_enqueue_style('wpsp-inter-font', WPSP_ASSETS_URI . 'css/wpsp-inter-font.css', array(), WPSP_VERSION, 'all');
            wp_enqueue_style('wpsp-post-panel', WPSP_ASSETS_URI . 'css/wpsp-post-panel.css', array(), Helper::asset_version('css/wpsp-post-panel.css'), 'all');
            wp_enqueue_style('wpsp-react-app', WPSP_ASSETS_URI . 'css/app.min.css', array(), Helper::asset_version('css/app.min.css'), 'all');
            wp_enqueue_script('wpsp-react-app', WPSP_ASSETS_URI . 'js/app.min.js', array('wp-element','wp-components','wp-data', 'wp-i18n', 'wp-hooks'), Helper::asset_version('js/app.min.js'), true);
            wp_localize_script('wpscp-el-editor', 'wpscpSocialProfile', array(
                'nonce' => wp_create_nonce('wpscp-pro-social-profile'),
                'is_post_type_selected' => in_array($post_type, $allow_post_types),
                'show_on_elementor_editor' => \WPSP\Helper::get_settings('show_on_elementor_editor'),
            ));
            wp_localize_script('wpsp-react-app', 'WPSchedulePostsFree', array(
                'nonce' => wp_create_nonce('wpscp-pro-social-profile'),
                'socialProfileURL' => admin_url('admin.php?page=schedulepress&tab=social-profile'),
                'publishImmediately' => __('Current Date', 'wp-scheduled-posts'),
                'publishFutureDate' => __('Future Date', 'wp-scheduled-posts'),
                'publish_button_off' => \WPSP\Helper::get_settings('show_publish_post_button'),
                'allowedPostTypes' => $allow_post_types,
                'assetsURI' => WPSP_ASSETS_URI,
                'adminURL' => admin_url(),
                'wpsp_settings_name' => WPSP_SETTINGS_NAME,
                '_wpscppro_custom_social_share_image' => $imageUrl,
                '_wpscppro_custom_social_share_image_id' => $socialshareimage,
                '_wpscppro_dont_share_socialmedia' => $disableSocialShare,
                'current_post_id' => $post_id,
                'current_post_title' => $post ? $post->post_title : '',
                'current_post_content' => $post ? $post->post_content : '',
                'current_post_status' => $post ? $post->post_status : '',
                'current_post_date' => $post ? $post->post_date : '',
                'current_post_date_gmt' => $post ? $post->post_date_gmt : '',
                'current_post_url' => $post_id ? get_permalink($post_id) : '',
                'current_post_featured_image' => $featured_img_url ? $featured_img_url : '',
                'is_pro' => class_exists('WPSP_PRO') ? true : false,
                'social_profile_limit' => Helper::social_profile_limit(),
                'currentTime' => array(
                    'date' => current_time('mysql'),
                    'date_gmt' => current_time('mysql', 1),
                ),
                'social_media_enabled' => [
                    'facebook' => \WPSP\Helper::get_settings('facebook_profile_status'),
                    'twitter' => \WPSP\Helper::get_settings('twitter_profile_status'),
                    'linkedin' => \WPSP\Helper::get_settings('linkedin_profile_status'),
                    'pinterest' => \WPSP\Helper::get_settings('pinterest_profile_status'),
                    'instagram' => \WPSP\Helper::get_settings('instagram_profile_status'),
                    'medium' => \WPSP\Helper::get_settings('medium_profile_status'),
                    'threads' => \WPSP\Helper::get_settings('threads_profile_status'),
                    'bluesky' => \WPSP\Helper::get_settings('bluesky_profile_status'),
                    'mastodon' => \WPSP\Helper::get_settings('mastodon_profile_status'),
                ] + self::extension_platform_status(),
                'social_platforms' => \WPSP\Social\Platforms::for_js(),
                'locked_platforms' => \WPSP\Social\Platforms::locked_for_js(),
            ));
        });


    }

    /**
     * Whether the post open in the Elementor editor is a type SchedulePress manages.
     *
     * @return bool
     */
    public static function is_elementor_post_type_allowed()
    {
        $allow_post_types = \WPSP\Helper::get_all_allowed_post_type();
        $allow_post_types = (!empty($allow_post_types) ? $allow_post_types : array('post'));
        $post_id = isset($_GET['post']) ? absint($_GET['post']) : get_the_ID();
        $post_type = $post_id ? get_post_type($post_id) : get_post_type();
        return in_array($post_type, $allow_post_types, true);
    }

    /**
     * Gutten Support
     * @since 1.2.0
     */
    public function guten_scripts()
    {
        global $post_type;
        $allow_post_types = \WPSP\Helper::get_all_allowed_post_type();
        $allow_post_types = (!empty($allow_post_types) ? $allow_post_types : array('post'));
        if (!Helper::is_user_allow()) {
            return;
        }
        if (!in_array($post_type, $allow_post_types) || !is_admin()) {
            return;
        }
        $socialshareimage = get_post_meta(get_the_id(), '_wpscppro_custom_social_share_image', true);
        $imageUrl = '';
        if ($socialshareimage != '') {
            $imageUrl = wp_get_attachment_image_src($socialshareimage, 'full');
            if (!empty($imageUrl[0])) {
                $imageUrl = $imageUrl[0];
            }
        }
        
        $disableSocialShare = get_post_meta(get_the_id(), '_wpscppro_dont_share_socialmedia', true);
        
        // Fetch additional post data for Classic Editor / Page Builders
        $post = get_post(get_the_ID());
        $featured_img_url = get_the_post_thumbnail_url(get_the_ID(), 'full');


        wp_enqueue_style('wpsp-inter-font', WPSP_ASSETS_URI . 'css/wpsp-inter-font.css', array(), WPSP_VERSION, 'all');
        wp_enqueue_style('wps-publish-button', WPSP_ASSETS_URI . 'css/wpspl-admin.css', array(), WPSP_VERSION, 'all');
        wp_enqueue_style('wpsp-post-panel', WPSP_ASSETS_URI . 'css/wpsp-post-panel.css', array(), Helper::asset_version('css/wpsp-post-panel.css'), 'all');
        wp_enqueue_style(WPSP_PLUGIN_SLUG . '-icon', WPSP_ADMIN_URL . 'Settings/assets/icon/style.css', array(), WPSP_VERSION);
        // wp_enqueue_script('wps-publish-button', WPSP_ASSETS_URI . 'js/wpspl-admin.min.js', array('wp-components', 'wp-data', 'wp-edit-post', 'wp-editor', 'wp-element', 'wp-i18n', 'wp-plugins', 'wp-hooks'), WPSP_VERSION, true);
        wp_enqueue_script('wpsp-react-app', WPSP_ASSETS_URI . 'js/app.min.js', array('wp-element','wp-components', 'wp-data', 'wp-i18n', 'wp-hooks'), Helper::asset_version('js/app.min.js'), true);
        wp_enqueue_style('wpsp-react-app', WPSP_ASSETS_URI . 'css/app.min.css', array(), Helper::asset_version('css/app.min.css'), 'all');
        wp_localize_script('wpsp-react-app', 'WPSchedulePostsFree', array(
            'nonce' => wp_create_nonce('wpscp-pro-social-profile'),
            'socialProfileURL' => admin_url('admin.php?page=schedulepress&tab=social-profile'),
            'publishImmediately' => __('Current Date', 'wp-scheduled-posts'),
            'publishFutureDate' => __('Future Date', 'wp-scheduled-posts'),
            'publish_button_off' => \WPSP\Helper::get_settings('show_publish_post_button'),
            'allowedPostTypes' => $allow_post_types,
            'assetsURI' => WPSP_ASSETS_URI,
            'adminURL' => admin_url(),
            'wpsp_settings_name' => WPSP_SETTINGS_NAME,
            '_wpscppro_custom_social_share_image' => $imageUrl,
            '_wpscppro_custom_social_share_image_id' => $socialshareimage,
            '_wpscppro_dont_share_socialmedia' => $disableSocialShare,
            'current_post_id' => get_the_ID(),
            'current_post_title' => $post ? $post->post_title : '',
            'current_post_content' => $post ? $post->post_content : '',
            'current_post_status' => $post ? $post->post_status : '',
            'current_post_date' => $post ? $post->post_date : '',
            'current_post_date_gmt' => $post ? $post->post_date_gmt : '',
            'current_post_url' => get_permalink(get_the_ID()),
            'current_post_featured_image' => $featured_img_url ? $featured_img_url : '',
            'is_pro' => class_exists('WPSP_PRO') ? true : false,
            'social_profile_limit' => Helper::social_profile_limit(),
            'currentTime' => array(
                'date' => current_time('mysql'),
                'date_gmt' => current_time('mysql', 1),
            ),
            'social_media_enabled' => [
                'facebook' => \WPSP\Helper::get_settings('facebook_profile_status'),
                'twitter' => \WPSP\Helper::get_settings('twitter_profile_status'),
                'linkedin' => \WPSP\Helper::get_settings('linkedin_profile_status'),
                'pinterest' => \WPSP\Helper::get_settings('pinterest_profile_status'),
                'instagram' => \WPSP\Helper::get_settings('instagram_profile_status'),
                'medium' => \WPSP\Helper::get_settings('medium_profile_status'),
                'threads' => \WPSP\Helper::get_settings('threads_profile_status'),
                'bluesky' => \WPSP\Helper::get_settings('bluesky_profile_status'),
                'mastodon' => \WPSP\Helper::get_settings('mastodon_profile_status'),
            ] + self::extension_platform_status(),
            'social_platforms' => \WPSP\Social\Platforms::for_js(),
            'locked_platforms' => \WPSP\Social\Platforms::locked_for_js(),
        ));
    }

    /**
     * On/off state for each platform an extension registered.
     *
     * @return array<string,mixed>
     */
    public static function extension_platform_status()
    {
        $status = array();

        foreach (\WPSP\Social\Platforms::registered() as $slug => $definition) {
            $status[$slug] = \WPSP\Helper::get_settings($definition['status_key']);
        }

        return $status;
    }

    public function gutenberg_sidebar_script()
    {
        // Only adds the panel button and sidebar, whose app is not loaded for roles outside "Allow users" (6850).
        if ( ! Helper::is_user_allow() ) {
            return;
        }
        wp_enqueue_script(
            'wpsp-gutenberg-sidebar',
            WPSP_ASSETS_URI . 'js/gutenberg.js',
            array('wp-plugins', 'wp-edit-post', 'wp-editor', 'wp-element', 'wp-components', 'wp-i18n', 'wp-data'),
            WPSP_VERSION,
            true
        );
        $allow_post_types = \WPSP\Helper::get_all_allowed_post_type();
        wp_localize_script('wpsp-gutenberg-sidebar', 'WPSPSidebar', array(
            'assetsURI'         => WPSP_ASSETS_URI,
            'allowedPostTypes'  => $allow_post_types,
            'excludedPostTypes' => array( 'advanced_schedule' ),
        ));
    }

    /**
     * Enqueue Files on Start Plugin
     *
     * @function plugin_script
     */
    public function plugin_scripts($hook)
    {
        $current_screen = \get_current_screen();
        $_wpscppro_custom_social_share_image = get_post_meta(get_the_id(), '_wpscppro_custom_social_share_image', true);

        if (is_admin() && Helper::plugin_page_hook_suffix($current_screen->post_type, $hook)) {
            wp_enqueue_style('select2-css', WPSP_ASSETS_URI . 'css/vendor/select2.min.css', array(), WPSP_VERSION, 'all');
            wp_enqueue_style('wpscp-jquery-datetimepicker', WPSP_ASSETS_URI . 'css/vendor/jquery.datetimepicker.min.css', array(), WPSP_VERSION, 'all');
            wp_enqueue_style('chung-timepicker', WPSP_ASSETS_URI . 'css/vendor/chung-timepicker.css', array(), WPSP_VERSION, 'all');
            wp_enqueue_style('notifi', WPSP_ASSETS_URI . 'css/vendor/notifi.css', array(), WPSP_VERSION, 'all');
            wp_enqueue_style('jquery-kylefoxModal', WPSP_ASSETS_URI . 'css/vendor/jquery.modal.min.css', array(), WPSP_VERSION, 'all');
            wp_enqueue_style('jquery-timepicker', WPSP_ASSETS_URI . 'css/vendor/jquery.timepicker.min.css', array(), WPSP_VERSION, 'all');
            wp_enqueue_style('wpscp-admin', WPSP_ASSETS_URI . 'css/wpscp-admin.css', array(), WPSP_VERSION, 'all');
            wp_enqueue_media();
            /**
             * JavaScript File
             */
            wp_enqueue_script('jquery-ui-draggable');
            wp_enqueue_script('jquery-ui-droppable');
            wp_enqueue_script('wpscp-jquery-datetimepicker', WPSP_ASSETS_URI . 'js/vendor/jquery.datetimepicker.full.min.js', array('jquery'), WPSP_VERSION, false);
            wp_enqueue_script('chung-timepicker', WPSP_ASSETS_URI . 'js/vendor/chung-timepicker.js', array('jquery'), WPSP_VERSION, false);
            wp_enqueue_script('timepicker', WPSP_ASSETS_URI . 'js/vendor/jquery.timepicker.min.js', array('jquery'), WPSP_VERSION, false);
            wp_enqueue_script('jquery-kylefoxModal', WPSP_ASSETS_URI . 'js/vendor/jquery.modal.min.js', array('jquery'), WPSP_VERSION, false);
            wp_enqueue_script('select2', WPSP_ASSETS_URI . 'js/vendor/select2.full.js', array('jquery'), WPSP_VERSION, false);
            wp_enqueue_script('sweetalert', WPSP_ASSETS_URI . 'js/vendor/sweetalert.min.js', array('jquery'), WPSP_VERSION, false);
            wp_enqueue_script('notifi', WPSP_ASSETS_URI . 'js/vendor/notifi.min.js', array('jquery'), WPSP_VERSION, false);
            wp_enqueue_script('wpscp-script', WPSP_ASSETS_URI . 'js/wpscp-script.js', array('jquery'), WPSP_VERSION, false);
            wp_localize_script(
                'wpscp-script',
                'wpscp_ajax',
                array(
                    'is_active_classic_editor' => Helper::is_enable_classic_editor(),
                    'ajax_url' => admin_url('admin-ajax.php'),
                    '_wpnonce' => wp_create_nonce('wp_rest'),
                    '_wpscppro_custom_social_share_image' => $_wpscppro_custom_social_share_image,
                )
            );
            wp_enqueue_script('md5.min.js', WPSP_ASSETS_URI . 'js/vendor/md5.min.js', array(), WPSP_VERSION, true);
            wp_enqueue_script('wpsp-socialprofile', WPSP_ASSETS_URI . 'js/wpsp-socialprofile.js', array('jquery', 'jquery-kylefoxModal', 'md5.min.js'), WPSP_VERSION, true);
            wp_localize_script('wpsp-socialprofile', 'wpscpSocialProfile', array(
                'plugin_url' => WPSP_PLUGIN_ROOT_URI,
                'nonce' => wp_create_nonce('wpscp-pro-social-profile'),
                'redirect_url' => WPSP_SOCIAL_OAUTH2_TOKEN_MIDDLEWARE,
                'is_active_pro' => class_exists('WPSP_PRO'),
                'is_active_classis_editor' => Helper::is_enable_classic_editor(),
                'extension_platforms' => array_keys(\WPSP\Social\Platforms::registered()),
            ));
        }
        // admin notice for all wordpress dashboard
        wp_enqueue_style('wpscp-admin-notice', WPSP_ASSETS_URI . 'css/wpscp-admin-notice.css', array(), WPSP_VERSION, 'all');
    }

    public function get_current_page_slug()
    {
        if (isset($_GET['page'])) {
            return sanitize_text_field($_GET['page']);
        }
        return '';
    }


    /**
     * Admin bar Script
     * add some css and js in adminbar
     *
     * @since 2.3.1
     */
    public function adminbar_script()
    {
        if (is_admin_bar_showing()) {
            wp_enqueue_style('wpscp-adminbar', WPSP_ASSETS_URI . 'css/adminbar.css', array(), WPSP_VERSION, 'all');
            wp_enqueue_script('wpscp-adminbar', WPSP_ASSETS_URI . 'js/adminbar.js', array('jquery'), WPSP_VERSION, false);
        }
    }

    public function dequeue_script()
    {
        if ('schedulepress' === $this->get_current_page_slug() || 'schedulepress-calendar' === $this->get_current_page_slug()) {
            wp_dequeue_style('pvfw-admin-css');
        }
    }

}
