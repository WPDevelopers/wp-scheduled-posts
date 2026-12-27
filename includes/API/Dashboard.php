<?php

namespace WPSP\API;

use WPSP\Admin\CronHealth;
use WPSP\Helper;

/**
 * Dashboard REST API: what the SchedulePress Dashboard page shows.
 *
 * GET /wp-json/wp-scheduled-posts/v1/dashboard — read-only, same audience as
 * the SchedulePress admin page (manage_options).
 *
 * @since 5.5.0
 */
class Dashboard
{
    /** Days the Upcoming strip covers, today included. */
    const UPCOMING_DAYS = 7;

    /** Most posts returned for the Upcoming strip. */
    const UPCOMING_LIMIT = 50;

    /** Days in the "published per day" chart, today included. */
    const CHART_DAYS = 14;

    /** Networks the Free plugin ships, in the order the Social Profiles page lists them. */
    const NETWORKS = ['facebook', 'twitter', 'linkedin', 'pinterest', 'instagram', 'medium', 'threads', 'bluesky', 'mastodon'];

    /** Email settings; any one on counts as "email notifications set up". */
    const EMAIL_KEYS = [
        'notify_author_post_is_review',
        'notify_author_post_is_rejected',
        'notify_author_post_is_scheduled',
        'notify_author_post_scheduled_to_publish',
        'notify_author_post_is_publish',
    ];

    protected static $instance = null;

    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        add_action('rest_api_init', [$this, 'register_routes']);
    }

    public function register_routes()
    {
        register_rest_route(WPSP_PLUGIN_SLUG . '/v1', '/dashboard', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_data'],
            'permission_callback' => [$this, 'permission_check'],
        ]);
    }

    /**
     * @return true|\WP_Error
     */
    public function permission_check()
    {
        if (current_user_can('manage_options')) {
            return true;
        }
        return new \WP_Error(
            'rest_forbidden',
            __('You are not allowed to do this.', 'wp-scheduled-posts'),
            ['status' => rest_authorization_required_code()]
        );
    }

    /**
     * @return array
     */
    public function get_data()
    {
        $types  = $this->types();
        $tz     = wp_timezone();
        $now    = new \DateTimeImmutable('now', $tz);
        $today  = $now->setTime(0, 0);
        $health = CronHealth::get_status();

        $late_before = gmdate('Y-m-d H:i:s', time() - CronHealth::LATE_AFTER);
        $strip_end   = $today->modify('+' . self::UPCOMING_DAYS . ' days');

        // Everything still queued (not yet late), and the slice the 7-day strip shows.
        $queued   = $this->query($types, 'future', [
            'date_query' => [['column' => 'post_date_gmt', 'after' => $late_before, 'inclusive' => true]],
        ], 1);
        $upcoming = $this->query($types, 'future', [
            'date_query' => [[
                'column'    => 'post_date_gmt',
                'after'     => $late_before,
                'before'    => get_gmt_from_date($strip_end->format('Y-m-d H:i:s')),
                'inclusive' => true,
            ]],
        ], self::UPCOMING_LIMIT);
        $next = $queued->posts ? $queued->posts[0] : null;

        $drafts = $this->query($types, 'draft', ['fields' => 'ids'], 1);

        $chart_start = $today->modify('-' . (self::CHART_DAYS - 1) . ' days');
        $month_start = $today->modify('-29 days');

        $profiles = $this->profiles();
        $is_pro   = defined('WPSP_PRO_VERSION');

        return [
            'now'      => $now->format(DATE_ATOM),
            'user'     => wp_get_current_user()->display_name,
            'is_pro'   => $is_pro,
            'kpi'      => [
                'scheduled'      => (int) $queued->found_posts,
                'next'           => $next ? $this->map_post($next) : null,
                'published_30d'  => $this->count_published($types, $month_start, $now),
                'drafts'         => (int) $drafts->found_posts,
                'late_posts'     => (int) $health['late_posts'],
                'late_shares'    => (int) $health['late_shares'],
                'cron_disabled'  => (bool) $health['cron_disabled'],
            ],
            'upcoming' => array_map([$this, 'map_post'], $upcoming->posts),
            'upcoming_days' => self::UPCOMING_DAYS,
            'published_daily' => $this->published_daily($types, $chart_start, $now),
            'profiles' => $profiles,
            'setup'    => [
                'post_types' => !empty($types),
                'profile'    => (bool) array_sum(array_column($profiles, 'total')),
                'scheduled'  => $queued->found_posts > 0 || $this->count_published($types, null, $now) > 0,
                'email'      => $this->email_on(),
                'license'    => $is_pro ? (bool) apply_filters('wpsp_dashboard_license_active', $this->license_active()) : false,
            ],
            'links'    => [
                'new_post' => admin_url('post-new.php'),
                'drafts'   => admin_url('edit.php?post_status=draft&post_type=post'),
            ],
        ];
    }

    /**
     * Published posts per site-time day, oldest first.
     *
     * @param array              $types
     * @param \DateTimeImmutable $from Start of the first day (site time).
     * @param \DateTimeImmutable $to   Now (site time).
     * @return array[] [ [ 'date' => 'Y-m-d', 'count' => int ], ... ]
     */
    private function published_daily(array $types, \DateTimeImmutable $from, \DateTimeImmutable $to)
    {
        $days = [];
        for ($day = $from; $day <= $to; $day = $day->modify('+1 day')) {
            $days[$day->format('Y-m-d')] = 0;
        }
        if ($types) {
            $query = $this->query($types, 'publish', [
                'date_query' => [['after' => $from->format('Y-m-d H:i:s'), 'before' => $to->format('Y-m-d H:i:s'), 'inclusive' => true]],
                'fields'     => 'ids',
                'no_found_rows' => true,
            ], -1);
            foreach ($query->posts as $id) {
                // post_date is already site time.
                $key = substr((string) get_post_field('post_date', $id), 0, 10);
                if (isset($days[$key])) {
                    $days[$key]++;
                }
            }
        }
        $out = [];
        foreach ($days as $date => $count) {
            $out[] = ['date' => $date, 'count' => $count];
        }
        return $out;
    }

    /**
     * @param array                   $types
     * @param \DateTimeImmutable|null $from Site time; null for "ever".
     * @param \DateTimeImmutable      $to   Site time.
     * @return int
     */
    private function count_published(array $types, $from, \DateTimeImmutable $to)
    {
        $range = ['before' => $to->format('Y-m-d H:i:s'), 'inclusive' => true];
        if ($from) {
            $range['after'] = $from->format('Y-m-d H:i:s');
        }
        return (int) $this->query($types, 'publish', ['date_query' => [$range], 'fields' => 'ids'], 1)->found_posts;
    }

    /**
     * Connected profiles per network. `active` counts profiles switched on for sharing.
     *
     * @return array[]
     */
    private function profiles()
    {
        $labels = [
            'facebook'  => 'Facebook',
            'twitter'   => 'X (Twitter)',
            'linkedin'  => 'LinkedIn',
            'pinterest' => 'Pinterest',
            'instagram' => 'Instagram',
            'medium'    => 'Medium',
            'threads'   => 'Threads',
            'bluesky'   => 'Bluesky',
            'mastodon'  => 'Mastodon',
        ];
        $networks = $labels;
        foreach (\WPSP\Social\Platforms::registered() as $slug => $platform) {
            $networks[$slug] = !empty($platform['label']) ? $platform['label'] : ucfirst($slug);
        }

        $out = [];
        foreach ($networks as $slug => $label) {
            $list   = Helper::get_settings($slug . '_profile_list');
            $list   = is_array($list) ? $list : [];
            $active = 0;
            foreach ($list as $profile) {
                $profile = (array) $profile;
                if (!empty($profile['status'])) {
                    $active++;
                }
            }
            $out[] = [
                'network' => $slug,
                'label'   => $label,
                'enabled' => (bool) Helper::get_settings($slug . '_profile_status'),
                'total'   => count($list),
                'active'  => $active,
            ];
        }
        return $out;
    }

    private function email_on()
    {
        foreach (self::EMAIL_KEYS as $key) {
            if (Helper::get_settings($key)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Pro's license store keeps the status under its own prefix; Pro can answer
     * instead through `wpsp_dashboard_license_active`.
     */
    private function license_active()
    {
        if (!defined('WPSP_PRO_SL_DB_PREFIX')) {
            return false;
        }
        return 'valid' === get_option(WPSP_PRO_SL_DB_PREFIX . '_license_status');
    }

    /**
     * @return string[] Post types the plugin manages.
     */
    private function types()
    {
        $types = Helper::get_all_allowed_post_type();
        return is_array($types) ? array_values($types) : [];
    }

    /**
     * @param array  $types
     * @param string $status
     * @param array  $args
     * @param int    $limit
     * @return \WP_Query
     */
    private function query(array $types, $status, array $args, $limit)
    {
        return new \WP_Query(array_merge([
            'post_type'           => $types ? $types : 'none',
            'post_status'         => $status,
            'posts_per_page'      => $limit,
            'orderby'             => 'post_date_gmt',
            'order'               => 'ASC',
            'ignore_sticky_posts' => true,
            'no_found_rows'       => false,
            'suppress_filters'    => false,
        ], $args));
    }

    /**
     * @param \WP_Post $post
     * @return array
     */
    private function map_post($post)
    {
        $type   = get_post_type_object($post->post_type);
        $author = get_userdata((int) $post->post_author);
        $title  = html_entity_decode(wp_strip_all_tags(get_the_title($post)), ENT_QUOTES, 'UTF-8');
        $cats   = 'post' === $post->post_type ? wp_get_post_categories($post->ID, ['fields' => 'names']) : [];

        return [
            'id'         => (int) $post->ID,
            'title'      => '' !== $title ? $title : __('(no title)', 'wp-scheduled-posts'),
            'type_label' => $type ? $type->labels->singular_name : $post->post_type,
            'category'   => is_array($cats) && $cats ? (string) $cats[0] : '',
            'author'     => $author ? $author->display_name : '',
            // Site-time date for grouping by day, GMT for exact times.
            'date'       => $post->post_date,
            'date_gmt'   => gmdate('Y-m-d\TH:i:s\Z', strtotime($post->post_date_gmt . ' UTC')),
            'edit_url'   => current_user_can('edit_post', $post->ID) ? (string) get_edit_post_link($post->ID, 'raw') : '',
            'share'      => !get_post_meta($post->ID, '_wpscppro_dont_share_socialmedia', true),
        ];
    }
}
