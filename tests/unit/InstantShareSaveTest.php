<?php
/**
 * Unit tests: the Classic Social Share box is saved only when the request carries it.
 *
 * A save with no box (REST, cron, another post in the same request) must leave the
 * post's social choices alone, also after Pro has run a scheduled update.
 *
 * @package WPScheduledPosts
 */

namespace {

	require_once dirname( __DIR__ ) . '/stubs/cron-health-functions.php';

	if ( ! function_exists( 'did_action' ) ) {
		function did_action( $hook ) {
			return count( array_keys( \WPSP\Tests\Stubs\PostStore::$firedActions, $hook, true ) );
		}
	}

	if ( ! function_exists( 'wp_verify_nonce' ) ) {
		function wp_verify_nonce( $nonce, $action = -1 ) {
			return 'valid-nonce' === $nonce ? 1 : false;
		}
	}
}

namespace WPSP\Tests\Unit {

	use PHPUnit\Framework\TestCase;
	use WPSP\Social\InstantShare;
	use WPSP\Tests\Stubs\CapStore;
	use WPSP\Tests\Stubs\CronHealthStore;
	use WPSP\Tests\Stubs\MetaStore;
	use WPSP\Tests\Stubs\PostStore;

	class InstantShareSaveTest extends TestCase {

		const POST_ID = 7;

		/** @var InstantShare */
		private $share;

		/** @var array */
		private $post_backup;

		protected function setUp(): void {
			parent::setUp();
			PostStore::reset();
			CapStore::reset();
			CronHealthStore::reset();
			CapStore::grant( 'edit_post' );
			$this->post_backup = $_POST;
			$_POST             = array();
			$this->share       = new InstantShare();

			// The post's own choices, as the author left them.
			MetaStore::set( self::POST_ID, '_wpsp_is_facebook_share', 'on' );
			MetaStore::set( self::POST_ID, '_wpscppro_dont_share_socialmedia', 'on' );
			MetaStore::set( self::POST_ID, '_facebook_share_type', 'custom' );
		}

		protected function tearDown(): void {
			$_POST = $this->post_backup;
			parent::tearDown();
		}

		private function save() {
			$this->share->instant_share_metabox_data_save( self::POST_ID, (object) array( 'ID' => self::POST_ID ) );
		}

		private function choices() {
			return array(
				MetaStore::get( self::POST_ID, '_wpsp_is_facebook_share' ),
				MetaStore::get( self::POST_ID, '_wpscppro_dont_share_socialmedia' ),
				MetaStore::get( self::POST_ID, '_facebook_share_type' ),
			);
		}

		public function test_a_save_without_the_box_keeps_the_choices() {
			$this->save();
			$this->assertSame( array( 'on', 'on', 'custom' ), $this->choices() );
		}

		public function test_a_save_without_the_box_after_a_pro_scheduled_update_keeps_the_choices() {
			do_action( 'wpsp_schedule_published' );
			$this->save();
			$this->assertSame( array( 'on', 'on', 'custom' ), $this->choices() );
		}

		public function test_the_box_with_a_valid_nonce_is_saved() {
			$_POST = array( 'wpscp_pro_instant_social_share_nonce' => 'valid-nonce', '_wpsp_is_facebook_share' => 'on' );
			$this->save();
			$this->assertSame( array( 'on', 'off', 'default' ), $this->choices() );
		}

		public function test_the_box_with_a_bad_nonce_is_not_saved() {
			$_POST = array( 'wpscp_pro_instant_social_share_nonce' => 'stale', '_wpsp_is_facebook_share' => 'off' );
			$this->save();
			$this->assertSame( array( 'on', 'on', 'custom' ), $this->choices() );
		}

		public function test_pro_scheduled_update_replaying_the_box_is_still_saved() {
			// Pro replays the Classic form saved days earlier; its nonce has expired by then.
			do_action( 'wpsp_schedule_published' );
			$_POST = array( 'wpscp_pro_instant_social_share_nonce' => 'stale', '_wpsp_is_facebook_share' => 'on', 'wpscppro-dont-share-socialmedia' => 'on' );
			$this->save();
			$this->assertSame( array( 'on', 'on', 'default' ), $this->choices() );
		}
	}
}
