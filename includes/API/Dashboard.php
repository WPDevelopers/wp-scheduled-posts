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
     * Rows in each list.
     */
    const LIST_LIMIT = 10;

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
        $types = Helper::get_all_allowed_post_type();
        $types = is_array( $types ) ? array_values( $types ) : [];

        $now         = new \DateTimeImmutable( 'now', wp_timezone() );
        $late_before = gmdate( 'Y-m-d H:i:s', time() - CronHealth::LATE_AFTER );
        $day_end_gmt = get_gmt_from_date( $now->modify( 'tomorrow' )->format( 'Y-m-d H:i:s' ) );

        // A future post more than LATE_AFTER past its time is "missed"; the rest are "upcoming".
        $upcoming = $this->query( $types, 'future', [
            'date_query' => [ [ 'column' => 'post_date_gmt', 'after' => $late_before, 'inclusive' => true ] ],
        ], self::LIST_LIMIT );
        $missed   = $this->query( $types, 'future', [
            'date_query' => [ [ 'column' => 'post_date_gmt', 'before' => $late_before ] ],
        ], self::LIST_LIMIT );
        $today    = $this->query( $types, 'future', [
            'date_query' => [ [ 'column' => 'post_date_gmt', 'after' => $late_before, 'before' => $day_end_gmt, 'inclusive' => true ] ],
        ], 1 );
        $month    = $this->query( $types, 'publish', [
            'date_query' => [ [ 'year' => (int) $now->format( 'Y' ), 'month' => (int) $now->format( 'n' ) ] ],
            'order'      => 'DESC',
        ], 1 );

        $pro = defined( 'WPSP_PRO_VERSION' );

        return [
            'version'      => WPSP_VERSION,
            'generated_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
            'timezone'     => wp_timezone_string(),
            'is_pro'       => $pro,
            'kpi'          => [
                'scheduled'           => (int) $upcoming->found_posts,
                'published_this_month' => (int) $month->found_posts,
                'going_live_today'    => (int) $today->found_posts,
                'missed'              => (int) $missed->found_posts,
            ],
            // null in Free: the page shows these cells as Pro-locked.
            'pro_kpi'      => $pro ? apply_filters( 'wpsp_dashboard_pro_kpi', [], $types ) : null,
            'upcoming'     => $this->map_posts( $upcoming->posts ),
            'missed'       => $this->map_posts( $missed->posts ),
            'health'       => CronHealth::get_status(),
        ];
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
