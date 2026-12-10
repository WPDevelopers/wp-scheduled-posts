<?php
/**
 * The Calendar's Republish and Advanced Schedule entries belong to Pro: free
 * reads none of Pro's data, hands its labels to a filter, and never runs Pro
 * code itself.
 *
 * @package WPScheduledPosts
 */

namespace {

	// Kept here, not in the shared stubs file, so open card branches don't conflict.
	if ( ! function_exists( 'get_post_type' ) ) {
		function get_post_type( $post = null ) {
			$found = \WPSP\Tests\Stubs\PostStore::get( (int) $post );
			return $found && isset( $found->post_type ) ? $found->post_type : false;
		}
	}
}

namespace WPSP_PRO\Scheduled {

	// Stands in for the Pro class an older free used to create itself.
	if ( ! class_exists( __NAMESPACE__ . '\\Published' ) ) {
		class Published {
			public static $cleared = array();

			public function wpscp_pending_schedule_fn( $post_id, $status = '' ) {
				self::$cleared[] = (int) $post_id;
			}
		}
	}
}

namespace WPSP\Tests\Unit {

	use PHPUnit\Framework\TestCase;
	use WPSP\Admin\Calendar;
	use WPSP\Tests\Stubs\FakeRequest;
	use WPSP\Tests\Stubs\HookStore;
	use WPSP\Tests\Stubs\MetaStore;
	use WPSP\Tests\Stubs\OptionStore;
	use WPSP\Tests\Stubs\PostStore;
	use WPSP\Tests\Stubs\UserStore;
	use WPSP_PRO\Scheduled\Published;

	class CalendarProEntriesTest extends TestCase {

		/** @var Calendar */
		private $calendar;

		protected function setUp(): void {
			parent::setUp();
			PostStore::reset();
			foreach ( array( 'wpsp_calendar_post_status', 'wpsp_calendar_delete_event', 'wpsp_pre_eventDrop', 'wpsp_eventDrop_posts' ) as $hook ) {
				HookStore::reset( $hook );
			}
			Published::$cleared = array();
			UserStore::login( 1, 'administrator' );
			UserStore::allowRoles( 'administrator' );
			$settings                     = json_decode( OptionStore::get( WPSP_SETTINGS_NAME ), true );
			$settings['allow_post_types'] = array( 'post' );
			OptionStore::seed( WPSP_SETTINGS_NAME, json_encode( $settings ) );

			$this->calendar = ( new \ReflectionClass( Calendar::class ) )->newInstanceWithoutConstructor();
		}

		private function seed( $id, $status ) {
			PostStore::seed( $id, $status, '2030-01-01 10:00:00', '2030-01-01 10:00:00' );
			PostStore::get( $id )->post_type = 'post';
		}

		public function test_a_scheduled_post_with_pro_data_is_just_scheduled_in_free() {
			$this->seed( 5, 'future' );
			MetaStore::set( 5, 'wpscp_pending_schedule', array( 'status' => 'future' ) );
			MetaStore::set( 5, 'wpscp_el_pending_schedule', array( 'post_time' => '2030-01-02 10:00:00' ) );

			$this->assertSame( 'Scheduled', $this->calendar->get_post_status( 5 ) );
		}

		public function test_a_published_post_is_published() {
			$this->seed( 6, 'publish' );
			MetaStore::set( 6, '_wpscp_schedule_republish_date', '2030/01/05 10:00:00' );

			$this->assertSame( 'Published', $this->calendar->get_post_status( 6 ) );
		}

		public function test_pro_labels_its_entries_through_the_filter() {
			$this->seed( 5, 'future' );
			add_filter( 'wpsp_calendar_post_status', function ( $label, $post_id, $status ) {
				return 'future' === $status ? 'Advanced Scheduled' : $label;
			}, 10, 3 );

			$this->assertSame( 'Advanced Scheduled', $this->calendar->get_post_status( 5 ) );
		}

		public function test_free_has_no_republish_or_advanced_schedule_view() {
			foreach ( array( 'advanced_scheduled_view', 'get_advanced_post_data', 'wpsp_get_advance_schedule_date', 'wpsp_pre_eventDrop', 'wpsp_eventDrop_posts' ) as $method ) {
				$this->assertFalse( method_exists( Calendar::class, $method ), $method );
			}
		}

		public function test_free_leaves_dragging_a_republish_date_to_pro() {
			new Calendar();

			$this->assertFalse( HookStore::has( 'wpsp_pre_eventDrop' ) );
			$this->assertFalse( HookStore::has( 'wpsp_eventDrop_posts' ) );
		}

		public function test_an_advanced_schedule_nobody_clears_is_refused_and_pro_code_is_not_run() {
			$this->seed( 9, 'publish' );

			$result = $this->calendar->delete_event_action( new FakeRequest( array( 'ID' => 9, 'status' => 'Adv. Scheduled' ) ) );

			$this->assertInstanceOf( \WP_Error::class, $result );
			$this->assertSame( 'wpsp_pro_required', $result->get_error_code() );
			$this->assertSame( array(), Published::$cleared );
			$this->assertSame( 'publish', get_post_status( 9 ) );
		}

		public function test_pro_clears_an_advanced_schedule_through_the_filter() {
			$this->seed( 9, 'publish' );
			add_filter( 'wpsp_calendar_delete_event', function ( $handled, $post_id, $status ) {
				return 'Adv. Scheduled' === $status ? true : $handled;
			}, 10, 3 );

			$result = $this->calendar->delete_event_action( new FakeRequest( array( 'ID' => 9, 'status' => 'Adv. Scheduled' ) ) );

			$this->assertInstanceOf( \WP_REST_Response::class, $result );
			$this->assertSame( 200, $result->get_status() );
		}
	}
}
