<?php

namespace WPSP\Admin\Settings;

use WPSP\Admin\Settings;
use WPSP\Helper;

class Assets
{
    protected $pageSlug;
    public $settings;

    public function __construct($slug, $settings)
    {
        $this->pageSlug = $slug;
        $this->settings = $settings;
        // settings enqueue
        add_action('admin_enqueue_scripts', [$this, 'settings_scripts']);
    }

    public function settings_scripts($hook)
    {
        // $current_screen = \get_current_screen();
        if(!(strpos($hook, '_page_' . WPSP_SETTINGS_SLUG) !== false)){
            return;
        }

        add_action('wp_print_scripts', function () {
            $isSkip = apply_filters('schedulepress_skip_no_conflict', false);

            if ($isSkip) {
                return;
            }

            global $wp_scripts;
            if (!$wp_scripts) {
                return;
            }

            $pluginUrl = plugins_url();
            foreach ($wp_scripts->queue as $script) {
                $src = $wp_scripts->registered[$script]->src;
                if (strpos($src, $pluginUrl) !== false && !strpos($src, WPSP_PLUGIN_SLUG) !== false) {
                    wp_dequeue_script($wp_scripts->registered[$script]->handle);
                }
            }
        }, 1);

        if ($this->is_dashboard_hook($hook)) {
            $this->dashboard_scripts();
            return;
        }

        if ($hook === 'toplevel_page_' . WPSP_SETTINGS_SLUG || WPSP_SETTINGS_SLUG . '_page_' . WPSP_SETTINGS_SLUG . '-calendar' === $hook){            // Load admin style sheet and JavaScript
            $dep = include WPSCP_ADMIN_DIR_PATH . 'Settings/assets/js/admin.asset.php';
            wp_enqueue_style(WPSP_PLUGIN_SLUG.'-icon', WPSP_ADMIN_URL . 'Settings/assets/icon/style.css', array(), $dep['version']);
            wp_enqueue_style('wpsp-inter-font', WPSP_ASSETS_URI . 'css/wpsp-inter-font.css', array(), WPSP_VERSION);
            wp_enqueue_style(WPSP_PLUGIN_SLUG, WPSP_ADMIN_URL . 'Settings/assets/css/admin.css', array(WPSP_PLUGIN_SLUG.'-icon', 'wpsp-inter-font'), $dep['version']);
            wp_enqueue_script(WPSP_PLUGIN_SLUG, WPSP_ADMIN_URL . 'Settings/assets/js/admin.js', $dep['dependencies'], $dep['version']);
            wp_localize_script(WPSP_PLUGIN_SLUG, 'wpspSettingsGlobal', apply_filters('wpsp_settings_global', array(
                'api_nonce' => wp_create_nonce('wp_rest'),
                'api_url' => rest_url(WPSP_PLUGIN_SLUG . '/v1/'),
                'settings' => $this->settings->get_settings_array(),
                'plugin_root_uri' => WPSP_PLUGIN_ROOT_URI,
                'plugin_root_path' => WPSP_ROOT_DIR_PATH,
                'assets_path'     => WPSP_PLUGIN_ROOT_URI.'assets/',
                'image_path'     => WPSP_PLUGIN_ROOT_URI.'assets/images/',
                'admin_image_path'  => WPSP_PLUGIN_ROOT_URI.'includes/Admin/Settings/app/assets/images',
                'free_version'     => WPSP_VERSION,
                'admin_ajax'       => admin_url( 'admin-ajax.php' ),
                'pro_version'      => (defined('WPSP_PRO_VERSION') ? WPSP_PRO_VERSION : ''),
                'min_pro_version'  => (defined('WPSP_MIN_PRO_VERSION') ? WPSP_MIN_PRO_VERSION : ''),
                'social_profile_limit' => \WPSP\Helper::social_profile_limit(),
                'social_platforms' => \WPSP\Social\Platforms::for_js(),
                'locked_platforms' => \WPSP\Social\Platforms::locked_for_js(),
            )));
        }
        else if (strpos($hook, '_page_' . WPSP_SETTINGS_SLUG) !== false){
            $dep = include WPSCP_ADMIN_DIR_PATH . 'Settings/assets/js/calendar.asset.php';
            wp_enqueue_style(WPSP_PLUGIN_SLUG.'-icon', WPSP_ADMIN_URL . 'Settings/assets/icon/style.css', array(), $dep['version']);
            wp_enqueue_style('wpsp-inter-font', WPSP_ASSETS_URI . 'css/wpsp-inter-font.css', array(), WPSP_VERSION);
            wp_enqueue_style(WPSP_PLUGIN_SLUG, WPSP_ADMIN_URL . 'Settings/assets/css/calendar.css', array(WPSP_PLUGIN_SLUG.'-icon', 'wpsp-inter-font'), $dep['version']);
            wp_enqueue_script(WPSP_PLUGIN_SLUG, WPSP_ADMIN_URL . 'Settings/assets/js/calendar.js', $dep['dependencies'], $dep['version']);
            wp_localize_script(WPSP_PLUGIN_SLUG, 'wpspSettingsGlobal', apply_filters('wpsp_settings_calendar', array(
                'name'          => 'calendar',
                'type'          => 'calendar',
                'label'         => null,
                'priority'      => 5,
                'start_of_week' => (int) get_option('start_of_week', 0),
                'schedule_time' => Helper::get_settings('calendar_schedule_time'),
                'rest_route'    => '/wpscp/v1/calendar',
                'timeZone'      => wp_timezone_string(),
                'image_path'    => WPSP_PLUGIN_ROOT_URI.'assets/images/',
                'post_types'    => array_values(Settings::normalize_options(\WPSP\Helper::get_allow_post_types())),
            )));
        }
    }

    private function is_dashboard_hook($hook)
    {
        $suffix = '_page_' . WPSP_SETTINGS_SLUG . '-dashboard';
        return substr($hook, -strlen($suffix)) === $suffix;
    }

    private function dashboard_scripts()
    {
        $dep = include WPSCP_ADMIN_DIR_PATH . 'Settings/assets/js/dashboard.asset.php';
        wp_enqueue_style('wpsp-inter-font', WPSP_ASSETS_URI . 'css/wpsp-inter-font.css', array(), WPSP_VERSION);
        wp_enqueue_style(WPSP_PLUGIN_SLUG . '-dashboard', WPSP_ADMIN_URL . 'Settings/assets/css/dashboard.css', array('wpsp-inter-font'), $dep['version']);
        wp_enqueue_script(WPSP_PLUGIN_SLUG . '-dashboard', WPSP_ADMIN_URL . 'Settings/assets/js/dashboard.js', $dep['dependencies'], $dep['version']);
        // The page's strings come from the language pack (translate.wordpress.org) as JSON, which WordPress only reads once this is called.
        wp_set_script_translations(WPSP_PLUGIN_SLUG . '-dashboard', 'wp-scheduled-posts');
        wp_localize_script(WPSP_PLUGIN_SLUG . '-dashboard', 'wpspDashboardGlobal', apply_filters('wpsp_dashboard_global', array(
            'rest_path'    => '/' . WPSP_PLUGIN_SLUG . '/v1/dashboard',
            'is_pro'       => defined('WPSP_PRO_VERSION'),
            'settings_url' => admin_url('admin.php?page=' . WPSP_SETTINGS_SLUG),
            'calendar_url' => admin_url('admin.php?page=' . WPSP_SETTINGS_SLUG . '-calendar'),
            'new_post_url' => admin_url('post-new.php'),
            'upgrade_url'  => 'https://schedulepress.com/#pricing',
            'free_version' => WPSP_VERSION,
            'pro_version'  => (defined('WPSP_PRO_VERSION') ? WPSP_PRO_VERSION : ''),
            'logo'         => WPSP_ASSETS_URI . 'images/wpsp-logo.png',
            'nav'          => $this->dashboard_nav(),
        )));
    }

    /**
     * Sidebar links of the Dashboard page: the real pages and Settings tabs, nothing that does not exist
     * (Rasel bhai's "Popup Design" is the post panel, not a page; License is a Pro tab).
     */
    private function dashboard_nav()
    {
        $settings = admin_url('admin.php?page=' . WPSP_SETTINGS_SLUG);
        $nav = array(
            array('key' => 'dashboard',        'label' => __('Dashboard', 'wp-scheduled-posts'),        'url' => admin_url('admin.php?page=' . WPSP_SETTINGS_SLUG . '-dashboard')),
            array('key' => 'general',          'label' => __('General', 'wp-scheduled-posts'),          'url' => add_query_arg('tab', 'layout_general', $settings)),
            array('key' => 'calendar',         'label' => __('Calendar', 'wp-scheduled-posts'),         'url' => admin_url('admin.php?page=' . WPSP_SETTINGS_SLUG . '-calendar')),
            array('key' => 'email-notify',     'label' => __('Email Notify', 'wp-scheduled-posts'),     'url' => add_query_arg('tab', 'layout_email_notify', $settings)),
            array('key' => 'social-profile',   'label' => __('Social Profile', 'wp-scheduled-posts'),   'url' => add_query_arg('tab', 'layout_social_profile', $settings)),
            array('key' => 'social-templates', 'label' => __('Social Templates', 'wp-scheduled-posts'), 'url' => add_query_arg('tab', 'layout_social_template', $settings)),
            array('key' => 'ai',               'label' => __('Write With AI', 'wp-scheduled-posts'),    'url' => add_query_arg('tab', 'layout_ai', $settings)),
            array('key' => 'scheduling-hub',   'label' => __('Scheduling Hub', 'wp-scheduled-posts'),   'url' => add_query_arg('tab', 'layout_scheduling_hub', $settings)),
        );
        if (defined('WPSP_PRO_VERSION')) {
            $nav[] = array('key' => 'license', 'label' => __('License', 'wp-scheduled-posts'), 'url' => add_query_arg('tab', 'layout_license', $settings));
        }
        return $nav;
    }
}
