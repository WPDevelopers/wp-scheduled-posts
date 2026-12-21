<?php
/**
 * Unit tests for card 85087: the reconnect route never returns a profile's
 * stored credentials, and a manual reconnect reads them on the server.
 *
 * @package WPScheduledPosts
 */

namespace {

	if ( ! function_exists( 'wp_unslash' ) ) {
		function wp_unslash( $value ) {
			return is_string( $value ) ? stripslashes( $value ) : $value;
		}
	}
}

namespace WPSP\Tests\Unit {

	use PHPUnit\Framework\TestCase;
	use WPSP\Social\ReconnectHandler;
	use WPSP\Social\SocialProfile;
	use WPSP\Tests\Stubs\OptionStore;

	class ReconnectCredentialsTest extends TestCase {

		const OPTION_NAME = 'wpsp_settings_v5';

		public static function setUpBeforeClass(): void {
			parent::setUpBeforeClass();
			if ( ! defined( 'WPSP_SETTINGS_NAME' ) ) {
				define( 'WPSP_SETTINGS_NAME', self::OPTION_NAME );
			}
		}

		protected function setUp(): void {
			parent::setUp();
			OptionStore::reset();
			OptionStore::seed( self::OPTION_NAME, json_encode( array(
				'facebook_profile_list' => array(
					array( 'id' => 'fb-1', '__id' => 'fb-entry-1', 'app_id' => 'fb-app', 'app_secret' => 'fb-secret', 'access_token' => 'fb-token', 'config_id' => '' ),
				),
				'twitter_profile_list'  => array(
					array( 'id' => 'tw-1', 'app_id' => 'tw-app', 'app_secret' => 'tw-secret', 'oauth_token' => 't', 'oauth_token_secret' => 's' ),
				),
				'bluesky_profile_list'  => array(
					array( 'id' => 'bs-1', '__id' => 'did:plc:abc', 'app_id' => 'me.bsky.social', 'app_secret' => 'app-password', 'access_token' => 'jwt' ),
				),
				'mastodon_profile_list' => array(
					array( 'id' => 'ma-1', 'app_id' => 'https://mastodon.social', 'app_secret' => 'ma-token', 'access_token' => 'ma-token' ),
				),
			) ) );
		}

		/**
		 * Every secret the stored profiles hold, so a response can be checked for any of them.
		 */
		private function assertNoStoredSecret( $response ) {
			$json = json_encode( $response );
			foreach ( array( 'fb-secret', 'tw-secret', 'app-password', 'ma-token', 'fb-app', 'tw-app', 'me.bsky.social' ) as $secret ) {
				$this->assertStringNotContainsString( $secret, $json );
			}
			$this->assertArrayNotHasKey( 'app_secret', $response );
			$this->assertArrayNotHasKey( 'app_id', $response );
		}

		// ── update-refresh-token response ────────────────────────────────────────

		public function test_a_manual_reconnect_response_carries_no_app_secret() {
			$result = ReconnectHandler::handleProfileReconnect( 'facebook', array( 'id' => 'fb-1' ) );

			$this->assertTrue( $result['needs_auth'] );
			$this->assertSame( 'manual', $result['method'] );
			$this->assertNoStoredSecret( $result );
		}

		public function test_a_twitter_reconnect_response_carries_no_app_secret() {
			$result = ReconnectHandler::handleProfileReconnect( 'twitter', array( 'id' => 'tw-1' ) );

			$this->assertTrue( $result['needs_auth'] );
			$this->assertNoStoredSecret( $result );
		}

		public function test_a_bluesky_reconnect_response_carries_no_app_password() {
			$result = ReconnectHandler::handleProfileReconnect( 'bluesky', array( 'id' => 'bs-1' ) );

			$this->assertTrue( $result['needs_auth'] );
			$this->assertSame( 'credentials', $result['method'] );
			$this->assertNoStoredSecret( $result );
		}

		public function test_a_mastodon_reconnect_response_carries_no_access_token() {
			$result = ReconnectHandler::handleProfileReconnect( 'mastodon', array( '__id' => '', 'id' => 'ma-1' ) );

			$this->assertTrue( $result['needs_auth'] );
			$this->assertSame( 'credentials', $result['method'] );
			$this->assertNoStoredSecret( $result );
		}

		public function test_secrets_sent_in_the_request_are_not_echoed_either() {
			$result = ReconnectHandler::handleProfileReconnect( 'facebook', array( 'id' => 'fb-1', 'app_secret' => 'from-request' ) );

			$this->assertStringNotContainsString( 'from-request', json_encode( $result ) );
		}

		// ── Server-side lookup for the authorisation step ────────────────────────

		public function test_a_manual_reconnect_reads_the_stored_credentials() {
			$this->assertSame(
				array( 'app_id' => 'fb-app', 'app_secret' => 'fb-secret' ),
				ReconnectHandler::app_credentials( 'facebook', array( 'id' => 'fb-1' ) )
			);
			$this->assertSame(
				array( 'app_id' => 'fb-app', 'app_secret' => 'fb-secret' ),
				ReconnectHandler::app_credentials( 'facebook', array( '__id' => 'fb-entry-1' ) )
			);
		}

		public function test_an_unknown_profile_has_no_credentials() {
			$this->assertNull( ReconnectHandler::app_credentials( 'facebook', array( 'id' => 'nope' ) ) );
			$this->assertNull( ReconnectHandler::app_credentials( 'not-a-platform', array( 'id' => 'fb-1' ) ) );
		}

		public function test_credential_platforms_are_never_looked_up() {
			// Their connect step echoes the pair back, so a lookup would leak it.
			$this->assertNull( ReconnectHandler::app_credentials( 'bluesky', array( 'id' => 'bs-1' ) ) );
			$this->assertNull( ReconnectHandler::app_credentials( 'mastodon', array( 'id' => 'ma-1' ) ) );
		}

		public function test_the_request_names_the_profile_being_reconnected() {
			$this->assertNull( SocialProfile::reconnect_target( array() ) );
			$this->assertNull( SocialProfile::reconnect_target( array( 'reconnectProfileId' => '', 'reconnectProfileUid' => '' ) ) );
			$this->assertSame(
				array( 'id' => 'fb-1', '__id' => 'fb-entry-1' ),
				SocialProfile::reconnect_target( array( 'reconnectProfileId' => 'fb-1', 'reconnectProfileUid' => 'fb-entry-1' ) )
			);
		}

		// ── Callback step ────────────────────────────────────────────────────────

		public function test_the_callback_response_drops_app_secret_at_any_depth() {
			$response = array(
				'success'  => true,
				'data'     => array( 'app_id' => 'fb-app', 'app_secret' => 'fb-secret', 'access_token' => 'user-token' ),
				'profiles' => array(
					(object) array( 'id' => 'p1', 'app_secret' => 'fb-secret', 'access_token' => 'page-token' ),
				),
			);

			$public = SocialProfile::without_app_secret( $response );

			$this->assertStringNotContainsString( 'fb-secret', json_encode( $public ) );
			// The tokens the reconnect needs to finish are left alone.
			$this->assertSame( 'user-token', $public['data']['access_token'] );
			$this->assertSame( 'page-token', $public['profiles'][0]->access_token );
		}
	}
}
