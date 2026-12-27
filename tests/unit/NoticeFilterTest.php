<?php
/**
 * Unit tests for keeping other plugins' notices off SchedulePress pages.
 *
 * @package WPScheduledPosts
 */

namespace WPSP\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPSP\Admin\NoticeFilter;

if ( ! defined( 'WPSP_SETTINGS_SLUG' ) ) {
	define( 'WPSP_SETTINGS_SLUG', 'schedulepress' );
}

function wpsp_test_notice_callback() {}

class NoticeFilterTestNotices {
	public function render() {}
	public static function render_static() {}
	public function __invoke() {}
}

class NoticeFilterTest extends TestCase {

	/** @var string[] */
	private $this_dir;

	/** @var string[] */
	private $elsewhere;

	protected function setUp(): void {
		parent::setUp();
		$this->this_dir  = array( __DIR__ . '/' );
		$this->elsewhere = array( '/somewhere/else/wp-content/plugins/other-plugin/' );
	}

	public function test_schedulepress_pages_are_recognised() {
		$this->assertTrue( NoticeFilter::is_plugin_page( 'schedulepress' ) );
		$this->assertTrue( NoticeFilter::is_plugin_page( 'schedulepress-calendar' ) );
		$this->assertTrue( NoticeFilter::is_plugin_page( 'schedulepress-post' ) );
	}

	public function test_other_pages_are_left_alone() {
		$this->assertFalse( NoticeFilter::is_plugin_page( 'better-payment-admin' ) );
		$this->assertFalse( NoticeFilter::is_plugin_page( '' ) );
		$this->assertFalse( NoticeFilter::is_plugin_page( null ) );
		$this->assertFalse( NoticeFilter::is_plugin_page( array( 'schedulepress' ) ) );
	}

	/**
	 * @dataProvider callbacks
	 */
	public function test_callback_in_an_own_directory_is_kept( $callback ) {
		$this->assertTrue( NoticeFilter::is_own_callback( $callback, $this->this_dir ) );
	}

	/**
	 * @dataProvider callbacks
	 */
	public function test_callback_from_another_plugin_is_removed( $callback ) {
		$this->assertFalse( NoticeFilter::is_own_callback( $callback, $this->elsewhere ) );
	}

	public function callbacks() {
		return array(
			'function name'  => array( __NAMESPACE__ . '\wpsp_test_notice_callback' ),
			'closure'        => array( function () {} ),
			'object method'  => array( array( new NoticeFilterTestNotices(), 'render' ) ),
			'static array'   => array( array( NoticeFilterTestNotices::class, 'render_static' ) ),
			'static string'  => array( NoticeFilterTestNotices::class . '::render_static' ),
			'invokable'      => array( new NoticeFilterTestNotices() ),
		);
	}

	public function test_a_sibling_directory_with_the_same_prefix_is_not_own() {
		// "plugins/wp-scheduled-posts-other/" must not match "plugins/wp-scheduled-posts".
		$dir = array( rtrim( __DIR__, '/' ) . '-other/' );
		$this->assertFalse( NoticeFilter::is_own_callback( function () {}, $dir ) );
		// A directory given without its trailing slash still matches.
		$this->assertTrue( NoticeFilter::is_own_callback( function () {}, array( __DIR__ ) ) );
	}

	public function test_callbacks_without_a_source_file_are_foreign() {
		$this->assertFalse( NoticeFilter::is_own_callback( 'strlen', $this->this_dir ) );
		$this->assertFalse( NoticeFilter::is_own_callback( 'no_such_function_wpsp', $this->this_dir ) );
		$this->assertFalse( NoticeFilter::is_own_callback( array( 'NoSuchClassWpsp', 'render' ), $this->this_dir ) );
		$this->assertFalse( NoticeFilter::is_own_callback( 42, $this->this_dir ) );
	}
}
