<?php

namespace WPSP\API;

use WPSP\Abilities\AbilityBase;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Reschedule from the Dashboard's post rows (a person, not an AI client).
 *
 * Uses the same checks as the reschedule-post ability (capability, managed post type, site-zone parsing, lead time)
 * but without its AI-only step that turns sharing off when AI posting is blocked. Not registered as an ability.
 */
class DashboardReschedule extends AbilityBase {

	public function get_input_schema() {
		return array();
	}

	public function get_output_schema() {
		return array();
	}

	public function execute( $input ) {
		$input = is_array( $input ) ? $input : array();
		return $this->run( isset( $input['post_id'] ) ? $input['post_id'] : 0, isset( $input['publish_at'] ) ? $input['publish_at'] : '' );
	}

	/**
	 * @param int    $post_id    A scheduled (future) post.
	 * @param string $publish_at New time, site-local "Y-m-d H:i" or ISO 8601.
	 * @return array|\WP_Error
	 */
	public function run( $post_id, $publish_at ) {
		$post = $this->require_post( $post_id, 'publish_post' );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$allowed = $this->require_schedulable( $post, array( 'future' ) );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$when = $this->parse_datetime( $publish_at );
		if ( is_wp_error( $when ) ) {
			return $when;
		}
		// Too close to now and core would publish it at once.
		$soon = $this->require_lead_time( $when );
		if ( is_wp_error( $soon ) ) {
			return $soon;
		}

		$previous = $this->describe_post( $post );
		$gmt      = clone $when;
		$gmt->setTimezone( new \DateTimeZone( 'UTC' ) );
		$result = wp_update_post(
			array(
				'ID'            => (int) $post->ID,
				'post_status'   => 'future',
				'post_date'     => $when->format( 'Y-m-d H:i:s' ),
				'post_date_gmt' => $gmt->format( 'Y-m-d H:i:s' ),
				'edit_date'     => true,
			),
			true
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return array(
			'post'     => $this->describe_post( get_post( (int) $post->ID ) ),
			'previous' => $previous,
		);
	}
}
