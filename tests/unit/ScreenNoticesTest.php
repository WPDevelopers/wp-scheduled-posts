<?php
/**
 * Unit tests for ScreenNotices: SchedulePress screens show SchedulePress
 * notices only. These pin which screens count as ours and which notice
 * callbacks are kept there.
 *
 * @package WPScheduledPosts
 */

namespace WPSP\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPSP\Admin\ScreenNotices;

class ScreenNoticesTest extends TestCase {

	/** @var string[] */
	private $own_dirs;

	protected function setUp(): void {
		parent::setUp();
		if ( ! defined( 'WPSP_SETTINGS_SLUG' ) ) {
			define( 'WPSP_SETTINGS_SLUG', 'schedulepress' );
		}
		// this plugin's folder, the way own_dirs() builds it
		$this->own_dirs = array( str_replace( '\\', '/', dirname( dirname( __DIR__ ) ) ) . '/' );
	}

	public function own_notice() {
	}

	/**
	 * @dataProvider screens
	 */
	public function test_which_screens_are_ours( $screen_id, $expected ) {
		$this->assertSame( $expected, ScreenNotices::is_plugin_screen( $screen_id ) );
	}

	public function screens() {
		return array(
			'settings'               => array( 'toplevel_page_schedulepress', true ),
			'dashboard'              => array( 'schedulepress_page_schedulepress-dashboard', true ),
			'calendar'               => array( 'schedulepress_page_schedulepress-calendar', true ),
			'post type calendar'     => array( 'posts_page_schedulepress-post', true ),
			'translated menu prefix' => array( 'planificateur_page_schedulepress-dashboard', true ),
			'wp dashboard'           => array( 'dashboard', false ),
			'posts list'             => array( 'edit-post', false ),
			'another plugin'         => array( 'toplevel_page_thinkrank', false ),
			'slug as a prefix only'  => array( 'toplevel_page_schedulepressx', false ),
			'empty'                  => array( '', false ),
			'not a string'           => array( null, false ),
		);
	}

	public function test_keeps_a_method_defined_in_this_plugin() {
		$this->assertTrue( ScreenNotices::is_own_callback( array( $this, 'own_notice' ), $this->own_dirs ) );
	}

	public function test_keeps_a_closure_defined_in_this_plugin() {
		$this->assertTrue( ScreenNotices::is_own_callback( function () {}, $this->own_dirs ) );
	}

	public function test_drops_callbacks_defined_elsewhere() {
		$other_plugin = array( '/var/www/wp-content/plugins/thinkrank/' );

		$this->assertFalse( ScreenNotices::is_own_callback( array( $this, 'own_notice' ), $other_plugin ) );
		$this->assertFalse( ScreenNotices::is_own_callback( function () {}, $other_plugin ) );
	}

	public function test_drops_core_functions_and_unknown_callbacks() {
		// internal functions have no file
		$this->assertFalse( ScreenNotices::is_own_callback( 'strlen', $this->own_dirs ) );
		$this->assertFalse( ScreenNotices::is_own_callback( 'wpsp_no_such_function', $this->own_dirs ) );
		$this->assertFalse( ScreenNotices::is_own_callback( array( $this, 'no_such_method' ), $this->own_dirs ) );
	}

	public function test_the_shared_notice_library_is_never_kept_as_is() {
		// loaded from our folder, it may still print another plugin's notice
		$bank = new \PriyoMukul\WPNotice\Utils\CacheBank();
		$this->assertFalse( ScreenNotices::is_own_callback( array( $bank, 'notices' ), $this->own_dirs ) );
	}

	public function test_lists_only_foreign_callbacks_with_their_priority() {
		$own     = array( $this, 'own_notice' );
		$foreign = 'strlen'; // no file: core or another extension

		$callbacks = array(
			1  => array( 'a' => array( 'function' => $own, 'accepted_args' => 1 ) ),
			10 => array(
				'b' => array( 'function' => $foreign, 'accepted_args' => 1 ),
				'c' => array( 'accepted_args' => 1 ),
			),
		);

		$this->assertSame(
			array( array( 'priority' => 10, 'function' => $foreign ) ),
			ScreenNotices::foreign_callbacks( $callbacks, $this->own_dirs )
		);
	}
}
