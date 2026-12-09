<?php

namespace WPSP\API;
use WPSP;
use WPSP\Social\ReconnectHandler;
use WPSP\Social\SocialProfile;
use WPSP\Helper;

class Settings
{
    /**
     * Main Setting Option Name
     *
     * @since 1.0.0
     *
     * @var string
     */
    private $settings_name = null;
    /**
     * Instance of this class.
     *
     * @since    1.0.0
     *
     * @var      object
     */
    protected static $instance = null;

    /**
     * Initialize hooks and option name
     */
    private function __construct()
    {
        $this->settings_name = WPSP_SETTINGS_NAME;
        $this->do_hooks();
    }

    /**
     * Set up WordPress hooks and filters
     *
     * @return void
     */
    public function do_hooks()
    {
        add_action('rest_api_init', array($this, 'register_routes'));
        add_action('rest_api_init', array($this, 'register_social_profile_routes'));
        add_action('rest_api_init', array($this, 'meta_rest_api'));
    }
    public function meta_rest_api() {
        $allow_post_types = \WPSP\Helper::get_all_allowed_post_type();
		$allow_post_types = (!empty($allow_post_types) ? $allow_post_types : array('post'));
        foreach ($allow_post_types as $type) {
            register_post_meta(
                $type,
                '_wpscppro_dont_share_socialmedia',
                [
                    'show_in_rest' => true,
                    'single'       => true,
                    'type'         => 'boolean',
                    'default'      => false,
                    'auth_callback' => function() {
                        return current_user_can( 'edit_posts' );
                    }
                ]
            );
            register_post_meta(
                $type,
                '_wpscppro_custom_social_share_image',
                [
                    'show_in_rest' => true,
                    'single'       => true,
                    'type'         => 'integer',
                    'auth_callback' => function() {
                        return current_user_can( 'edit_posts' );
                    }
                ]
            );

            $social_media_meta_key = ['_facebook_share_type', '_twitter_share_type', '_linkedin_share_type', '_pinterest_share_type', '_instagram_share_type', '_medium_share_type', '_threads_share_type', '_bluesky_share_type', '_mastodon_share_type'];
            foreach (\WPSP\Social\Platforms::slugs() as $extension_slug) {
                $extension_meta_key = '_' . $extension_slug . '_share_type';
                if (!in_array($extension_meta_key, $social_media_meta_key, true)) {
                    $social_media_meta_key[] = $extension_meta_key;
                }
            }
            // Social media meta 
            foreach ($social_media_meta_key as $value) {
                register_post_meta(
                    $type,
                    $value,
                    [
                        'show_in_rest' => true,
                        'single'       => true,
                        'type'         => 'string',
                        'auth_callback' => function() {
                            return current_user_can( 'edit_posts' );
                        }
                    ]
                );
            }

            // Save selected profile for specific page
            register_post_meta(
                $type,
                '_selected_social_profile',
                [
                    'show_in_rest' => [
                        'schema' => [
                            'type'  => 'array',
                            'items' => [
                                'type'       => 'object',
                                'properties' => [
                                    'id'                            => ['type' => ['string','integer']],
                                    'postid'                        => ['type' => 'integer'],
                                    'platform'                      => ['type' => 'string'],
                                    'platformKey'                   => ['type' => 'integer'],
                                    'pinterest_custom_board_name'   => ['type' => 'string'],
                                    'pinterest_custom_section_name' => ['type' => 'string'],
                                    'name'                          => ['type' => 'string'],
                                    'thumbnail_url'                 => ['type' => 'string'],
                                    'type'                          => ['type' => 'string'],
                                    'share_type'                    => ['type' => 'string'],
                                    'pinterest_board_type'          => ['type' => 'string'],
                                    'nonce'                         => ['type' => 'string'],
                                ],
                            ],
                        ],
                    ],
                    'single'       => true,
                    'type'         => 'array',
                    'auth_callback' => function() {
                        return current_user_can( 'edit_posts' );
                    }
                ]
            );


        }

    }




    public function register_social_profile_routes()
    {
        $namespace = WPSP_PLUGIN_SLUG . '/v1';
        // Get option data
        register_rest_route($namespace, 'get-option-data', array(
            'methods' => 'GET',
            'callback'   => array($this, 'wpsp_get_options_data'),
            'permission_callback' => function() {
                return current_user_can( 'edit_posts' );
            }
        ));

        // Instant share on social media
        register_rest_route($namespace,'instant-social-share',array(
            'methods' => 'GET',
            'callback'   => array($this, 'wpsp_instant_social_share'),
            'permission_callback' => function() {
                return current_user_can( 'edit_posts' );
            }
        ));



        register_rest_route($namespace,'get-categories',array(
            'methods' => 'GET',
            'callback'   => array($this, 'wpsp_get_categories'),
            'permission_callback' => function() {
                return current_user_can( 'edit_posts' );
            }
        ));
        register_rest_route($namespace,'update-refresh-token',array(
            'methods' => 'POST',
            'callback'   => array($this, 'wpsp_update_refresh_token'),
            'permission_callback' => array($this, 'can_manage_social_profiles')
        ));
        register_rest_route($namespace,'complete-reconnect',array(
            'methods' => 'POST',
            'callback'   => array($this, 'wpsp_complete_reconnect'),
            'permission_callback' => array($this, 'can_manage_social_profiles')
        ));
    }

    /**
     * Both authorization checks for the social profile routes.
     *
     * Helper::is_user_allow() is a role check, not an authentication check, so
     * failing it means the user is signed in but not permitted: that is 403.
     * Only the signed-out case is 401, which is what
     * rest_authorization_required_code() picks for the capability check.
     *
     * @return true|\WP_Error
     */
    public function can_manage_social_profiles() {
        if ( ! current_user_can( 'edit_posts' ) ) {
            return new \WP_Error(
                'rest_forbidden',
                __('You are not allowed to do this.', 'wp-scheduled-posts'),
                array('status' => rest_authorization_required_code())
            );
        }

        if ( ! Helper::is_user_allow() ) {
            return new \WP_Error(
                'rest_forbidden',
                __('You are not allowed to manage social profiles.', 'wp-scheduled-posts'),
                array('status' => 403)
            );
        }

        return true;
    }


    public function wpsp_update_refresh_token(\WP_REST_Request $request) {
        $platform = $request->get_param('platform');
        $item     = $request->get_param('item');
        $response = ReconnectHandler::handleProfileReconnect($platform, $item);

        // An empty response means no handler claimed the platform.
        if ( empty($response) ) {
            return new \WP_Error(
                'reconnect_unsupported_platform',
                __('This platform cannot be reconnected.', 'wp-scheduled-posts'),
                array('status' => 400)
            );
        }

        // A failed reconnect has to reach the client as an error status.
        // Wrapping it in rest_ensure_response() answered 200, so apiFetch()
        // resolved and the UI reported a failure as a success.
        if ( empty($response['success']) ) {
            return new \WP_Error(
                ! empty($response['code']) ? $response['code'] : 'reconnect_failed',
                ! empty($response['message'])
                    ? $response['message']
                    : __('Could not reconnect this profile.', 'wp-scheduled-posts'),
                array('status' => ! empty($response['status']) ? (int) $response['status'] : 400)
            );
        }

        return rest_ensure_response($response);
    }

    /**
     * Finish a reconnect that had to go through the provider's consent screen,
     * so the editor never has to leave the settings screen to complete it.
     */
    public function wpsp_complete_reconnect(\WP_REST_Request $request) {
        $result = ReconnectHandler::complete_reconnect(
            $request->get_param('platform'),
            $request->get_param('id'),
            $request->get_param('payload')
        );

        // A failure has to arrive as one. Answering 200 with success => false
        // left every caller that only reads the status believing the profile
        // had been reconnected.
        if ( empty($result['success']) ) {
            return new \WP_Error(
                ! empty($result['code']) ? $result['code'] : 'reconnect_failed',
                ! empty($result['message'])
                    ? $result['message']
                    : __('Reconnect could not be completed.', 'wp-scheduled-posts'),
                array('status' => ! empty($result['status']) ? (int) $result['status'] : 400)
            );
        }

        return rest_ensure_response($result);
    }

    public function wpsp_get_categories(\WP_REST_Request $request)
    {
        $limit      = $request->get_param('limit') ?: 10;
        $page       = $request->get_param('page') ?: 1;
        $categories = $this->get_options_with_pagination($limit, $page);
        return rest_ensure_response($categories);
    }

   /**
     * Get categories with pagination.
     *
     * @param int $limit Number of items per page.
     * @param int $page  Current page number.
     *
     * @return array List of categories with the desired format.
     */
    function get_options_with_pagination($limit, $page)
    {
        $allowed_post_types = \WPSP\Helper::get_all_allowed_post_type(); // Fetch allowed post types
        $result = ['result' => []];
        $offset = ($page - 1) * $limit;

        foreach ($allowed_post_types as $post_type) {
            $taxonomies = get_object_taxonomies($post_type); // Get taxonomies for each post type

            foreach ($taxonomies as $taxonomy) {
                $args = [
                    'taxonomy'   => $taxonomy,
                    'hide_empty' => false, // Include terms without posts
                    'number'     => $limit,
                    'offset'     => $offset,
                ];

                $terms = get_terms($args);

                if (!is_wp_error($terms)) {
                    foreach ($terms as $term) {
                        $result['result'][] = [
                            'term_id'  => $term->term_id,
                            'label'    => $term->name,
                            'slug'     => $term->slug,
                            'taxonomy' => $term->taxonomy,
                            'postType' => $post_type,
                            'value'    => $post_type . '.' . $term->taxonomy . '.' . $term->slug
                        ];
                    }
                }
            }
        }
        return $result['result']; // Returning the 'result' key
    }

    // Instant social share
    public function wpsp_instant_social_share( $data )
    {
        do_action('wpsp_instant_social_single_profile_share', $data->get_params());
    }





    public function wpsp_get_options_data( $request ) {
        if ( !Helper::is_user_allow() ) {
            return new \WP_Error('unauthorized', 'Unauthorized', array('status' => 401));
        }
        
        $option_value = get_option('wpsp_settings_v5');
        if ($option_value !== false) {
            $option_value = json_decode($option_value, true);
            // Check and process `linkedin_profile_list` if it exists
            if (isset($option_value['linkedin_profile_list']) && is_array($option_value['linkedin_profile_list'])) {
                $option_value['linkedin_profile_list'] = array_map(function($profile) {
                    if (isset($profile['__id']) && isset($profile['id'])) {
                        $profile['id'] = $profile['__id'];
                        unset($profile['__id']);
                    }
                    if (!isset($profile['thumbnail_url']) || $profile['thumbnail_url'] === null) {
                        $profile['thumbnail_url'] = '';
                    }
                    return $profile;
                }, $option_value['linkedin_profile_list']);
            }

            // set default thumanil url 
            $social_media_lists = [
                'facebook_profile_list',
                'twitter_profile_list',
                'instagram_profile_list',
                'pinterest_profile_list',
                'threads_profile_list',
                'medium_profile_list',
            ];
            
            foreach ($social_media_lists as $list_key) {
                if (isset($option_value[$list_key]) && is_array($option_value[$list_key])) {
                    $option_value[$list_key] = array_map(function($profile) {
                        // Set default value for thumbnail_url if null
                        if (!isset($profile['thumbnail_url']) || $profile['thumbnail_url'] === null) {
                            $profile['thumbnail_url'] = '';
                        }
                        if (!isset($profile['name']) || $profile['name'] === null) {
                            $profile['name'] = '';
                        }
                        return $profile;
                    }, $option_value[$list_key]);
                }
            }
            $option_value = json_encode( self::public_option_data( (array) $option_value ) );
            return rest_ensure_response($option_value);
        } else {
            return new \WP_Error('option_not_found', 'Option not found', array('status' => 404));
        }
    }

    /**
     * Keep only what the post panel and template modal read, without secrets.
     *
     * @param array $settings Decoded wpsp_settings_v5.
     * @return array
     */
    public static function public_option_data( array $settings ) {
        $keys = array(
            'facebook_profile_list',
            'twitter_profile_list',
            'linkedin_profile_list',
            'pinterest_profile_list',
            'instagram_profile_list',
            'medium_profile_list',
            'threads_profile_list',
            'google_business_profile_list',
            'bluesky_profile_list',
            'mastodon_profile_list',
            // Pro 5.0.4-5.2.5 reads this in the block editor.
            'post_republish_unpublish',
        );
        $public = array_intersect_key( $settings, array_flip( $keys ) );
        foreach ( $public as $key => $value ) {
            if ( is_array( $value ) ) {
                $public[ $key ] = self::without_secrets( $value );
            }
        }
        return $public;
    }

    /**
     * Drop token, secret, password and app/client id fields at any depth.
     *
     * @param array|object $data Settings fragment; objects come back as copies.
     * @return array|object
     */
    public static function without_secrets( $data ) {
        $is_object = is_object( $data );
        $data      = (array) $data;
        foreach ( $data as $key => $value ) {
            if ( is_string( $key ) && preg_match( '/token|secret|password|api_?key|^(app|client)_id$/i', $key ) ) {
                unset( $data[ $key ] );
            } elseif ( is_array( $value ) || is_object( $value ) ) {
                $data[ $key ] = self::without_secrets( $value );
            }
        }
        return $is_object ? (object) $data : $data;
    }


    /**
     * Return an instance of this class.
     *
     * @since     0.8.1
     *
     * @return    object    A single instance of this class.
     */
    public static function get_instance()
    {

        // If the single instance hasn't been set, set it now.
        if (null == self::$instance) {
            self::$instance = new self;
        }

        return self::$instance;
    }


    /**
     * Register the routes for the objects of the controller.
     */
    public function register_routes()
    {
        $namespace = WPSP_PLUGIN_SLUG . '/v1';
        $endpoint = apply_filters('wpsp_rest_endpoint', '/settings/');

        register_rest_route($namespace, $endpoint, array(
            array(
                'methods'               => \WP_REST_Server::READABLE,
                'callback'              => array($this, 'get_value'),
                'permission_callback'   => array($this, 'wpsp_permissions_check'),
                'args'                  => array(),
            ),
        ));

        register_rest_route($namespace, $endpoint, array(
            array(
                'methods'               => \WP_REST_Server::CREATABLE,
                'callback'              => array($this, 'update_value'),
                'permission_callback'   => array($this, 'wpsp_permissions_check'),
                'args'                  => array(),
            ),
        ));

        register_rest_route($namespace, $endpoint, array(
            array(
                'methods'               => \WP_REST_Server::EDITABLE,
                'callback'              => array($this, 'update_value'),
                'permission_callback'   => array($this, 'wpsp_permissions_check'),
                'args'                  => array(),
            ),
        ));

        register_rest_route($namespace, $endpoint, array(
            array(
                'methods'               => \WP_REST_Server::DELETABLE,
                'callback'              => array($this, 'delete_value'),
                'permission_callback'   => array($this, 'wpsp_permissions_check'),
                'args'                  => array(),
            ),
        ));

        register_rest_route($namespace, 'fetch_pinterest_section', array(
            array(
                'methods'               => \WP_REST_Server::EDITABLE,
                'callback'              => array($this, 'fetch_pinterest_section'),
                'permission_callback'   => array($this, 'wpsp_permissions_check'),
                'args'                  => array(),
            ),
        ));

        register_rest_route( $namespace, '/save-profile', array(
            'methods'             => 'POST',
            'callback'            => [$this, 'save_profile'],
            'permission_callback' => [$this, 'wpsp_permissions_check'],
        ));

        register_rest_route($namespace, 'fetch_pinterest_section', array(
            array(
                'methods'               => \WP_REST_Server::EDITABLE,
                'callback'              => array($this, 'fetch_pinterest_section'),
                'permission_callback'   => array($this, 'wpsp_permissions_check'),
                'args'                  => array(),
            ),
        ));

    }


    public function save_profile($request)
    {
        $platform        = $request->get_param('platform');
        $profiles        = $request->get_param('profiles');
        foreach ($profiles as $profile) {
            do_action("wpsp_profile_reconnect_{$platform}", [ 'id' => $profile ] );
        }
        
    }


    /**
     * Fetch pinterest section
     *
     * @param $data
    */
    public function fetch_pinterest_section($data)
    {
       do_action('social_profile_fetch_pinterest_section', $data->get_params());
    }

    /**
     * Get wpsp
     *
     * @param WP_REST_Request $request Full data about the request.
     * @return WP_Error|WP_REST_Request
     */
    public function get_value($request)
    {
        $wpsp_option = get_option($this->settings_name);
        // Don't return false if there is no option
        if (!$wpsp_option) {
            return new \WP_REST_Response(array(
                'success' => true,
                'value' => ''
            ), 200);
        }

        // The settings form never reads this route back, so credentials stay on the server.
        $decoded = json_decode($wpsp_option, true);
        if (is_array($decoded)) {
            $wpsp_option = wp_json_encode(self::without_secrets($decoded));
        }

        return new \WP_REST_Response(array(
            'success' => true,
            'value'   => $wpsp_option,
        ), 200);
    }

    /**
     * Create OR Update wpsp
     *
     * @param \WP_REST_Request $request Full data about the request.
     * @return \WP_Error|\WP_REST_Request
     */
    public function update_value($request)
    {
        // The form sends only what changed; the rest may have been written since the page loaded.
        $incoming = $request->get_json_params();
        $incoming = is_array($incoming) ? $incoming : $request->get_body_params();
        $stored   = json_decode((string) get_option($this->settings_name, '{}'), true);
        $stored   = is_array($stored) ? $stored : [];
        $settings = self::merge_settings($stored, self::limit_profile_lists($stored, (array) $incoming));
        $arr = ['allow_post_types', 'allow_categories', 'allow_user_by_role'];
        $settingObject = WPSP_Start()->getAdmin()->load_settings();

        $settings_arr = $settingObject->get_settings_array();
        $defaults = $settingObject->get_field_names($settings_arr['tabs']);

        foreach($arr as $key){
            if(!empty($defaults[$key]) && empty($settings[$key])){
                $settings[$key] = $defaults[$key];
            }
        }

        $settings = apply_filters('wpsp_settings_before_save', $settings);
        $updated  = update_option($this->settings_name, json_encode($settings));

        return new \WP_REST_Response(array(
            'success'   => $updated,
            'value'     => $request->get_params()
        ), 200);
    }

    /**
     * Hold each network to one active profile unless an add-on allows more; saved active profiles stay as they are.
     *
     * @param array $stored   Saved wpsp_settings_v5.
     * @param array $incoming Fields the settings form sent.
     * @return array The incoming fields, limited.
     */
    public static function limit_profile_lists(array $stored, array $incoming) {
        foreach ($incoming as $key => $list) {
            if (!is_array($list) || !preg_match('/^([a-z0-9_]+)_profile_list$/', (string) $key, $match)) {
                continue;
            }
            $saved_list = isset($stored[$key]) && is_array($stored[$key]) ? $stored[$key] : [];
            /** This filter is documented in includes/Helper.php */
            if (apply_filters('wpsp_social_can_add_profile', false, $match[1], $saved_list)) {
                continue;
            }
            $was_on = [];
            foreach ($saved_list as $profile) {
                if (is_array($profile) && isset($profile['id']) && is_scalar($profile['id'])) {
                    $was_on[(string) $profile['id']] = self::is_on(isset($profile['status']) ? $profile['status'] : false);
                }
            }
            $kept = 0;
            $on   = 0;
            foreach ($list as $profile) {
                $id = is_array($profile) && isset($profile['id']) && is_scalar($profile['id']) ? (string) $profile['id'] : null;
                if (null !== $id && isset($was_on[$id])) {
                    $kept++;
                    $on += ($was_on[$id] && self::is_on(isset($profile['status']) ? $profile['status'] : false)) ? 1 : 0;
                }
            }
            $added   = 0;
            $limited = [];
            foreach ($list as $i => $profile) {
                $id    = is_array($profile) && isset($profile['id']) && is_scalar($profile['id']) ? (string) $profile['id'] : null;
                $known = null !== $id && isset($was_on[$id]);
                if (!$known) {
                    // A new profile only joins an empty network, and only one at a time.
                    if ($kept > 0 || $added > 0) {
                        continue;
                    }
                    $added++;
                }
                $turned_on = is_array($profile) && self::is_on(isset($profile['status']) ? $profile['status'] : false)
                    && !($known && $was_on[$id]);
                if ($turned_on) {
                    if ($on > 0) {
                        $profile['status'] = false;
                    } else {
                        $on++;
                    }
                }
                $limited[$i] = $profile;
            }
            $incoming[$key] = array_values($limited);
        }
        return $incoming;
    }

    /**
     * Whether a stored or submitted profile status means on.
     *
     * @param mixed $status
     * @return bool
     */
    private static function is_on($status) {
        return true === $status || 1 === $status || '1' === $status || 'true' === $status;
    }

    /**
     * Merge the form's fields into the stored settings; existing profiles keep their stored credentials.
     *
     * @param array $stored   Saved wpsp_settings_v5.
     * @param array $incoming Fields the settings form sent.
     * @return array
     */
    public static function merge_settings(array $stored, array $incoming) {
        foreach ($incoming as $key => $list) {
            if (!is_array($list) || !preg_match('/_profile_list$/', $key) || empty($stored[$key]) || !is_array($stored[$key])) {
                continue;
            }
            $saved = [];
            foreach ($stored[$key] as $profile) {
                if (is_array($profile) && isset($profile['id'])) {
                    $saved[(string) $profile['id']] = $profile;
                }
            }
            foreach ($list as $i => $profile) {
                if (!is_array($profile) || !isset($profile['id'], $saved[(string) $profile['id']])) {
                    continue;
                }
                // A token the form got from a fresh authorisation in this tab (the
                // LinkedIn add-page flow updates the person profile) expires later
                // than the stored one, so it wins. A stale tab's copy never does.
                if (self::has_newer_credentials($profile, $saved[(string) $profile['id']])) {
                    continue;
                }
                $list[$i] = array_merge(
                    array_diff_key($profile, self::credentials($profile)),
                    self::credentials($saved[(string) $profile['id']])
                );
            }
            $incoming[$key] = $list;
        }
        return array_merge($stored, $incoming);
    }

    /**
     * Whether the form's copy of a profile carries credentials newer than the stored ones.
     *
     * Only compares absolute expiry timestamps: some platforms store expires_in as a
     * duration, which says nothing about which copy is newer, so those keep the stored
     * credentials.
     *
     * @param array $incoming Profile from the form.
     * @param array $stored   Same profile as saved.
     * @return bool
     */
    private static function has_newer_credentials(array $incoming, array $stored) {
        $absolute = 1000000000; // 2001-09-09: anything smaller is a duration, not a timestamp.
        if (!isset($incoming['expires_in'], $stored['expires_in'])
            || !is_numeric($incoming['expires_in']) || !is_numeric($stored['expires_in'])) {
            return false;
        }
        $incoming_expiry = (int) $incoming['expires_in'];
        $stored_expiry   = (int) $stored['expires_in'];
        return $incoming_expiry >= $absolute && $stored_expiry >= $absolute && $incoming_expiry > $stored_expiry;
    }

    /**
     * A profile's credential fields, which only the connect, reconnect and renewal code write.
     *
     * @param array $profile Profile from a *_profile_list.
     * @return array
     */
    private static function credentials(array $profile) {
        return array_filter($profile, function ($field) {
            return (bool) preg_match('/token|secret|password|expires|^(app|client)_id$|^(auth|renewal_failed|needs_auth)$/i', (string) $field);
        }, ARRAY_FILTER_USE_KEY);
    }

    /**
     * Delete wpsp
     *
     * @param WP_REST_Request $request Full data about the request.
     * @return WP_Error|WP_REST_Request
     */
    public function delete_value($request)
    {
        $deleted = delete_option($this->settings_name);

        return new \WP_REST_Response(array(
            'success'   => $deleted,
            'value'     => ''
        ), 200);
    }

    /**
     * Check if a given request has access to update a setting
     *
     * @param WP_REST_Request $request Full data about the request.
     * @return WP_Error|bool
     */
    public function wpsp_permissions_check($request)
    {
        return current_user_can('manage_options');
    }

}
