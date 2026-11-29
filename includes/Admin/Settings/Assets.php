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
        add_action('current_screen', [$this, 'onboarding_screen']);
    }

    /**
     * The setup screen is full screen: no admin notices over it (they show again on the next page).
     */
    public function onboarding_screen($screen)
    {
        if (!$screen || !$this->is_onboarding_hook($screen->id)) {
            return;
        }
        // the page has no menu item, so WordPress has no title for it
        $GLOBALS['title'] = __('SchedulePress Setup', 'wp-scheduled-posts');
        remove_all_actions('admin_notices');
        remove_all_actions('all_admin_notices');
        add_filter('admin_body_class', function ($classes) {
            return $classes . ' wpsp-onboarding-screen';
        });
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

        if ($this->is_onboarding_hook($hook)) {
            $this->onboarding_scripts();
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
                // The page frame (sidebar, header, footer) shared with the Dashboard; the tab links come from `settings.tabs`.
                'shell'            => $this->shell_data(),
            )));
            wp_set_script_translations(WPSP_PLUGIN_SLUG, 'wp-scheduled-posts');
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
                // The same page frame as the Dashboard and Settings (sidebar, header, footer).
                'shell'         => $this->shell_data(),
                'nav'           => $this->dashboard_nav(),
                'free_version'  => WPSP_VERSION,
                'pro_version'   => (defined('WPSP_PRO_VERSION') ? WPSP_PRO_VERSION : ''),
            )));
            wp_set_script_translations(WPSP_PLUGIN_SLUG, 'wp-scheduled-posts');
        }
    }

    private function is_dashboard_hook($hook)
    {
        $suffix = '_page_' . WPSP_SETTINGS_SLUG . '-dashboard';
        return substr($hook, -strlen($suffix)) === $suffix;
    }

    private function is_onboarding_hook($hook)
    {
        $suffix = '_page_' . WPSP_SETTINGS_SLUG . '-onboarding';
        return substr($hook, -strlen($suffix)) === $suffix;
    }

    private function onboarding_scripts()
    {
        $dep = include WPSCP_ADMIN_DIR_PATH . 'Settings/assets/js/onboarding.asset.php';
        wp_enqueue_style('wpsp-inter-font', WPSP_ASSETS_URI . 'css/wpsp-inter-font.css', array(), WPSP_VERSION);
        wp_enqueue_style(WPSP_PLUGIN_SLUG . '-onboarding', WPSP_ADMIN_URL . 'Settings/assets/css/onboarding.css', array('wpsp-inter-font'), $dep['version']);
        wp_enqueue_script(WPSP_PLUGIN_SLUG . '-onboarding', WPSP_ADMIN_URL . 'Settings/assets/js/onboarding.js', $dep['dependencies'], $dep['version'], true);
        wp_set_script_translations(WPSP_PLUGIN_SLUG . '-onboarding', 'wp-scheduled-posts');
        $settings = admin_url('admin.php?page=' . WPSP_SETTINGS_SLUG);
        $img = WPSP_ASSETS_URI . 'images/';
        // Networks as the Social Profile tab has them (one profile each in Free; Google Business Profile is Pro).
        $networks = array(
            array('key' => 'facebook', 'label' => __('Facebook', 'wp-scheduled-posts'), 'logo' => $img . 'facebook.svg', 'hint' => __('Pages and groups', 'wp-scheduled-posts')),
            array('key' => 'twitter', 'label' => __('X (Twitter)', 'wp-scheduled-posts'), 'logo' => $img . 'twitter.svg', 'hint' => __('Posts with link cards', 'wp-scheduled-posts')),
            array('key' => 'linkedin', 'label' => __('LinkedIn', 'wp-scheduled-posts'), 'logo' => $img . 'linkedin.svg', 'hint' => __('Profile or company page', 'wp-scheduled-posts')),
            array('key' => 'threads', 'label' => __('Threads', 'wp-scheduled-posts'), 'logo' => $img . 'threads.svg', 'hint' => __('Posts to your Threads profile', 'wp-scheduled-posts')),
            array('key' => 'instagram', 'label' => __('Instagram', 'wp-scheduled-posts'), 'logo' => $img . 'instagram.png'),
            array('key' => 'pinterest', 'label' => __('Pinterest', 'wp-scheduled-posts'), 'logo' => $img . 'pinterest.svg'),
            array('key' => 'medium', 'label' => __('Medium', 'wp-scheduled-posts'), 'logo' => $img . 'medium.svg'),
            array('key' => 'bluesky', 'label' => __('Bluesky', 'wp-scheduled-posts'), 'logo' => $img . 'bluesky.svg'),
            array('key' => 'mastodon', 'label' => __('Mastodon', 'wp-scheduled-posts'), 'logo' => $img . 'mastodon.svg'),
            array('key' => 'google_business', 'label' => __('Google Business', 'wp-scheduled-posts'), 'logo' => $img . 'google-my-business-logo.svg', 'pro' => true),
        );
        wp_localize_script(WPSP_PLUGIN_SLUG . '-onboarding', 'wpspOnboardingGlobal', apply_filters('wpsp_onboarding_global', array(
            'is_pro'        => defined('WPSP_PRO_VERSION'),
            'logo'          => WPSP_ASSETS_URI . 'images/wpsp-logo.png',
            'dashboard_url' => admin_url('admin.php?page=' . WPSP_SETTINGS_SLUG . '-dashboard'),
            'social_url'    => add_query_arg('tab', 'layout_social_profile', $settings),
            'license_url'   => add_query_arg('tab', 'layout_license', $settings),
            'upgrade_url'   => 'https://schedulepress.com/#pricing',
            'networks'      => $networks,
            'connect'       => array_slice($networks, 0, 4),
        )));
    }

    private function dashboard_scripts()
    {
        $dep = include WPSCP_ADMIN_DIR_PATH . 'Settings/assets/js/dashboard.asset.php';
        wp_enqueue_style('wpsp-inter-font', WPSP_ASSETS_URI . 'css/wpsp-inter-font.css', array(), WPSP_VERSION);
        wp_enqueue_style(WPSP_PLUGIN_SLUG . '-dashboard', WPSP_ADMIN_URL . 'Settings/assets/css/dashboard.css', array('wpsp-inter-font'), $dep['version']);
        wp_enqueue_script(WPSP_PLUGIN_SLUG . '-dashboard', WPSP_ADMIN_URL . 'Settings/assets/js/dashboard.js', $dep['dependencies'], $dep['version'], true);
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
     * What the Settings page needs to draw the same frame as the Dashboard.
     */
    private function shell_data()
    {
        return array(
            'dashboard_url' => admin_url('admin.php?page=' . WPSP_SETTINGS_SLUG . '-dashboard'),
            'settings_url'  => admin_url('admin.php?page=' . WPSP_SETTINGS_SLUG),
            'calendar_url'  => admin_url('admin.php?page=' . WPSP_SETTINGS_SLUG . '-calendar'),
            'upgrade_url'   => 'https://schedulepress.com/#pricing',
            'is_pro'        => defined('WPSP_PRO_VERSION'),
            'logo'          => WPSP_ASSETS_URI . 'images/wpsp-logo.png',
        );
    }

    /**
     * Sidebar links of the Dashboard page, keyed by Settings tab id (same keys the Settings page uses).
     * The Settings page builds its list from its own tabs, so a tab added there by a filter shows up there.
     */
    private function dashboard_nav()
    {
        $settings = admin_url('admin.php?page=' . WPSP_SETTINGS_SLUG);
        $tabs = array(
            'layout_general'         => __('General', 'wp-scheduled-posts'),
            'layout_calendar'        => __('Calendar', 'wp-scheduled-posts'),
            'layout_email_notify'    => __('Email Notify', 'wp-scheduled-posts'),
            'layout_mcp'             => __('AI (MCP)', 'wp-scheduled-posts'),
            'layout_social_profile'  => __('Social Profile', 'wp-scheduled-posts'),
            'layout_social_template' => __('Social Templates', 'wp-scheduled-posts'),
            'layout_ai'              => __('Write With AI', 'wp-scheduled-posts'),
            'layout_scheduling_hub'  => __('Scheduling Hub', 'wp-scheduled-posts'),
        );
        if (!class_exists('\\WPSP\\MCP\\Manager')) {
            unset($tabs['layout_mcp']);
        }
        if (defined('WPSP_PRO_VERSION')) {
            $tabs['layout_license'] = __('License', 'wp-scheduled-posts');
        }
        $nav = array(
            array('key' => 'dashboard', 'label' => __('Dashboard', 'wp-scheduled-posts'), 'url' => admin_url('admin.php?page=' . WPSP_SETTINGS_SLUG . '-dashboard')),
        );
        foreach ($tabs as $id => $label) {
            $url = 'layout_calendar' === $id ? admin_url('admin.php?page=' . WPSP_SETTINGS_SLUG . '-calendar') : add_query_arg('tab', $id, $settings);
            $nav[] = array('key' => $id, 'label' => $label, 'url' => $url);
        }
        return $nav;
    }
}
