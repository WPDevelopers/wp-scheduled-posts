<?php

namespace WPSP\Admin;

use WPSP\Helper;

class Menu
{
    /**
     * add plugin menu page and submenu pages
     */
    public function __construct()
    {
        $this->hooks();
    }



    /**
     * All Hooks Written Here
     * @method hooks
     * @since 1.0.0
     *
     */
    public function hooks()
    {
        add_action('admin_menu', array($this, 'admin_menu'), 20);
    }
    /**
     * add plugin main & sub menu for supported post type
     * @since 2.5.0
     * @return hooks
     */
    public function admin_menu()
    {
        add_menu_page(__('SchedulePress', 'wp-scheduled-posts'), __('SchedulePress', 'wp-scheduled-posts'), 'manage_options', WPSP_SETTINGS_SLUG, [$this, 'load_settings_template'], esc_url(WPSP_ASSETS_URI . 'images/wpsp-icon.png'), 80);
        // First submenu = where the top-level link opens. Settings keeps the slug `schedulepress`: the admin bar, notices and docs link to it.
        add_submenu_page(WPSP_SETTINGS_SLUG, __('Dashboard', 'wp-scheduled-posts'), __('Dashboard', 'wp-scheduled-posts'), 'manage_options', WPSP_SETTINGS_SLUG . '-dashboard', [$this, 'load_dashboard_template']);
        add_submenu_page(WPSP_SETTINGS_SLUG, __('Settings', 'wp-scheduled-posts'), __('Settings', 'wp-scheduled-posts'), 'manage_options', WPSP_SETTINGS_SLUG, [$this, 'load_settings_template']);
        add_submenu_page(WPSP_SETTINGS_SLUG, 'Calendar', 'Calendar', 'manage_options', WPSP_SETTINGS_SLUG . '-calendar', array($this, 'load_settings_template'));
        // First-run setup: no menu item (empty parent), opened once after a fresh install (Installer::plugin_redirect).
        add_submenu_page('', __('SchedulePress Setup', 'wp-scheduled-posts'), '', 'manage_options', WPSP_SETTINGS_SLUG . '-onboarding', [$this, 'load_onboarding_template']);
        $this->remove_duplicate_top_level_submenu();
        if( Helper::is_user_allow() ) {
            $this->add_sub_menu_for_calendar_supported_post_type();
        }
    }

    /**
     * With Dashboard first, WordPress adds a copy of the top-level item ("SchedulePress", same slug as Settings)
     * as the first submenu, unless another plugin item (Pro's Advanced Schedules) was registered earlier.
     * Two entries share the slug only in that case; drop the first, keep the real Settings one.
     */
    private function remove_duplicate_top_level_submenu()
    {
        global $submenu;
        if (empty($submenu[WPSP_SETTINGS_SLUG])) {
            return;
        }
        $same = array();
        foreach ($submenu[WPSP_SETTINGS_SLUG] as $i => $item) {
            if (isset($item[2]) && $item[2] === WPSP_SETTINGS_SLUG) {
                $same[] = $i;
            }
        }
        if (count($same) > 1) {
            unset($submenu[WPSP_SETTINGS_SLUG][$same[0]]);
        }
    }

    /**
     * Add Calendar Menu for supported post type
     */
    public function add_sub_menu_for_calendar_supported_post_type()
    {
        $allow_post_types = \WPSP\Helper::get_all_allowed_post_type();
        if (is_array($allow_post_types)) {
            foreach ($allow_post_types as $post_type) {
                $extra = '';
                $post_type_object = get_post_type_object($post_type);
                $admin_menu_url = ($post_type != 'post' ? 'edit.php?post_type=' . $post_type : 'edit.php');
                if(isset($post_type_object->show_in_menu) && is_string($post_type_object->show_in_menu)){
                    // print_r($post_type_object);
                    $extra = $admin_menu_url !== $post_type_object->show_in_menu ? " ({$post_type_object->label})" : '';
                    $admin_menu_url = $post_type_object->show_in_menu;
                }
                if('docs' === $post_type && function_exists('betterdocs')){
                    add_submenu_page('betterdocs-admin', __('Calendar', 'wp-scheduled-posts'), __('Calendar', 'wp-scheduled-posts') . $extra, 'edit_posts', WPSP_SETTINGS_SLUG . '-' . $post_type, array($this, 'load_settings_template'), 30);
                    continue;
                }
                add_submenu_page($admin_menu_url, __('Calendar', 'wp-scheduled-posts'), __('Calendar', 'wp-scheduled-posts') . $extra, 'edit_posts', WPSP_SETTINGS_SLUG . '-' . $post_type, array($this, 'load_settings_template'));
            }
        }
    }


    public function load_settings_template()
    {
        echo '<div id="wpsp-dashboard-body" class="wpsp-dashboard-body"></div>';
    }

    public function load_dashboard_template()
    {
        echo '<div id="wpsp-dashboard-page"></div>';
    }

    public function load_onboarding_template()
    {
        echo '<div id="wpsp-onboarding-page"></div>';
    }



    /**
     * Load Calendar Template
     * @method load_calendar_template
     * @since 3.0.1
     */
    public function load_calendar_template()
    {
        include_once WPSP_VIEW_DIR_PATH . 'calendar.php';
    }
}
