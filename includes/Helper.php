<?php

namespace WPSP;

use WPSP\Deps\GuzzleHttp\Client;
use WPSP\Deps\GuzzleHttp\Exception\RequestException;
use WPSP\Deps\GuzzleHttp\Psr7\Request;

class Helper
{
    /**
     * Scheduling sets the status to `future`, and WordPress publishes that
     * publicly, so a private post must not be scheduled.
     */
    public static function is_private_post($post_id)
    {
        return get_post_status($post_id) === 'private';
    }

    public static function private_post_schedule_message()
    {
        return __('Private posts cannot be scheduled. Change the visibility first.', 'wp-scheduled-posts');
    }

    public static function get_all_post_type()
    {
        $postType = get_post_types('', 'names');
        $not_neccessary_post_types = array('custom_css', 'attachment', 'revision', 'nav_menu_item', 'customize_changeset', 'oembed_cache', 'user_request', 'product_variation', 'shop_order', 'scheduled-action', 'shop_order_refund', 'shop_coupon', 'nxs_qp');
        return array_diff($postType, $not_neccessary_post_types);
    }

    public static function get_all_taxonomies()
    {
        $taxonomies = get_taxonomies('', 'names');
        $not_necessary_taxonomies = array('nav_menu', 'link_category', 'post_format');
        return array_diff($taxonomies, $not_necessary_taxonomies);
    }

    /**
     * Character count (UTF-8), with a byte fallback when mbstring is absent.
     *
     * @param string $string
     * @return int
     */
    public static function mb_strlen($string)
    {
        return function_exists('mb_strlen') ? mb_strlen((string) $string, 'UTF-8') : strlen((string) $string);
    }

    /**
     * Substring by characters (UTF-8), so non-Latin text and emoji are not cut mid-character.
     *
     * @param string   $string
     * @param int      $start
     * @param int|null $length
     * @return string
     */
    public static function mb_substr($string, $start, $length = null)
    {
        if (function_exists('mb_substr')) {
            return mb_substr((string) $string, $start, $length, 'UTF-8');
        }
        return $length === null ? substr((string) $string, $start) : substr((string) $string, $start, $length);
    }

    /**
     * Length as X (Twitter) counts it, or a little more: CJK and emoji count 2, a link 23 more.
     *
     * @param string $string
     * @return int
     */
    public static function x_strlen($string)
    {
        return self::x_measure($string, PHP_INT_MAX)[1];
    }

    /**
     * Longest start of the text that fits $max as X counts it, without cutting a link or an emoji.
     *
     * @param string $string
     * @param int    $max
     * @return string
     */
    public static function x_substr($string, $max)
    {
        return self::x_measure($string, $max)[0];
    }

    /**
     * A post link on its own, as 23 or its characters if more: X counts 23 for a known domain, characters otherwise.
     *
     * @param string $url
     * @return int
     */
    public static function x_link_length($url)
    {
        return max(23, self::x_weight(self::x_normalize($url)));
    }

    /**
     * @return array [ text that fits $max, its weight ]
     */
    private static function x_measure($string, $max)
    {
        $string = self::x_normalize($string);
        // Anything domain-like is one piece and adds 23 per dot in it, so no link X finds is under-counted.
        preg_match_all('~(?:https?://)?(?:[\p{L}\p{M}\p{N}-]+\.)+\p{L}[\p{L}\p{M}]+(?:[/?#][^\s]*)?|\X~iu', $string, $pieces);
        $out    = '';
        $weight = 0;
        foreach ($pieces[0] as $piece) {
            $piece_weight = self::x_weight($piece) + 23 * preg_match_all('~\.\p{L}~u', $piece);
            if ($weight + $piece_weight > $max) {
                break;
            }
            $out    .= $piece;
            $weight += $piece_weight;
        }
        return [$out, $weight];
    }

    // X counts the NFC form, where a few characters (Bangla য় ড় ঢ় and similar) become two.
    private static function x_normalize($string)
    {
        $string = (string) $string;
        if (class_exists('Normalizer')) {
            $normal = \Normalizer::normalize($string, \Normalizer::FORM_C);
            return false === $normal ? $string : $normal;
        }
        return $string;
    }

    // X's weights: 1 in its light ranges (Latin, Bangla, Arabic and others up to U+10FF), 2 elsewhere.
    private static function x_weight($text)
    {
        $weight = 2 * self::mb_strlen($text) - preg_match_all('~[\x{0}-\x{10FF}\x{2000}-\x{200D}\x{2010}-\x{201F}\x{2032}-\x{2037}]~u', $text);
        if (!class_exists('Normalizer')) {
            // Without intl, count the characters NFC would split as 2.
            $weight += preg_match_all('~[\x{958}-\x{95F}\x{9DC}\x{9DD}\x{9DF}\x{A33}\x{A36}\x{A59}-\x{A5B}\x{A5E}\x{B5C}\x{B5D}\x{F43}\x{F4D}\x{F52}\x{F57}\x{F5C}\x{F69}\x{F73}\x{F75}\x{F76}\x{F78}\x{F81}\x{F93}\x{F9D}\x{FA2}\x{FA7}\x{FAC}\x{FB9}]~u', $text);
        }
        return $weight;
    }


    public static function get_all_allowed_post_type() {
        $allow_post_types = \WPSP\Helper::get_settings('allow_post_types');
        if( !is_array( $allow_post_types ) ) {
            return self::get_all_post_type();
        }
        if( in_array( 'all', $allow_post_types ) ) {
            $allow_post_types = self::get_all_post_type();
        }
        $allow_post_types = array_values( $allow_post_types );
        return $allow_post_types;
    }

    public static function get_all_allowed_taxonomy() {
        $allow_taxonomy_as_tags = \WPSP\Helper::get_settings('allow_taxonomy_as_tags');
        if( !is_array( $allow_taxonomy_as_tags ) ) {
            return self::get_all_taxonomies();
        }
        if( in_array( 'all', $allow_taxonomy_as_tags ) ) {
            $allow_taxonomy_as_tags = self::get_all_taxonomies();
        }
        $allow_taxonomy_as_tags = array_values( $allow_taxonomy_as_tags );
        return $allow_taxonomy_as_tags;
    }

    public static function get_allow_post_types()
    {
        $post_types       = [];
        $allow_post_types = \WPSP\Helper::get_settings('allow_post_types');
        $allow_post_types = (!empty($allow_post_types) ? $allow_post_types : array('post'));
        if( !is_array( $allow_post_types ) ) {
            return self::get_all_post_type();
        }
        if( in_array( 'all', $allow_post_types ) ) {
            $allow_post_types = self::get_all_post_type();
        }
        foreach ($allow_post_types as $post_type) {
            $post_type_object       = get_post_type_object($post_type);
            if(!empty($post_type_object)){
                $post_types[$post_type] = $post_type_object->label;
            }
        }
        return $post_types;
    }

    public static function get_all_category()
    {
        $category  = get_categories(array(
            'orderby' => 'name',
            'order'   => 'ASC',
            "hide_empty" => 0,
        ));
        $category = wp_list_pluck($category, 'name', 'slug');
        return array_merge(array('all' => 'All Categories'), $category);
    }

    public static function _get_all_category()
    {
        $return = ['result' => []];
        $allow_post_types  = \WPSP\Helper::get_all_allowed_post_type();
        $taxonomies = self::get_all_tax_term($allow_post_types);

        foreach ($taxonomies as $tax_label => $terms) {
            foreach ($terms as $term) {
                if(empty($return['result'][$tax_label])){
                    $return['result'][$tax_label] = [
                        'label' => $tax_label,
                        'options' => [[
                            'value' => $term['taxonomy'] . '.' . $term['slug'],
                            'label' => $term['name'],
                        ]],
                    ];
                }
                else{
                    $return['result'][$tax_label]['options'][] = [
                        'value' => $term['taxonomy'] . '.' . $term['slug'],
                        'label' => $term['name'],
                    ];
                }

            }
        }
        $return['result'] = array_values($return['result']);
        return $return['result'];
    }

    public static function get_post_types(){
        $post_type = (isset($_GET['post_type']) ? $_GET['post_type'] : '');
        if(isset($_GET['page']) && $_GET['page'] === 'schedulepress-post'){
            $post_type = 'post';
        }
        else if(isset($_GET['page']) && strpos($_GET['page'], 'schedulepress-') === 0){
            $post_type = str_replace('schedulepress-', '', $_GET['page']);
        }
        if($post_type == 'calendar'){
            $post_type = 'post';
        }

        return $post_type;
    }

    public static function get_all_tax_term($postTypes)
    {
        $taxonomies = [];
        $postTypes = (array) $postTypes;
        foreach ($postTypes as $key => $postType) {
            $tax = get_object_taxonomies($postType, 'objects');
            if(!empty($tax)){
                $terms = get_terms( array(
                    'taxonomy'   => array_keys($tax),
                    'hide_empty' => false,
                    // 'fields'     => 'id=>name',
                ) );
                foreach ($terms as $key => $term) {
                    $tax_label = $tax[$term->taxonomy]->label;
                    $taxonomies[$tax_label . " ($postType)"][$term->slug] = [
                        'term_id'  => $term->term_id,
                        'slug'     => $term->slug,
                        'name'     => $term->name,
                        'taxonomy' => $term->taxonomy,
                        'postType' => $postType,
                    ];
                }
            }
        }
        // $taxonomies = wp_list_pluck($taxonomies, 'name', 'slug');
        return $taxonomies;
    }

    public static function get_all_post_terms($pid = null){
        $pid = $pid ? $pid : get_the_id();
        $taxonomies = [];
        $tax = get_object_taxonomies(get_post_type($pid));
        $terms = wp_get_post_terms($pid, $tax);
        foreach ($terms as $key => $term) {
            $taxonomies[$term->taxonomy][] = $term->slug;
        }
        return $taxonomies;
    }

    public static function get_all_roles_as_dropdown($selected = array(), $skip_subscribe = false)
    {
        $p = '';
        $r = '';
        $editable_roles = \get_editable_roles();
        if (is_array($editable_roles) && count($editable_roles) > 0) {
            foreach ($editable_roles as $role => $details) {
                if ($role == 'subscriber' && $skip_subscribe == true) {
                    continue;
                }
                $name = translate_user_role($details['name']);
                if ($selected !== "" && is_array($selected) && in_array($role, $selected)) {
                    $p .= "\n\t<option selected='selected' value='" . esc_attr($role) . "'>$name</option>";
                } else {
                    $r .= "\n\t<option value='" . esc_attr($role) . "'>$name</option>";
                }
            }
        }

        return $p . $r;
    }

    public static function get_all_cats_id_to_slugs($allids)
    {
        $catSlug = array();
        if (is_array($allids)) {
            foreach ($allids as $id) {
                if ($id == 0) {
                    $catSlug[] = 'all';
                } else {
                    $category = \get_category($id);
                    $catSlug[] = $category->slug;
                }
            }
        }
        return $catSlug;
    }

    public static function get_all_roles()
    {
        if (!function_exists('get_editable_roles')) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
        }
        $allroles = wp_list_pluck(\get_editable_roles(), 'name');
        unset($allroles['subscriber']);
        return $allroles;
    }

    public static function is_user_allow()
    {
        global $current_user;
        $allow_user_by_role = \WPSP\Helper::get_settings('allow_user_by_role');
        if (empty($current_user->ID)) return false;
        $allow_user_by_role = (is_array($allow_user_by_role) && count($allow_user_by_role) > 0) ? $allow_user_by_role : array('administrator');
        if ( is_super_admin($current_user->ID) ) return true;
        if (!is_array($current_user->roles)) return false;
        if(is_array($allow_user_by_role)){
            foreach ($current_user->roles as $ur) {
                if (in_array($ur, $allow_user_by_role)) {
                    return true;
                    break;
                }
            }
        }
        return false;
    }

    public static function get_settings($key)
    {
        $wpsp_settings_v5 = json_decode(get_option(WPSP_SETTINGS_NAME, '{}'));
        if (isset($wpsp_settings_v5->{$key})) {
            return $wpsp_settings_v5->{$key};
        }
        return;
    }

    public static function wpsp_settings_v5()
    {
        return json_decode(get_option(WPSP_SETTINGS_NAME, '{}'));
    }

    /**
     * Whether the running SchedulePress Pro is older than this release expects.
     *
     * Pure, so the version matrix is testable without booting WordPress.
     *
     * @param string|null $pro_version Null when Pro is not active.
     * @return bool
     */
    public static function pro_needs_update($pro_version)
    {
        if (empty($pro_version) || !defined('WPSP_MIN_PRO_VERSION')) {
            return false;
        }

        // version_compare() ranks '5.4.0-beta1' below '5.4.0', so a beta or RC
        // of the very release being asked for would be told to update to
        // itself. Compare the release numbers and let the pre-release pass.
        return version_compare(self::release_version($pro_version), WPSP_MIN_PRO_VERSION, '<');
    }

    /**
     * The numeric release part of a version, dropping any pre-release suffix.
     *
     * '5.4.0-beta1' and '5.4.0-RC2' both become '5.4.0'.
     *
     * @param string $version
     * @return string
     */
    private static function release_version($version)
    {
        if (preg_match('/^[0-9]+(?:\.[0-9]+)*/', (string) $version, $matches)) {
            return $matches[0];
        }

        return (string) $version;
    }

    /**
     * Per-platform caption/template character limits.
     *
     * Single source of truth used by both template validation and AI caption
     * generation so the back-end never rejects content the UI shows as valid.
     * Reads the user-configured limits from `social_templates` in the settings
     * (the same numbers the editor's character counter displays) and falls back
     * to the platform defaults when a value is missing.
     *
     * @return array<string,int> Map of platform slug => character limit.
     */
    public static function get_social_platform_limits()
    {
        $defaults = array(
            'facebook'        => 63206,
            'twitter'         => 280,
            'linkedin'        => 1300,
            'pinterest'       => 500,
            'instagram'       => 2100,
            'medium'          => 45000,
            'threads'         => 480,
            'bluesky'         => 300,
            'mastodon'        => 500,
        );

        // Extension platforms (SchedulePress Pro) describe their own limit.
        $defaults = array_merge($defaults, \WPSP\Social\Platforms::limits());

        $templates = self::get_settings('social_templates');
        if (!is_object($templates)) {
            return $defaults;
        }

        $limits = $defaults;
        // The limit lives under a different key depending on the platform
        // (tweet_limit / status_limit / note_limit), so probe each.
        $limit_keys = array('tweet_limit', 'status_limit', 'note_limit');

        foreach ($defaults as $platform => $fallback) {
            if (!isset($templates->{$platform}) || !is_object($templates->{$platform})) {
                continue;
            }
            $config = $templates->{$platform};
            foreach ($limit_keys as $key) {
                if (isset($config->{$key}) && is_numeric($config->{$key}) && (int) $config->{$key} > 0) {
                    $limits[$platform] = (int) $config->{$key};
                    break;
                }
            }
        }

        return $limits;
    }

    /**
     * Check Supported Post type for admin page and plugin main settings page
     *
     * @return bool
     * @version 3.1.12
     */

    public static function plugin_page_hook_suffix($current_post_type, $hook)
    {
        $allow_post_types = (!empty(self::get_all_allowed_post_type()) ? self::get_all_allowed_post_type() : array('post'));
        if (
            in_array($current_post_type, $allow_post_types) ||
            $hook == 'posts_page_' . WPSP_SETTINGS_SLUG . '-post' ||
            $hook == 'toplevel_page_' .  WPSP_SETTINGS_SLUG ||
            $hook == WPSP_SETTINGS_SLUG . '_page_' . WPSP_SETTINGS_SLUG ||
            $hook == WPSP_SETTINGS_SLUG . '_page_' . WPSP_SETTINGS_SLUG . '-calendar' ||
            strpos($hook, '_page_' . WPSP_SETTINGS_SLUG) !== false
        ) {
            return true;
        }
        return false;
    }

    /**
     * Email Notify review Email List
     * @return array
     */
    public static function email_notify_review_email_list()
    {
        $email = array();
        // collect email from role
        $roles = self::get_settings('notify_author_post_review_by_role');
        if (!empty($roles)) {
            $email = wp_list_pluck(get_users(array(
                'fields'     => array('user_email'),
                'role__in'    => $roles
            )), 'user_email');
        }
        // collect email from email fields
        $meta_email = array_values(self::get_settings('notify_author_post_review_by_email'));
        if (!empty($meta_email)) {
            $email = array_merge($email, $meta_email);
        }
        // get email from username
        $meta_username = self::get_settings('notify_author_post_review_by_username');
        if (!empty($meta_username)) {
            $email = array_merge($email, wp_list_pluck(get_users(array(
                'fields'     => array('user_email'),
                'login__in'    => $meta_username
            )), 'user_email'));
        }
        return array_unique($email);
    }

    public static function email_notify_schedule_email_list()
    {
        $email = array();
        // collect email from role
        $roles = self::get_settings('notify_author_post_scheduled_by_role');
        if (!empty($roles)) {
            $email = wp_list_pluck(get_users(array(
                'fields'     => array('user_email'),
                'role__in'    => $roles
            )), 'user_email');
        }
        // collect email from email fields
        $meta_email = array_values(self::get_settings('notify_author_post_scheduled_by_email'));
        if (!empty($meta_email)) {
            $email = array_merge($email, $meta_email);
        }
        // get email from username
        $meta_username = self::get_settings('notify_author_post_scheduled_by_username');
        if (!empty($meta_username)) {
            $email = array_merge($email, wp_list_pluck(get_users(array(
                'fields'     => array('user_email'),
                'login__in'    => $meta_username
            )), 'user_email'));
        }
        return array_unique($email);
    }

    /**
     * social single profile data return
     * wpscp_get_social_profile
     *
     * @param  mixed $profile
     * @return array
     * @since 3.3.0
     */

    public static function get_social_profile($profile, $includes = [])
    {
        $list_key = $profile;
        $profile  = self::get_settings($list_key);
        $profile  = is_array($profile) || is_object($profile) ? (array) $profile : [];

        if( !empty( $includes ) ) {
            $includes = array_map(function($element) {
                return str_replace('.', ' ', $element);
            }, $includes);
            $profile = array_filter( $profile, function($get_single_profile) use($includes) {
                $single_name = str_replace('.', ' ', isset($get_single_profile->name) ? $get_single_profile->name : '');
                return in_array( $single_name, $includes );
            } );
        }
        $active = array_filter( $profile, function($single_profile) use ($list_key) {
            return is_object($single_profile) && !empty($single_profile->status) && self::is_shareable_account($list_key, $single_profile);
        } );
        // Keys stay the stored positions: the sharers look tokens up by them.
        $share = array_slice($active, 0, 1, true);

        /**
         * Profiles a post is shared to on one network.
         *
         * @param array  $share    The first active profile, keyed by its stored position.
         * @param string $list_key Settings key of the network's list, e.g. facebook_profile_list.
         * @param array  $profile  Every profile of the list that matched $includes, keys preserved.
         */
        $share = apply_filters('wpsp_social_share_profiles', $share, $list_key, $profile);
        return is_array($share) ? $share : [];
    }

    /**
     * Whether posts are shared to this kind of account: every kind but LinkedIn Pages.
     *
     * @param string $list_key Settings key of the network's list, e.g. linkedin_profile_list.
     * @param object $profile  One stored profile.
     * @return bool
     */
    public static function is_shareable_account($list_key, $profile)
    {
        $shareable = !($list_key === 'linkedin_profile_list' && isset($profile->type) && $profile->type === 'organization');
        /**
         * Whether posts can be shared to this kind of account.
         *
         * @param bool   $shareable False for LinkedIn Pages, true for the rest.
         * @param string $list_key  Settings key of the network's list.
         * @param object $profile   One stored profile.
         */
        return (bool) apply_filters('wpsp_social_shareable_account', $shareable, $list_key, $profile);
    }

    /**
     * Whether one more profile may be connected on a network.
     *
     * @param string $platform Network slug, e.g. facebook.
     * @return bool
     */
    public static function can_add_social_profile($platform)
    {
        $list = self::get_settings($platform . '_profile_list');
        $list = is_array($list) || is_object($list) ? (array) $list : [];
        if (empty($list)) {
            return true;
        }
        /**
         * Allow more than one profile on a network.
         *
         * @param bool   $allowed  False: one profile per network.
         * @param string $platform Network slug.
         * @param array  $list     Profiles already connected.
         */
        return (bool) apply_filters('wpsp_social_can_add_profile', false, $platform, $list);
    }

    public static function update_access_token( $type, $platformKey, $access_token ) {
        $wpsp_settings_v5 = self::wpsp_settings_v5();
        $platformOptions = [
            'facebook'  => WPSCP_FACEBOOK_OPTION_NAME,
            'twitter'   => WPSCP_TWITTER_OPTION_NAME,
            'linkedin'  => WPSCP_LINKEDIN_OPTION_NAME,
            'pinterest' => WPSCP_PINTEREST_OPTION_NAME,
        ];

        $opt_name = isset($platformOptions[$type]) ? $platformOptions[$type] : '';
        if(empty($wpsp_settings_v5->{$opt_name}[$platformKey])) return $access_token;
        $profile  = &$wpsp_settings_v5->{$opt_name}[$platformKey];

        if( isset( $access_token ) ){
            $profile->access_token = $access_token;
            update_option(WPSP_SETTINGS_NAME, json_encode($wpsp_settings_v5));
        }
    }

    /**
     * generate access token from refresh token.
     *
     * @param  mixed $profile
     * @return string
     */
    public static function get_access_token($type, $platformKey, $access_token = null)
    {
        $wpsp_settings_v5 = self::wpsp_settings_v5();
        $token        = [];
        $platformOptions = [
            'facebook'  => WPSCP_FACEBOOK_OPTION_NAME,
            'twitter'   => WPSCP_TWITTER_OPTION_NAME,
            'linkedin'  => WPSCP_LINKEDIN_OPTION_NAME,
            'pinterest' => WPSCP_PINTEREST_OPTION_NAME,
        ];

        $opt_name = isset($platformOptions[$type]) ? $platformOptions[$type] : '';
        if(empty($wpsp_settings_v5->{$opt_name}[$platformKey])) return $access_token;
        $profile  = &$wpsp_settings_v5->{$opt_name}[$platformKey];

        if(isset($profile->expires_in, $profile->rt_expires_in) && $profile->expires_in < time() && $profile->rt_expires_in > time()){
            $refresh_token_url = add_query_arg([
                'type'          => $type,
                'refresh_token' => $profile->refresh_token,
            ], $profile->redirectURI);

            $response = wp_remote_get($refresh_token_url, ['sslverify' => false]);

            if (!is_wp_error($response)) {
                $body                  = wp_remote_retrieve_body($response);
                $token                 = json_decode($body);
                $profile->access_token = $token->access_token;
                $profile->expires_in   = time() + $token->expires_in;
                update_option(WPSP_SETTINGS_NAME, json_encode($wpsp_settings_v5));
            }
        }

        return $profile->access_token;
    }

    /**
     * generate access token from refresh token.
     *
     * @param  mixed $profile
     * @return array
     */
    public static function get_profiles($type)
    {
        $wpsp_settings_v5 = self::wpsp_settings_v5();
        $platformOptions = [
            'facebook'  => WPSCP_FACEBOOK_OPTION_NAME,
            'twitter'   => WPSCP_TWITTER_OPTION_NAME,
            'linkedin'  => WPSCP_LINKEDIN_OPTION_NAME,
            'pinterest' => WPSCP_PINTEREST_OPTION_NAME,
        ];

        $opt_name = isset($platformOptions[$type]) ? $platformOptions[$type] : '';
        if(!empty($wpsp_settings_v5->{$opt_name})){
            return $wpsp_settings_v5->{$opt_name};
        }
        else{
            return [];
        }

        return [];
    }

    /**
     * generate access token from refresh token.
     *
     * @param  mixed $profile
     * @return object
     */
    public static function get_profile($type, $platformKey = null)
    {
        $platformOptions = self::get_profiles($type);

        if(false === $platformKey || null === $platformKey){
            return $platformOptions;
        }
        else{
            if(!empty($platformOptions[$platformKey])){
                return $platformOptions[$platformKey];
            }
        }

        return (object) [];
    }

    /**
     * Check is enable classic editor
     */
    public static function is_enable_classic_editor() {
        $current_screen = get_current_screen();
        if ( is_object($current_screen) && method_exists( $current_screen, 'is_block_editor' ) && $current_screen->is_block_editor() ) {
            return false;
        }
        return true;
    }

    /**
     * Get the selected social profiles of a post.
     *
     * The meta can come back as a string when the row holds a doubly serialized
     * value, which WordPress produces whenever an already serialized string is
     * handed to update_post_meta(). Unserialize once more to recover the real
     * value and fall back to an empty array for anything else.
     *
     * The recovery never instantiates a class. unserialize() runs __wakeup()
     * and __destruct() while it builds the value, so a type check afterwards is
     * too late to stop a crafted payload: the payload has already executed. The
     * rows this recovers are written by outside tools, so the content is not
     * trusted. Only a serialized array is accepted, stdClass is the one class
     * allowed through (it carries no magic methods), and every entry has to
     * look like a profile record to survive.
     */
    public static function get_selected_social_profiles($post_id) {
        $profiles = get_post_meta( $post_id, '_selected_social_profile', true );

        if ( is_string( $profiles ) && 0 === strpos( $profiles, 'a:' ) && is_serialized( $profiles ) ) {
            $profiles = unserialize( $profiles, [ 'allowed_classes' => [ 'stdClass' ] ] );
        }

        if ( ! is_array( $profiles ) ) {
            return [];
        }

        // Every record is returned as an associative array. Both writers store
        // that shape already (Admin::wpsp_format_profile_data() builds arrays,
        // InstantShare re-encodes through json_decode(..., true)), and the
        // consumers read it with array syntax: is_profile_exits() does
        // isset($item['id']), which is a fatal "Cannot use object of type
        // stdClass as array" the moment an object reaches it. Recovering an
        // object and handing it straight on would have turned the crash this
        // helper exists to prevent into a different crash.
        //
        // Keys are preserved: callers map over this array and hand the result
        // back to json_encode(), where reindexing would change the shape.
        $normalised = [];
        foreach ( $profiles as $key => $profile ) {
            $profile = self::to_plain_array( $profile );
            if ( is_array( $profile ) ) {
                $normalised[ $key ] = $profile;
            }
        }

        return $normalised;
    }

    /**
     * Convert stdClass records to arrays, all the way down.
     *
     * Any other object is dropped. Only stdClass survives the recovery
     * unserialize(), so anything else here is a __PHP_Incomplete_Class standing
     * in for a class that was refused, and it carries no readable data.
     *
     * @param  mixed $value
     * @return mixed
     */
    private static function to_plain_array( $value ) {
        if ( $value instanceof \stdClass ) {
            $value = get_object_vars( $value );
        } elseif ( is_object( $value ) ) {
            return null;
        }

        if ( is_array( $value ) ) {
            foreach ( $value as $key => $item ) {
                $value[ $key ] = self::to_plain_array( $item );
            }
        }

        return $value;
    }

    public static function is_profile_exits($ID, $profiles) {
        if (!is_array($profiles)) {
            return false;
        }
        foreach ($profiles as $item) {
            if (isset($item['id']) && $item['id'] === $ID) {
                return $item;
            }
        }
        return false;
    }

    public static function wpsp_curl($url, $parameters, $content_type, $post = true, $headers = [], $ssl = true )
    {
        // No redirects, as the old cURL call did.
        return self::wpsp_http_request($url, $parameters, $content_type, $post, $headers, $ssl, 0);
    }

    public static function wpsp_medium_curl($url, $parameters, $content_type, $post = true, $headers = [], $ssl = true )
    {
        return self::wpsp_http_request($url, $parameters, $content_type, $post, $headers, $ssl, 10);
    }

    /**
     * WordPress HTTP API version of the old cURL helpers, same return shape:
     * ['result' => body or false, 'code' => HTTP code or 0 on failure], plus
     * 'error' (the transport message) when there was no answer.
     */
    private static function wpsp_http_request($url, $parameters, $content_type, $post, $headers, $ssl, $redirects)
    {
        $args = [
            'method'      => $post ? 'POST' : 'GET',
            'timeout'     => 60, // cURL had no limit; the default 5s would cut off media uploads.
            'redirection' => $redirects,
            'httpversion' => '1.1',
            'sslverify'   => (bool) $ssl,
            'headers'     => [],
        ];
        foreach ((array) $headers as $header) {
            $parts = explode(':', $header, 2);
            if (count($parts) === 2 && strcasecmp(trim($parts[0]), 'Content-Type') !== 0) {
                $args['headers'][trim($parts[0])] = trim($parts[1]);
            }
        }
        $args['headers']['Content-Type'] = $content_type;
        if ($post) {
            $args['body'] = $parameters;
        }

        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            // Keep the transport reason (timeout, DNS, SSL) so a failed share can say why.
            return ['result' => false, 'code' => 0, 'error' => $response->get_error_message()];
        }
        return [
            'result' => wp_remote_retrieve_body($response),
            'code'   => (int) wp_remote_retrieve_response_code($response),
        ];
    }

    public static function get_medium_data($url, $headers) {
        $client = new Client();
        try {
            $request = new Request('GET', $url, $headers);
            $response = $client->sendAsync($request)->wait();
            return $response->getBody();
        } catch (RequestException $e) {
            // Handle the exception or log it
            return 'Request failed: ' . $e->getMessage();
        }
    }

    public static function strip_all_html_and_keep_single_breaks($content) {
        $cleaned_content = wp_strip_all_tags($content);
        $cleaned_content = preg_replace('/(\s*\n\s*)+/', "\n", $cleaned_content);
        $cleaned_content = trim($cleaned_content);
        return $cleaned_content;
    }

   /**
     * Retrieves the formatted date and time based on the site’s timezone, adjusting by seconds.
     *
     * @param int    $seconds  The number of seconds to adjust the current time.
     * @param string $format   The format of the date/time to return (e.g., 'Y-m-d H:i:s').
     * 
     * @return string The formatted date and time.
     */
    public static function getDateFromTimezone($seconds, $format = 'Y-m-d H:i:s', $returnTimestamp = false) {
        // Get the site's timezone (either location-based or GMT offset)
        $timezone = wp_timezone_string();  // e.g., 'Asia/Dhaka' or '+06:00'

        // Get the current UTC time
        $current_time = time();

        // Check if the timezone is in location format (e.g., 'Asia/Dhaka')
        if (strpos($timezone, 'GMT') === 0) {
            // GMT offset format, e.g., 'GMT+6', 'GMT-3', or 'GMT0'
            preg_match('/([+-]?\d+)/', $timezone, $matches);
            $gmt_offset = isset($matches[1]) ? (int)$matches[1] : 0;

            // Adjust the time based on the GMT offset and the seconds parameter
            $adjusted_time = $current_time + ($gmt_offset * 3600) + $seconds;
            return date($format, $adjusted_time);  // Return the formatted time
        }

        // If the timezone is a location-based timezone (e.g., 'Asia/Dhaka')
        try {
            $timezone_obj = new \DateTimeZone($timezone);
            $date = new \DateTime("@" . ($current_time + $seconds));  // UTC time + seconds
            $date->setTimezone($timezone_obj);  // Set the timezone to the user’s location

            // Return the formatted date/time
            return $returnTimestamp ? $date->getTimestamp() : $date->format($format);
        } catch (\Exception $e) {
            return 'Invalid timezone format';  // Return an error if the timezone is invalid
        }
    }

     /**
     * Retrieves the meta data.
     *
     * @return array Selected social profiles or an empty array.
     */
    public static function get_featured_image_id_from_request()
    {
        if (defined('REST_REQUEST') && REST_REQUEST) {
            $raw_input = file_get_contents('php://input');
            $decoded_input = json_decode($raw_input, true);

            return $decoded_input['featured_media'];
        }

        return null;
    }

     // Function to clean and render WordPress block content
     public static function format_post_content($post_id, $remove_css = false) {
        // Get the post content
        $content = get_the_content(null, false, $post_id);
        $content = apply_filters('the_content', $content);
        if( $remove_css ) {
            $content = preg_replace('/<style.*?>.*?<\/style>/is', '', $content);
        }
        $content = str_replace(['<br>', '<br />'], "\n", $content);
        $content = str_replace(['</p>', '</div>', '</li>', '</ul>', '</ol>'], "\n", $content);
        $plain_text = strip_tags($content);
        return trim($plain_text);
    }

}

