<?php

namespace WPSP\API;
use WPSP\Helper;

/**
 * Custom Social Templates API Handler
 * 
 * Handles all custom social template related functionality including:
 * - REST API endpoints for CRUD operations
 * - Meta field registration
 * - Template validation
 * - Scheduling functionality
 * 
 * @since 2.6.0
 */
class CustomSocialTemplates
{
    /**
     * Instance of this class.
     *
     * @since    2.6.0
     *
     * @var      object
     */
    protected static $instance = null;

    /**
     * Cron hook that performs a scheduled social share.
     */
    const SHARE_EVENT_HOOK = 'wpsp_custom_social_template';

    /**
     * Set on a post once its scheduled social share has actually gone out, so the
     * post reaching its own publication time does not share it a second time.
     */
    const SHARED_MARKER_META = '_wpsp_social_template_shared';

    /**
     * Initialize hooks
     */
    private function __construct()
    {
        $this->do_hooks();
    }

    /**
     * Set up WordPress hooks and filters
     *
     * @return void
     */
    public function do_hooks()
    {
        add_action('rest_api_init', array($this, 'register_custom_template_routes'));
        add_action('rest_api_init', array($this, 'register_custom_template_meta'));
        add_action('wp_insert_post', array($this, 'initialize_custom_templates_meta'), 10, 2);

        // Dynamic scheduling hooks
        // add_action('transition_post_status', array($this, 'handle_post_status_change'), 10, 3);
        add_action('post_updated', array($this, 'handle_post_update'), 10, 3);
        add_action('wpsp_custom_social_template', array($this, 'handle_social_scheduling_published'), 99, 1);
    }

    /**
     * Register custom template related meta fields
     */
    public function register_custom_template_meta()
    {
        $allow_post_types = Helper::get_all_allowed_post_type();
        $allow_post_types = (!empty($allow_post_types) ? $allow_post_types : array('post'));
        
        foreach ($allow_post_types as $type) {
            // Register enable/disable meta for Add Social Template
            register_post_meta(
                $type,
                '_wpsp_enable_custom_social_template',
                [
                    'show_in_rest' => true,
                    'single' => true,
                    'type' => 'boolean',
                    'default' => false,
                    'auth_callback' => function() {
                        return current_user_can( 'edit_posts' );
                    }
                ]
            );
            
            // Social scheduling data
            register_post_meta(
                $type,
                '_wpsp_social_scheduling',
                [
                    'show_in_rest' => [
                        'schema' => [
                            'type' => 'object',
                            'properties' => [
                                'enabled' => ['type' => 'boolean'],
                                'datetime' => ['type' => ['string', 'null'], 'format' => 'date-time'],
                                'platforms' => ['type' => 'array', 'items' => ['type' => 'string']],
                                'status' => ['type' => 'string'],
                                'dateOption' => ['type' => 'string'],
                                'timeOption' => ['type' => 'string'],
                                'customDays' => ['type' => 'string'],
                                'customHours' => ['type' => 'string'],
                                'customDate' => ['type' => 'string'],
                                'customTime' => ['type' => 'string'],
                                'schedulingType' => ['type' => 'string'],
                            ],
                        ]
                    ],
                    'single' => true,
                    'type' => 'object',
                    // dateOption/timeOption are intentionally left blank: the
                    // sensible default differs for a published post ("today"/"now")
                    // and one that is still scheduled ("same day"/"same time as
                    // publication"). normalize_scheduling_data() fills in the right
                    // pair from the post status. Hard-coding the published-post
                    // values here made a scheduled post inherit "today"/"now" and
                    // share the moment its caption was saved.
                    'default' => [
                        'enabled' => false,
                        'datetime' => null,
                        'platforms' => [],
                        'status' => 'template_only',
                        'dateOption' => '',
                        'timeOption' => '',
                        'customDays' => '',
                        'customHours' => '',
                        'customDate' => '',
                        'customTime' => '',
                        'schedulingType' => ''
                    ],
                    'auth_callback' => function() {
                        return current_user_can( 'edit_posts' );
                    }
                ]
            );

            register_post_meta( $type, '_wpsp_active_default_template', [
                'type'         => 'boolean',
                'single'       => true,
                'show_in_rest' => true,
                'default'      => true,
                'auth_callback' => function() {
                    return current_user_can( 'edit_posts' );
                },
            ] );
        }
    }

    /**
     * Initialize custom templates meta field for new posts
     *
     * @param int $post_id
     * @param WP_Post $post
     */
    public function initialize_custom_templates_meta($post_id, $post) {
        // Only initialize for allowed post types
        $allow_post_types = Helper::get_all_allowed_post_type();
        $allow_post_types = (!empty($allow_post_types) ? $allow_post_types : array('post'));

        if (!in_array($post->post_type, $allow_post_types)) {
            return;
        }

        // Check if meta already exists
        $existing_meta = get_post_meta($post_id, '_wpsp_custom_templates', true);
        if (!empty($existing_meta)) {
            return;
        }

        // Initialize with default structure
        $default_templates = array(
            'facebook' => ['template' => '', 'profiles' => [], 'is_global' => false],
            'twitter' => ['template' => '', 'profiles' => [], 'is_global' => false],
            'linkedin' => ['template' => '', 'profiles' => [], 'is_global' => false],
            'pinterest' => ['template' => '', 'profiles' => [], 'is_global' => false],
            'instagram' => ['template' => '', 'profiles' => [], 'is_global' => false],
            'medium' => ['template' => '', 'profiles' => [], 'is_global' => false],
            'threads' => ['template' => '', 'profiles' => [], 'is_global' => false],
            'bluesky' => ['template' => '', 'profiles' => [], 'is_global' => false],
            'mastodon' => ['template' => '', 'profiles' => [], 'is_global' => false]
        );

        foreach (\WPSP\Social\Platforms::slugs() as $extension_slug) {
            if (!isset($default_templates[$extension_slug])) {
                $default_templates[$extension_slug] = ['template' => '', 'profiles' => [], 'is_global' => false];
            }
        }

        update_post_meta($post_id, '_wpsp_custom_templates', $default_templates);
    }

    /**
     * Handle post status changes for dynamic scheduling
     *
     * @param string $new_status
     * @param string $old_status
     * @param WP_Post $post
     */
    public function handle_post_status_change($new_status, $old_status, $post) {
        // @todo 
    }

    /**
     * Handle post updates for dynamic scheduling
     *
     * @param int $post_id
     * @param WP_Post $post_after
     * @param WP_Post $post_before
     */
    public function handle_post_update($post_id, $post_after, $post_before) {
        // Only process allowed post types
        $allow_post_types = Helper::get_all_allowed_post_type();
        if (!in_array($post_after->post_type, $allow_post_types)) {
            return;
        }

        // Get scheduling data
        $scheduling_data = get_post_meta($post_id, '_wpsp_social_scheduling', true);
        if ( $post_after->post_status === 'future' && $post_before->post_date !== $post_after->post_date ) {
            // The post moved to a new publication time, so any share that already
            // went out no longer corresponds to this schedule.
            delete_post_meta($post_id, self::SHARED_MARKER_META);
            $this->handle_scheduled_post_scheduling($post_id, $scheduling_data, $post_after);
        }
    }

    /**
     * Reset social scheduling after cron event executed
     *
     * @param int $post_id
     */
    public function handle_social_scheduling_published($post_id) {
        if (empty($post_id) || !get_post($post_id)) {
            return;
        }

        // The share platforms only share a published post. When the share time
        // passes while the post is a draft, or is still scheduled, nothing went
        // out, so neither the marker nor the disarm below may be applied. The
        // marker would make Social::dispatch_auto_share() refuse the post when it
        // is published, and it would never be shared.
        if ('publish' !== get_post_status($post_id)) {
            return;
        }

        // Another share event for this post is still queued, so Social::publish_future_post()
        // deliberately skipped this run and left the sharing to that event. Nothing went out
        // here, so neither the marker nor the disarm below may be applied — writing the
        // marker anyway would make the remaining event bail on its own guard and the post
        // would never be shared at all. Sites carrying duplicate events queued by builds
        // before 5.3.3 hit exactly this.
        if (wp_next_scheduled(self::SHARE_EVENT_HOOK, array((int) $post_id))) {
            return;
        }

        // Record that the scheduled share for this post has now gone out. Without
        // this, a share that ran before the post's own publication time would be
        // followed by a second share when the post published.
        update_post_meta($post_id, self::SHARED_MARKER_META, time());

        $scheduling_data = get_post_meta($post_id, '_wpsp_social_scheduling', true);
        if (empty($scheduling_data) || !is_array($scheduling_data)) {
            return;
        }

        // The one-off schedule has been consumed. Disarm it so the post cannot be
        // shared again by simply re-saving its caption.
        $scheduling_data['enabled']    = false;
        $scheduling_data['status']     = 'template_only';
        $scheduling_data['customTime'] = '';
        $scheduling_data['datetime']   = null;
        $default_scheduling = $this->normalize_scheduling_data($scheduling_data, get_post_status($post_id));
        update_post_meta($post_id, '_wpsp_social_scheduling', $default_scheduling);
    }

    /**
     * Remove any pending scheduled social share for a post.
     *
     * @param int $post_id
     * @return void
     */
    private function unschedule_social_share($post_id) {
        $args = array((int) $post_id);
        while ($timestamp = wp_next_scheduled(self::SHARE_EVENT_HOOK, $args)) {
            wp_unschedule_event($timestamp, self::SHARE_EVENT_HOOK, $args);
        }
    }


    /**
     * Register custom template REST API routes
     */
    public function register_custom_template_routes()
    {
        $namespace = WPSP_PLUGIN_SLUG . '/v1';

        // Get custom templates
        register_rest_route($namespace, 'custom-templates/(?P<post_id>\d+)', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_custom_templates'),
            'permission_callback' => function() {
                return current_user_can( 'edit_posts' );
            },
            'args' => array(
                'post_id' => array(
                    'required' => true,
                    'validate_callback' => function($param, $request, $key) {
                        return is_numeric($param);
                    }
                ),
            ),
        ));

        // Save custom template (supports both single platform and batch operations)
        register_rest_route($namespace, 'custom-templates/(?P<post_id>\d+)', array(
            'methods' => 'POST',
            'callback' => array($this, 'save_custom_template'),
            'permission_callback' => function() {
                return current_user_can( 'edit_posts' );
            },
            'args' => array(
                'post_id' => array(
                    'required' => true,
                    'validate_callback' => function($param, $request, $key) {
                        return is_numeric($param);
                    }
                ),
                // For backward compatibility - single platform mode
                'platform' => array(
                    'required' => false,
                    'validate_callback' => function($param, $request, $key) {
                        return in_array($param, $this->valid_platforms());
                    }
                ),
                'template' => array(
                    'required' => false,
                ),
                'is_global' => array(
                    'required' => false,
                    'default' => false,
                ),
            ),
        ));

        // Delete custom template
        register_rest_route($namespace, 'custom-templates/(?P<post_id>\d+)', array(
            'methods' => 'DELETE',
            'callback' => array($this, 'delete_custom_template'),
            'permission_callback' => function() {
                return current_user_can( 'edit_posts' );
            },
            'args' => array(
                'post_id' => array(
                    'required' => true,
                    'validate_callback' => function($param, $request, $key) {
                        return is_numeric($param);
                    }
                ),
                'platform' => array(
                    'required' => true,
                    'validate_callback' => function($param, $request, $key) {
                        return in_array($param, $this->valid_platforms());
                    }
                ),
            ),
        ));


        // Save social settings (Disable social share, custom banner)
        register_rest_route($namespace, 'social-settings/(?P<post_id>\d+)', array(
            'methods' => 'POST',
            'callback' => array($this, 'save_social_settings'),
            'permission_callback' => function() {
                return current_user_can( 'edit_posts' );
            },
            'args' => array(
                'post_id' => array(
                    'required' => true,
                    'validate_callback' => function($param, $request, $key) {
                        return is_numeric($param);
                    }
                ),
                'disable_social_share' => array(
                    'required' => false,
                    'type' => 'boolean'
                ),
                'social_banner_id' => array(
                    'required' => false,
                    'type' => ['integer', 'string', 'null']
                ),
            ),
        ));

    }

    /**
     * Get custom templates for a post
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function get_custom_templates( $request ) {
        $post_id = $request->get_param('post_id');
        // Verify post exists and user can edit it
        if (!get_post($post_id) || !current_user_can('edit_post', $post_id)) {
            return new \WP_REST_Response(array(
                'success' => false,
                'message' => __('Post not found or insufficient permissions.', 'wp-scheduled-posts')
            ), 403);
        }

        // Get templates
        $templates = $this->get_simple_templates($post_id);
        $saved_scheduling = get_post_meta($post_id, '_wpsp_social_scheduling', true);
        $scheduling = $this->normalize_scheduling_data($saved_scheduling, get_post_status($post_id));
        $templates['scheduling'] = $scheduling;

        return new \WP_REST_Response(array(
            'success' => true,
            'data' => $templates
        ), 200);
    }

    /**
     * Save custom template for a post-profile combination (supports batch processing)
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function save_custom_template( $request ) {
        // Get request params
        $post_id = $request->get_param('post_id');
        $scheduling_data = $request->get_param('scheduling');

        // Check if this is batch mode (multiple platforms) or single platform mode
        $platforms_data = $request->get_param('platforms');
        $single_platform = $request->get_param('platform');

        // Verify post exists and user can edit it
        if (!get_post($post_id) || !current_user_can('edit_post', $post_id)) {
            return new \WP_REST_Response(array(
                'success' => false,
                'message' => __('Post not found or insufficient permissions.', 'wp-scheduled-posts')
            ), 403);
        }

        // Get existing templates
        $templates = $this->get_simple_templates($post_id);
        $validation_errors = [];
        $updated_platforms = [];

        if (!empty($platforms_data) && is_array($platforms_data)) {
            // Batch mode - process multiple platforms
            foreach ($platforms_data as $platform_data) {
                $result = $this->process_single_platform_data($platform_data, $templates, $validation_errors);
                if ($result['success']) {
                    $updated_platforms[] = $result['platform'];
                }
            }
        } elseif (!empty($single_platform)) {
            // Single platform mode (backward compatibility)
            $platform_data = [
                'platform' => $single_platform,
                'template' => $request->get_param('template'),
                'profiles' => $request->get_param('profiles'),
                'is_global' => $request->get_param('is_global')
            ];

            $result = $this->process_single_platform_data($platform_data, $templates, $validation_errors);
            if ($result['success']) {
                $updated_platforms[] = $result['platform'];
            }
        } else {
            return new \WP_REST_Response(array(
                'success' => false,
                'message' => __('No platform data provided. Use either "platform" for single mode or "platforms" for batch mode.', 'wp-scheduled-posts')
            ), 400);
        }

        // If there were validation errors, return them
        if (!empty($validation_errors)) {
            return new \WP_REST_Response(array(
                'success' => false,
                'message' => __('Validation errors occurred.', 'wp-scheduled-posts'),
                'errors' => $validation_errors
            ), 400);
        }

        // Update custom templates post meta
        $template_updated = update_post_meta($post_id, '_wpsp_custom_templates', $templates);
        // global default template.
        update_post_meta($post_id, '_wpsp_enable_custom_social_template', $this->has_any_custom_template($templates));

        // Handle scheduling data
        $scheduling_updated = false;
        if (is_array($scheduling_data)) {
            $normalized_scheduling_data = $this->normalize_scheduling_data($scheduling_data, get_post_status($post_id));
            $scheduling_updated = update_post_meta($post_id, '_wpsp_social_scheduling', $normalized_scheduling_data);
            $template_updated = true;
            // Only queue a share event when the author actually switched scheduling
            // on. Saving a caption on its own must never plant a share: the caption
            // has to be saved before "Share Now" is even clickable, so scheduling
            // here meant every manual share was followed by a duplicate hours later.
            if (!empty($normalized_scheduling_data['enabled'])) {
                // get status of post from request
                if (get_post_status($post_id) === 'publish') {
                    $this->handle_published_post_scheduling($post_id, $normalized_scheduling_data);
                } elseif ( get_post_status($post_id)  === 'future') {
                    // For scheduled posts, calculate the social media timing based on the post's scheduled publication date
                    $this->handle_scheduled_post_scheduling($post_id, $normalized_scheduling_data);
                }
            } else {
                $this->unschedule_social_share($post_id);
            }
            $scheduling_data = $normalized_scheduling_data;
        }

        if ($template_updated !== false || $scheduling_updated !== false) {
            $message = count($updated_platforms) > 1
                /* translators: %d: Number of social platforms the template and scheduling were saved for */
                ? sprintf(__('Templates and scheduling saved successfully for %d platforms.', 'wp-scheduled-posts'), count($updated_platforms))
                : __('Template and scheduling saved successfully.', 'wp-scheduled-posts');

            return new \WP_REST_Response(array(
                'success' => true,
                'message' => $message,
                'data' => [
                    'templates' => $templates,
                    'scheduling' => $scheduling_data,
                    'updated_platforms' => $updated_platforms
                ]
            ), 200);
        } else {
            return new \WP_REST_Response(array(
                'success' => false,
                'message' => __('Failed to save template and/or scheduling.', 'wp-scheduled-posts')
            ), 500);
        }
    }

    /**
     * Does one platform entry carry custom template data?
     *
     * get_simple_templates() normalises the meta so every platform is always
     * present, which makes a blank entry — not a missing key — the way "this
     * platform has no custom template" is represented.
     *
     * @param mixed $platform_entry One entry of the `_wpsp_custom_templates` meta.
     * @return bool
     */
    private function platform_has_custom_template( $platform_entry ) {
        if (!is_array($platform_entry)) {
            return false;
        }

        $tpl     = isset($platform_entry['template']) ? trim((string) $platform_entry['template']) : '';
        $profs   = isset($platform_entry['profiles']) && is_array($platform_entry['profiles']) ? $platform_entry['profiles'] : [];
        $global  = !empty($platform_entry['is_global']);

        return $tpl !== '' || !empty($profs) || $global;
    }

    /**
     * Does any platform still carry custom template data?
     *
     * Drives the `_wpsp_enable_custom_social_template` flag, so it has to agree
     * between saving and deleting.
     *
     * @param mixed $templates Value of the `_wpsp_custom_templates` meta.
     * @return bool
     */
    private function has_any_custom_template( $templates ) {
        if (!is_array($templates)) {
            return false;
        }

        foreach ($templates as $platform_entry) {
            if ($this->platform_has_custom_template($platform_entry)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Delete the custom template of a single platform on a post
     *
     * The DELETE route has always been registered but the callback was never
     * written, so every request to it fatalled with "call to undefined method".
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function delete_custom_template( $request ) {
        $post_id  = $request->get_param('post_id');
        $platform = $request->get_param('platform');

        // Verify post exists and user can edit it
        if (!get_post($post_id) || !current_user_can('edit_post', $post_id)) {
            return new \WP_REST_Response(array(
                'success' => false,
                'message' => __('Post not found or insufficient permissions.', 'wp-scheduled-posts')
            ), 403);
        }

        // Read through get_simple_templates() so legacy formats are migrated and
        // every platform key is present before we touch anything.
        $templates = $this->get_simple_templates($post_id);

        $entry = isset($templates[$platform]) ? $templates[$platform] : null;

        if (!$this->platform_has_custom_template($entry)) {
            return new \WP_REST_Response(array(
                'success' => false,
                'message' => __('No custom template found for this platform.', 'wp-scheduled-posts')
            ), 404);
        }

        // Blank the entry rather than unsetting it: get_simple_templates() puts
        // every platform back on the next read, so a removed key would return as
        // a blank one anyway.
        $templates[$platform] = ['template' => '', 'profiles' => [], 'is_global' => false];

        update_post_meta($post_id, '_wpsp_custom_templates', $templates);

        // Keep the enable flag in step with what is left.
        update_post_meta($post_id, '_wpsp_enable_custom_social_template', $this->has_any_custom_template($templates));

        return new \WP_REST_Response(array(
            'success' => true,
            /* translators: %s: Social platform label, e.g. Facebook */
            'message' => sprintf(__('Custom template deleted for %s.', 'wp-scheduled-posts'), $this->platform_label($platform)),
            'data' => [
                'templates' => $templates,
                'deleted_platform' => $platform
            ]
        ), 200);
    }

    /**
     * Save social settings for a post
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function save_social_settings( $request ) {
        $post_id = $request->get_param('post_id');
        $disable_social_share = $request->get_param('disable_social_share');
        $social_banner_id = $request->get_param('social_banner_id');

        // Verify post exists and user can edit it
        if (!get_post($post_id) || !current_user_can('edit_post', $post_id)) {
            return new \WP_REST_Response(array(
                'success' => false,
                'message' => __('Post not found or insufficient permissions.', 'wp-scheduled-posts')
            ), 403);
        }

        $updated = false;

        // Process disable social share setting
        if ($disable_social_share !== null) {
            update_post_meta($post_id, '_wpscppro_dont_share_socialmedia', $disable_social_share);
            $updated = true;
        }

        // Process social banner setting
        // Null means remove, empty string also removes, valid ID updates
        if ($social_banner_id !== null) {
            update_post_meta($post_id, '_wpscppro_custom_social_share_image', $social_banner_id);
            $updated = true;
        }

        if ($updated) {
            return new \WP_REST_Response(array(
                'success' => true,
                'message' => __('Social settings saved successfully.', 'wp-scheduled-posts'),
            ), 200);
        }

        return new \WP_REST_Response(array(
            'success' => true,
            'message' => __('No changes made to social settings.', 'wp-scheduled-posts')
        ), 200);
    }

    /**
     * Process single platform data for batch or individual operations
     *
     * @param array $platform_data
     * @param array &$templates
     * @param array &$validation_errors
     * @return array
     */
    /**
     * Human-readable label for a platform slug (used in validation messages).
     *
     * @param string $platform
     * @return string
     */
    /**
     * Built-in platforms plus anything SchedulePress Pro registers.
     *
     * @return string[]
     */
    private function valid_platforms() {
        return array_merge(
            array('facebook', 'twitter', 'linkedin', 'pinterest', 'instagram', 'medium', 'threads', 'bluesky', 'mastodon'),
            \WPSP\Social\Platforms::slugs()
        );
    }

    private function platform_label($platform) {
        $labels = array(
            'facebook'        => 'Facebook',
            'twitter'         => 'X (Twitter)',
            'linkedin'        => 'LinkedIn',
            'pinterest'       => 'Pinterest',
            'instagram'       => 'Instagram',
            'medium'          => 'Medium',
            'threads'         => 'Threads',
            'bluesky'         => 'Bluesky',
            'mastodon'        => 'Mastodon',
        );
        $labels = array_merge($labels, \WPSP\Social\Platforms::labels());
        return isset($labels[$platform]) ? $labels[$platform] : ucfirst($platform);
    }

    private function process_single_platform_data($platform_data, &$templates, &$validation_errors) {
        $platform = $platform_data['platform'] ?? '';
        $template = $platform_data['template'] ?? '';
        $profiles = $platform_data['profiles'] ?? [];
        $is_global = $platform_data['is_global'] ?? false;

        // Validate platform
        $valid_platforms = $this->valid_platforms();
        if (!in_array($platform, $valid_platforms)) {
            /* translators: %s: Name of the invalid social media platform */
            $validation_errors[] = sprintf(__('Invalid platform: %s', 'wp-scheduled-posts'), $platform);
            return ['success' => false, 'platform' => $platform];
        }

        // Skip empty templates and profiles
        if (empty(trim($template)) && empty($profiles)) {
            return ['success' => true, 'platform' => $platform]; // Skip but don't error
        }

        // Validate template content if not empty
        if (!empty(trim($template))) {
            $validation_result = $this->validate_template_content($template, $platform);
            if (!$validation_result['valid']) {
                /* translators: 1: Name of the social media platform, 2: Validation error message */
                $validation_errors[] = sprintf(__('%1$s: %2$s', 'wp-scheduled-posts'), $this->platform_label($platform), $validation_result['message']);
                return ['success' => false, 'platform' => $platform];
            }
        }

        // Save template and profiles for platform
        $templates[$platform] = [
            'template' => $template,
            'profiles' => is_array($profiles) ? $profiles : [],
            'is_global' => $is_global ? 1 : ''
        ];

        return ['success' => true, 'platform' => $platform];
    }

    public function handle_scheduled_post_scheduling($post_id, $scheduling_data, $post = null) {
        if (empty($scheduling_data) || !is_array($scheduling_data)) {
            return false;
        }

        // Never queue a share the author did not ask for.
        if (empty($scheduling_data['enabled'])) {
            $this->unschedule_social_share($post_id);
            return false;
        }

        // Get the post object
        $post = $post ? $post : get_post($post_id);
        if (!$post) {
            return false;
        }

        // Calculate the social sharing datetime based on the post's scheduled publication date
        $social_datetime = \WPSP\Helpers\CustomTemplateHelper::get_scheduled_datetime(
            $scheduling_data,
            $post->post_date_gmt
        );
    
        if (!$social_datetime) {
            return false;
        }
    
        $timestamp = (new \DateTime($social_datetime, new \DateTimeZone('UTC')))->getTimestamp();

        // A share can never precede the post it links to — that would publish a
        // dead URL and then share the post a second time when it actually went
        // live. Fall back to the publication moment itself.
        $publish_timestamp = (new \DateTime($post->post_date_gmt, new \DateTimeZone('UTC')))->getTimestamp();
        if ($timestamp < $publish_timestamp) {
            $timestamp = $publish_timestamp;
            $social_datetime = gmdate('Y-m-d H:i:s', $timestamp);
        }

        // Update scheduling data
        $scheduling_data['datetime'] = $social_datetime;
        $scheduling_data['enabled'] = true;
        $scheduling_data['status'] = 'pending_publication';

        update_post_meta($post_id, '_wpsp_social_scheduling', $scheduling_data);
        delete_post_meta($post_id, self::SHARED_MARKER_META);

        // Replace any previously scheduled event for this post.
        $this->unschedule_social_share($post_id);
        wp_schedule_single_event($timestamp, self::SHARE_EVENT_HOOK, [intval($post_id)]);

        return $social_datetime;
    }

    public function handle_published_post_scheduling($post_id, $scheduling_data) {
        if (empty($scheduling_data) || !is_array($scheduling_data)) {
            return false;
        }

        // Never queue a share the author did not ask for.
        if (empty($scheduling_data['enabled'])) {
            $this->unschedule_social_share($post_id);
            return false;
        }

        // For absolute scheduling on published posts, use current time as base
        $datetime_str = \WPSP\Helpers\CustomTemplateHelper::get_scheduled_datetime($scheduling_data);
        if (!$datetime_str) {
            return false;
        }

        $datetime_obj = \DateTime::createFromFormat('Y-m-d H:i:s', $datetime_str, new \DateTimeZone('UTC'));
        if (!$datetime_obj) {
            return false;
        }

        $timestamp = $datetime_obj->getTimestamp();

        // A time that has already passed (a custom time earlier today, or an
        // offset that rolled over midnight) would fire on the very next cron pass
        // and read as an instant duplicate. Push it to the same time tomorrow.
        while ($timestamp <= time()) {
            $timestamp += DAY_IN_SECONDS;
        }

        $scheduling_data['datetime'] = gmdate('Y-m-d H:i:s', $timestamp);
        $scheduling_data['status']   = 'pending_publication';
        update_post_meta($post_id, '_wpsp_social_scheduling', $scheduling_data);
        delete_post_meta($post_id, self::SHARED_MARKER_META);

        // Replace any previously scheduled event for this post.
        $this->unschedule_social_share($post_id);
        wp_schedule_single_event($timestamp, self::SHARE_EVENT_HOOK, array(intval($post_id)));

        return $scheduling_data['datetime'];
    }

    /**
     * Validate template content based on platform limits
     *
     * @param string $template
     * @param string $platform
     * @return array
     */
    private function validate_template_content( $template, $platform ) {
        // Platform character limits — sourced from the saved settings so this
        // validation always matches the limits shown in the editor UI.
        $limits = Helper::get_social_platform_limits();

        // Check if template is empty
        if (empty(trim($template))) {
            return array(
                'valid' => false,
                'message' => __('Template cannot be empty.', 'wp-scheduled-posts')
            );
        }

        // Check character limit for platform. Count characters (not bytes) so
        // emojis and other multi-byte glyphs are not over-counted.
        $limit  = isset($limits[$platform]) ? $limits[$platform] : 1000;
        $length = function_exists('mb_strlen') ? mb_strlen($template) : strlen($template);
        if ($length > $limit) {
            return array(
                'valid' => false,
                'message' => sprintf(
                    /* translators: 1: Name of the social media platform, 2: Current character count, 3: Maximum allowed character limit */
                    __('Template exceeds character limit for %1$s (%2$d/%3$d characters).', 'wp-scheduled-posts'),
                    $this->platform_label($platform),
                    $length,
                    $limit
                )
            );
        }

        // Validate placeholder syntax
        $valid_placeholders = array('{title}', '{content}', '{url}', '{tags}');
        preg_match_all('/\{[^}]+\}/', $template, $matches);
        if (!empty($matches[0])) {
            foreach ($matches[0] as $placeholder) {
                if (!in_array($placeholder, $valid_placeholders)) {
                    return array(
                        'valid'   => false,
                        'message' => sprintf(
                            /* translators: 1: Invalid placeholder name, 2: List of valid placeholders */
                            __( 'Invalid placeholder "%1$s". Valid placeholders are: %2$s', 'wp-scheduled-posts' ),
                            $placeholder,
                            implode( ', ', $valid_placeholders )
                        ),
                    );
                }
            }
        }

        return array(
            'valid' => true,
            'message' => __('Template is valid.', 'wp-scheduled-posts')
        );
    }

    /**
     * Get templates with simple platform-based structure
     *
     * @param int $post_id
     * @return array
     */
    private function get_simple_templates( $post_id ) {
        $templates = get_post_meta($post_id, '_wpsp_custom_templates', true);

        $default_platform_data = ['template' => '', 'profiles' => [], 'is_global' => false];

        // Base structure for all platforms, initialized with default data
        $all_platforms_default = [
            'facebook'  => $default_platform_data,
            'twitter'   => $default_platform_data,
            'linkedin'  => $default_platform_data,
            'pinterest' => $default_platform_data,
            'instagram' => $default_platform_data,
            'medium'    => $default_platform_data,
            'threads'   => $default_platform_data,
            'bluesky'   => $default_platform_data,
            'mastodon'  => $default_platform_data,
        ];

        // If no templates or not an array, return the default structure
        if (empty($templates) || !is_array($templates)) {
            return $all_platforms_default;
        }

        $adapted_templates = [];
        foreach ($templates as $platform => $platform_data) {
            if (is_string($platform_data)) {
                // Convert old string format to new object format
                $adapted_templates[$platform] = ['template' => $platform_data, 'profiles' => [], 'is_global' => false];
            } elseif (is_array($platform_data) && (isset($platform_data['template']) || isset($platform_data['profiles']) || isset($platform_data['is_global'])) ) {
                // Already in new format, ensure keys exist
                $adapted_templates[$platform] = [
                    'template' => isset($platform_data['template']) ? $platform_data['template'] : '',
                    'profiles' => isset($platform_data['profiles']) && is_array($platform_data['profiles']) ? $platform_data['profiles'] : [],
                    'is_global' => isset($platform_data['is_global']) ? $platform_data['is_global'] : false
                ];
            } else {
                // Fallback for unexpected types, use default for this platform
                $adapted_templates[$platform] = $default_platform_data;
            }
        }

        // Merge adapted templates with default structure to ensure all platforms are present
        $final_templates = array_merge($all_platforms_default, $adapted_templates);

        // Update post meta if a migration occurred (i.e., old string formats were found)
        // This prevents re-saving if the data is already in the new format.
        $current_meta = get_post_meta($post_id, '_wpsp_custom_templates', true);
        if (json_encode($current_meta) !== json_encode($final_templates)) {
            update_post_meta($post_id, '_wpsp_custom_templates', $final_templates);
        }

        return $final_templates;
    }

    /**
     * Normalize and sanitize scheduling payload before persistence/use.
     *
     * @param mixed  $scheduling_data Raw scheduling data.
     * @param string $post_status Current post status.
     * @return array
     */
    private function normalize_scheduling_data($scheduling_data, $post_status = 'publish') {
        $is_published = ($post_status === 'publish');

        $defaults = array(
            'enabled'        => false,
            'datetime'       => null,
            'platforms'      => array(),
            'status'         => 'template_only',
            'dateOption'     => $is_published ? 'today' : 'same_day',
            'timeOption'     => $is_published ? 'now' : 'in_1h',
            'customDays'     => '',
            'customHours'    => '',
            'customDate'     => '',
            'customTime'     => '',
            'schedulingType' => $is_published ? 'absolute' : 'relative',
        );

        if (!is_array($scheduling_data)) {
            return $defaults;
        }

        $normalized = wp_parse_args($scheduling_data, $defaults);

        $normalized['enabled'] = !empty($normalized['enabled']);
        $normalized['datetime'] = !empty($normalized['datetime']) ? sanitize_text_field($normalized['datetime']) : null;
        $normalized['status'] = !empty($normalized['status']) ? sanitize_text_field($normalized['status']) : $defaults['status'];
        $normalized['dateOption'] = !empty($normalized['dateOption']) ? sanitize_text_field($normalized['dateOption']) : $defaults['dateOption'];
        $normalized['timeOption'] = !empty($normalized['timeOption']) ? sanitize_text_field($normalized['timeOption']) : $defaults['timeOption'];
        $normalized['customDays'] = isset($normalized['customDays']) ? sanitize_text_field((string) $normalized['customDays']) : '';
        $normalized['customHours'] = isset($normalized['customHours']) ? sanitize_text_field((string) $normalized['customHours']) : '';
        $normalized['customDate'] = isset($normalized['customDate']) ? sanitize_text_field((string) $normalized['customDate']) : '';
        $normalized['customTime'] = isset($normalized['customTime']) ? sanitize_text_field((string) $normalized['customTime']) : '';
        $normalized['schedulingType'] = !empty($normalized['schedulingType']) ? sanitize_text_field($normalized['schedulingType']) : $defaults['schedulingType'];

        if (!is_array($normalized['platforms'])) {
            $normalized['platforms'] = array();
        } else {
            $normalized['platforms'] = array_values(array_filter(array_map('sanitize_text_field', $normalized['platforms'])));
        }

        return $normalized;
    }

    /**
     * Return an instance of this class.
     *
     * @since     2.6.0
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
}
