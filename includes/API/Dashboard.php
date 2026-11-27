<?php

namespace WPSP\API;

use WPSP\Admin\CronHealth;
use WPSP\Helper;

/**
 * Dashboard REST API: the numbers and the two lists the Dashboard page shows.
 *
 * Endpoint: GET /wp-json/wp-scheduled-posts/v1/dashboard
 * Read-only. Pro adds its own numbers through the `wpsp_dashboard_pro_kpi` filter.
 *
 * @since 5.5.0
 */
class Dashboard {

    /**
     * Rows in each list (kept short so the page fits one screen).
     */
    const LIST_LIMIT = 5;

    /**
     * Singleton instance.
     *
     * @var self|null
     */
    protected static $instance = null;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'rest_api_init', [ $this, 'register_routes' ] );
    }

    public function register_routes() {
        register_rest_route( WPSP_PLUGIN_SLUG . '/v1', '/dashboard', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [ $this, 'get_data' ],
            'permission_callback' => [ $this, 'permission_check' ],
        ] );
        register_rest_route( WPSP_PLUGIN_SLUG . '/v1', '/dashboard/posts', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [ $this, 'get_posts' ],
            'permission_callback' => [ $this, 'permission_check' ],
            'args'                => [
                'list' => [
                    'type'     => 'string',
                    'enum'     => [ 'upcoming', 'missed' ],
                    'required' => true,
                ],
                'type' => [
                    'type'              => 'string',
                    'sanitize_callback' => 'sanitize_key',
                    'default'           => '',
                ],
            ],
        ] );
    }

    /**
     * Same audience as the SchedulePress menu page (manage_options).
     *
     * @return true|\WP_Error
     */
    public function permission_check() {
        if ( current_user_can( 'manage_options' ) ) {
            return true;
        }
        return new \WP_Error(
            'rest_forbidden',
            __( 'You are not allowed to do this.', 'wp-scheduled-posts' ),
            [ 'status' => rest_authorization_required_code() ]
        );
    }

    /**
     * @return array
     */
    public function get_data() {
        $types = $this->types();

        $now        = new \DateTimeImmutable( 'now', wp_timezone() );
        $day_end    = get_gmt_from_date( $now->modify( 'tomorrow' )->format( 'Y-m-d H:i:s' ) );
        $upcoming   = $this->list_query( $types, 'upcoming' );
        $missed     = $this->list_query( $types, 'missed' );
        $today      = $this->query( $types, 'future', [
            'date_query' => [ [ 'column' => 'post_date_gmt', 'after' => $this->late_before(), 'before' => $day_end, 'inclusive' => true ] ],
        ], 1 );

        // This month so far, and the same number of days last month (for the trend chip).
        $month_start = $now->modify( 'first day of this month' )->setTime( 0, 0 );
        $prev_start  = $month_start->modify( '-1 month' );
        $prev_end    = min( $prev_start->add( $month_start->diff( $now ) ), $month_start );
        $month       = $this->published_between( $types, $month_start, $now );
        $prev_month  = $this->published_between( $types, $prev_start, $prev_end );

        $pro = defined( 'WPSP_PRO_VERSION' );

        return [
            'version'      => WPSP_VERSION,
            'generated_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
            'timezone'     => wp_timezone_string(),
            'is_pro'       => $pro,
            'kpi'          => [
                'scheduled'            => (int) $upcoming->found_posts,
                'published_this_month' => $month,
                'published_last_month' => $prev_month, // same days of last month
                'going_live_today'     => (int) $today->found_posts,
                'missed'               => (int) $missed->found_posts,
            ],
            // null in Free: the page shows these cells as Pro-locked.
            'pro_kpi'      => $pro ? apply_filters( 'wpsp_dashboard_pro_kpi', [], $types ) : null,
            'upcoming'     => $this->map_posts( $upcoming->posts ),
            'missed'       => $this->map_posts( $missed->posts ),
            'types'        => $this->type_counts( $types ),
            'health'       => CronHealth::get_status(),
        ];
    }

    /**
     * One list filtered by post type (the pills above the table).
     *
     * @param \WP_REST_Request $request
     * @return array|\WP_Error
     */
    public function get_posts( $request ) {
        $types = $this->types();
        $type  = $request->get_param( 'type' );
        if ( '' !== $type ) {
            if ( ! in_array( $type, $types, true ) ) {
                return new \WP_Error( 'rest_invalid_param', __( 'Unknown post type.', 'wp-scheduled-posts' ), [ 'status' => 400 ] );
            }
            $types = [ $type ];
        }
        $query = $this->list_query( $types, $request->get_param( 'list' ) );
        return [
            'rows'  => $this->map_posts( $query->posts ),
            'total' => (int) $query->found_posts,
        ];
    }

    /**
     * @return string[] Post types the plugin manages.
     */
    private function types() {
        $types = Helper::get_all_allowed_post_type();
        return is_array( $types ) ? array_values( $types ) : [];
    }

    /**
     * A future post more than LATE_AFTER past its time is "missed"; the rest are "upcoming".
     *
     * @return string GMT date.
     */
    private function late_before() {
        return gmdate( 'Y-m-d H:i:s', time() - CronHealth::LATE_AFTER );
    }

    /**
     * @param array  $types
     * @param string $list upcoming|missed
     * @param int    $limit
     * @return \WP_Query
     */
    private function list_query( array $types, $list, $limit = self::LIST_LIMIT ) {
        $edge = 'missed' === $list
            ? [ 'column' => 'post_date_gmt', 'before' => $this->late_before() ]
            : [ 'column' => 'post_date_gmt', 'after' => $this->late_before(), 'inclusive' => true ];
        return $this->query( $types, 'future', [ 'date_query' => [ $edge ] ], $limit );
    }

    /**
     * @param array              $types
     * @param \DateTimeImmutable $from Site time.
     * @param \DateTimeImmutable $to   Site time.
     * @return int
     */
    private function published_between( array $types, $from, $to ) {
        if ( $to <= $from ) {
            return 0;
        }
        $query = $this->query( $types, 'publish', [
            'date_query' => [ [ 'after' => $from->format( 'Y-m-d H:i:s' ), 'before' => $to->format( 'Y-m-d H:i:s' ), 'inclusive' => true ] ],
            'fields'     => 'ids',
        ], 1 );
        return (int) $query->found_posts;
    }

    /**
     * Rows per post type in each list; only types that have rows.
     *
     * @param array $types
     * @return array[] [ [ 'type', 'label', 'upcoming', 'missed' ], ... ]
     */
    private function type_counts( array $types ) {
        $out = [];
        foreach ( $types as $type ) {
            $object = get_post_type_object( $type );
            if ( ! $object ) {
                continue;
            }
            $upcoming = (int) $this->list_query( [ $type ], 'upcoming', 1 )->found_posts;
            $missed   = (int) $this->list_query( [ $type ], 'missed', 1 )->found_posts;
            if ( $upcoming || $missed ) {
                $out[] = [
                    'type'     => $type,
                    'label'    => $object->labels->name,
                    'upcoming' => $upcoming,
                    'missed'   => $missed,
                ];
            }
        }
        return $out;
    }

    /**
     * @param array  $types  Post types the plugin manages.
     * @param string $status Post status.
     * @param array  $args   Extra WP_Query args.
     * @param int    $limit  Rows to fetch (found_posts still counts all).
     * @return \WP_Query
     */
    private function query( array $types, $status, array $args, $limit ) {
        return new \WP_Query( array_merge( [
            'post_type'           => $types ? $types : 'none',
            'post_status'         => $status,
            'posts_per_page'      => $limit,
            'orderby'             => 'post_date_gmt',
            'order'               => 'ASC',
            'ignore_sticky_posts' => true,
            'no_found_rows'       => false,
        ], $args ) );
    }

    /**
     * @param \WP_Post[] $posts
     * @return array
     */
    private function map_posts( array $posts ) {
        $rows = [];
        foreach ( $posts as $post ) {
            $type   = get_post_type_object( $post->post_type );
            $author = get_userdata( (int) $post->post_author );
            $time   = strtotime( $post->post_date_gmt . ' UTC' );
            $title  = html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' ); // plain text: React escapes it

            $rows[] = [
                'id'         => (int) $post->ID,
                'title'      => '' !== $title ? $title : __( '(no title)', 'wp-scheduled-posts' ),
                'type'       => $post->post_type,
                'type_label' => $type ? $type->labels->singular_name : $post->post_type,
                'author'     => $author ? $author->display_name : '',
                'date_gmt'   => gmdate( 'Y-m-d\TH:i:s\Z', $time ),
                'edit_url'   => current_user_can( 'edit_post', $post->ID ) ? (string) get_edit_post_link( $post->ID, 'raw' ) : '',
            ];
        }
        return $rows;
    }
}
