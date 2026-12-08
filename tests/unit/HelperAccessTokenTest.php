<?php
/**
 * Unit tests for Helper::get_access_token(): an expired LinkedIn or Pinterest
 * token is renewed through ReconnectHandler::renew() at share time.
 *
 * @package WPScheduledPosts
 */

namespace WPSP\Tests\Unit;

// Shares the token-service stub that file defines in the WPSP\Social namespace.
require_once __DIR__ . '/ReconnectMaintenanceTest.php';

use PHPUnit\Framework\TestCase;
use WPSP\Helper;
use WPSP\Tests\Stubs\HttpStore;
use WPSP\Tests\Stubs\OptionStore;

if ( ! defined( 'WPSCP_FACEBOOK_OPTION_NAME' ) ) {
	define( 'WPSCP_FACEBOOK_OPTION_NAME', 'facebook_profile_list' );
}
if ( ! defined( 'WPSCP_TWITTER_OPTION_NAME' ) ) {
	define( 'WPSCP_TWITTER_OPTION_NAME', 'twitter_profile_list' );
}
if ( ! defined( 'WPSCP_LINKEDIN_OPTION_NAME' ) ) {
	define( 'WPSCP_LINKEDIN_OPTION_NAME', 'linkedin_profile_list' );
}
if ( ! defined( 'WPSCP_PINTEREST_OPTION_NAME' ) ) {
	define( 'WPSCP_PINTEREST_OPTION_NAME', 'pinterest_profile_list' );
}

class HelperAccessTokenTest extends TestCase {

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
		HttpStore::reset();
		FakeTokenServer::reset();
	}

	/** A LinkedIn profile connected through the shared app; its access token expired an hour ago. */
	private function expired_person( $refresh_token, $redirect = null ) {
		return array(
			'id'            => 'li-person',
			'type'          => 'person',
			'status'        => true,
			'access_token'  => 'acme-access-0',
			'refresh_token' => $refresh_token,
			'expires_in'    => time() - 3600,
			'rt_expires_in' => time() + 30 * 86400,
			'redirectURI'   => null === $redirect ? WPSP_SOCIAL_OAUTH2_TOKEN_MIDDLEWARE_DEV : $redirect,
		);
	}

	private function seed( array $profiles ) {
		OptionStore::seed( self::OPTION_NAME, json_encode( array( 'linkedin_profile_list' => $profiles ) ) );
	}

	private function stored() {
		$settings = json_decode( OptionStore::get( self::OPTION_NAME ), true );
		return $settings['linkedin_profile_list'][0];
	}

	public function test_an_expired_token_is_renewed_by_post_and_the_new_one_is_used_and_saved() {
		FakeTokenServer::$live = array( 'acme-refresh-0' => 'acme' );
		$this->seed( array( $this->expired_person( 'acme-refresh-0' ) ) );

		$token = Helper::get_access_token( 'linkedin', 0 );

		$this->assertSame( 'acme-access-1', $token );
		$this->assertSame( array( 'acme-refresh-0' ), FakeTokenServer::$requests );
		$this->assertSame( array(), HttpStore::$requests, 'No GET request carries the refresh token any more.' );
		$stored = $this->stored();
		$this->assertSame( 'acme-access-1', $stored['access_token'] );
		$this->assertSame( 'acme-refresh-1', $stored['refresh_token'] );
		$this->assertGreaterThan( time(), $stored['expires_in'] );
	}

	public function test_a_refused_renewal_keeps_the_old_token_and_does_not_blank_it() {
		$this->seed( array( $this->expired_person( 'revoked-refresh' ) ) );

		$token = Helper::get_access_token( 'linkedin', 0 );

		$this->assertSame( 'acme-access-0', $token );
		$this->assertSame( 'acme-access-0', $this->stored()['access_token'] );
	}

	public function test_a_token_that_is_still_valid_sends_nothing() {
		$profile               = $this->expired_person( 'acme-refresh-0' );
		$profile['expires_in'] = time() + 3600;
		$this->seed( array( $profile ) );

		$this->assertSame( 'acme-access-0', Helper::get_access_token( 'linkedin', 0 ) );
		$this->assertSame( array(), FakeTokenServer::$requests );
		$this->assertSame( array(), HttpStore::$requests );
	}

	public function test_an_expired_refresh_token_sends_nothing() {
		$profile                  = $this->expired_person( 'acme-refresh-0' );
		$profile['rt_expires_in'] = time() - 60;
		$this->seed( array( $profile ) );

		$this->assertSame( 'acme-access-0', Helper::get_access_token( 'linkedin', 0 ) );
		$this->assertSame( array(), FakeTokenServer::$requests );
	}

	public function test_the_stored_redirect_url_is_not_requested_directly() {
		FakeTokenServer::$live = array( 'acme-refresh-0' => 'acme' );
		$this->seed( array( $this->expired_person( 'acme-refresh-0', 'https://elsewhere.example/collect.php' ) ) );

		Helper::get_access_token( 'linkedin', 0 );

		$this->assertSame( array(), HttpStore::$requests, 'The stored URL is never requested.' );
	}

	public function test_an_unknown_profile_returns_the_fallback() {
		$this->seed( array() );

		$this->assertSame( 'fallback', Helper::get_access_token( 'linkedin', 3, 'fallback' ) );
	}
}
