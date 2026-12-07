<?php
/**
 * Unit tests for the classic editor Publish box save filter (wpscp_prevent_future_type).
 *
 * @package WPScheduledPosts
 */

namespace WPSP\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPSP\Tests\Stubs\HookStore;
use WPSP\Tests\Stubs\MetaStore;

require_once dirname( __DIR__, 2 ) . '/includes/functions.php';

class ClassicPublishBoxTest extends TestCase {

	const POST_ID = 5;
	const DATE    = '2030-01-02 10:00:00';

	protected function setUp(): void {
		parent::setUp();
		MetaStore::reset();
		HookStore::reset( 'wp_insert_post' );
		$_POST = array();
	}

	protected function tearDown(): void {
		$_POST = array();
		parent::tearDown();
	}

	private function save( $id = self::POST_ID ) {
		$data = array( 'post_status' => 'future', 'post_date' => self::DATE, 'post_date_gmt' => self::DATE );
		return wpscp_prevent_future_type( $data, array( 'ID' => $id ) );
	}

	private function saved( $status, $id = self::POST_ID ) {
		do_action( 'wp_insert_post', $id, (object) array( 'post_status' => $status, 'post_date' => self::DATE ) );
	}

	public function test_future_date_publishes_and_remembers_it_for_the_next_update() {
		$_POST = array( 'post_ID' => '5', 'prevent_future_post' => 'yes', 'date_type' => 'future' );
		$data  = $this->save();
		$this->assertSame( 'publish', $data['post_status'] );
		$this->assertSame( self::DATE, $data['post_date'] );

		$this->saved( 'publish' );
		$this->assertSame( self::DATE, MetaStore::get( self::POST_ID, 'prevent_future_post' ) );
	}

	public function test_nothing_is_remembered_when_the_save_did_not_publish() {
		$_POST = array( 'post_ID' => '5', 'prevent_future_post' => 'yes', 'date_type' => 'future' );
		$this->save();
		$this->saved( 'future' );
		$this->saved( 'publish', 9 );
		$this->assertSame( '', MetaStore::get( self::POST_ID, 'prevent_future_post' ) );
		$this->assertSame( '', MetaStore::get( 9, 'prevent_future_post' ) );
	}

	public function test_current_date_publishes_now_without_the_marker() {
		$_POST = array( 'post_ID' => '5', 'prevent_future_post' => 'yes', 'date_type' => 'current' );
		$data  = $this->save();
		$this->assertSame( 'publish', $data['post_status'] );
		$this->assertNotSame( self::DATE, $data['post_date'] );

		$this->saved( 'publish' );
		$this->assertSame( '', MetaStore::get( self::POST_ID, 'prevent_future_post' ) );
	}

	public function test_another_post_saved_in_the_same_request_is_left_alone() {
		$_POST = array( 'post_ID' => '5', 'prevent_future_post' => 'yes', 'date_type' => 'current', 'wpscp-manual-schedule-date' => '2031-01-01 00:00:00' );
		$data  = $this->save( 9 );
		$this->assertSame( 'future', $data['post_status'] );
		$this->assertSame( self::DATE, $data['post_date'] );

		unset( $_POST['prevent_future_post'] );
		$data = $this->save( 9 );
		$this->assertSame( self::DATE, $data['post_date'] );
	}

	public function test_a_request_without_the_edit_form_is_left_alone() {
		$_POST = array( 'prevent_future_post' => 'yes' );
		$this->assertSame( 'future', $this->save()['post_status'] );
	}
}
