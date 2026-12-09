<?php
/**
 * Unit tests for the one-profile-per-network rule in Free and the hooks an
 * add-on uses to lift it:
 * - Helper::get_social_profile() and the wpsp_social_share_profiles filter;
 * - Helper::can_add_social_profile() and the wpsp_social_can_add_profile filter;
 * - Settings::limit_profile_lists(), the guard on the settings save;
 * - InstantShare::find_profile_key(), the Share Now profile lookup.
 *
 * @package WPScheduledPosts
 */

namespace WPSP\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use WPSP\API\Settings;
use WPSP\Helper;
use WPSP\Social\InstantShare;
use WPSP\Tests\Stubs\HookStore;
use WPSP\Tests\Stubs\OptionStore;

class SocialShareProfilesTest extends TestCase {

	const OPTION_NAME = 'wpsp_settings_v5';

	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();
		if ( ! defined( 'WPSP_SETTINGS_NAME' ) ) {
			define( 'WPSP_SETTINGS_NAME', self::OPTION_NAME );
		}
	}

	protected function setUp(): void {
		parent::setUp();
		HookStore::reset();
		OptionStore::reset();
		$this->seed(
			array(
				'facebook_profile_list' => array(
					array( 'id' => 'a', 'name' => 'Disabled', 'status' => false ),
					array( 'id' => 'b', 'name' => 'First active', 'status' => true ),
					array( 'id' => 'c', 'name' => 'Second active', 'status' => true ),
				),
			)
		);
	}

	protected function tearDown(): void {
		HookStore::reset();
		OptionStore::reset();
		parent::tearDown();
	}

	private function seed( array $settings ) {
		OptionStore::seed( self::OPTION_NAME, json_encode( $settings ) );
	}

	private function ids( array $profiles ) {
		return array_map(
			function ( $profile ) {
				return $profile->id;
			},
			$profiles
		);
	}

	// get_social_profile()

	public function test_free_shares_to_the_first_active_profile_at_its_stored_position() {
		$this->assertSame( array( 1 => 'b' ), $this->ids( Helper::get_social_profile( 'facebook_profile_list' ) ) );
	}

	public function test_the_share_filter_gets_every_profile_with_stored_positions() {
		$seen = null;
		add_filter(
			'wpsp_social_share_profiles',
			function ( $share, $list_key, $all ) use ( &$seen ) {
				$seen = array( $list_key, $this->ids( $all ) );
				return $all;
			}
		);

		$this->assertSame( array( 'a', 'b', 'c' ), $this->ids( Helper::get_social_profile( 'facebook_profile_list' ) ) );
		$this->assertSame( array( 'facebook_profile_list', array( 'a', 'b', 'c' ) ), $seen );
	}

	public function test_the_old_checkpoint_filter_no_longer_widens_sharing() {
		add_filter(
			'wpsp_social_profile_limit_checkpoint',
			function () {
				return true;
			}
		);

		$this->assertSame( array( 1 => 'b' ), $this->ids( Helper::get_social_profile( 'facebook_profile_list' ) ) );
	}

	public function test_selected_names_narrow_the_list_and_keep_positions() {
		$this->assertSame( array( 2 => 'c' ), $this->ids( Helper::get_social_profile( 'facebook_profile_list', array( 'Second active' ) ) ) );
	}

	public function test_a_filter_answer_that_is_not_a_list_shares_to_nobody() {
		add_filter(
			'wpsp_social_share_profiles',
			function () {
				return 'all';
			}
		);

		$this->assertSame( array(), Helper::get_social_profile( 'facebook_profile_list' ) );
	}

	public function test_a_missing_or_malformed_list_shares_to_nobody() {
		$this->assertSame( array(), Helper::get_social_profile( 'twitter_profile_list' ) );

		$this->seed( array( 'twitter_profile_list' => 'broken' ) );
		$this->assertSame( array(), Helper::get_social_profile( 'twitter_profile_list' ) );
	}

	public function test_free_skips_a_linkedin_page_and_shares_to_the_member() {
		$this->seed(
			array(
				'linkedin_profile_list' => array(
					array( 'id' => 'org', 'name' => 'Page', 'type' => 'organization', 'status' => true ),
					array( 'id' => 'me', 'name' => 'Member', 'type' => 'person', 'status' => true ),
				),
			)
		);
		$this->assertSame( array( 1 => 'me' ), $this->ids( Helper::get_social_profile( 'linkedin_profile_list' ) ) );
	}

	public function test_only_linkedin_pages_are_not_shareable() {
		$page = (object) array( 'id' => 'org', 'type' => 'organization' );
		$this->assertFalse( Helper::is_shareable_account( 'linkedin_profile_list', $page ) );
		$this->assertTrue( Helper::is_shareable_account( 'linkedin_profile_list', (object) array( 'id' => 'me', 'type' => 'person' ) ) );
		$this->assertTrue( Helper::is_shareable_account( 'linkedin_profile_list', (object) array( 'id' => 'old' ) ) );
		$this->assertTrue( Helper::is_shareable_account( 'facebook_profile_list', $page ) );
	}

	public function test_the_shareable_filter_lets_a_page_be_shared() {
		$this->seed(
			array(
				'linkedin_profile_list' => array(
					array( 'id' => 'org', 'name' => 'Page', 'type' => 'organization', 'status' => true ),
					array( 'id' => 'me', 'name' => 'Member', 'type' => 'person', 'status' => true ),
				),
			)
		);
		add_filter(
			'wpsp_social_shareable_account',
			function ( $shareable, $list_key, $profile ) {
				return $shareable || ( isset( $profile->type ) && 'organization' === $profile->type );
			},
			10,
			3
		);
		$this->assertSame( array( 0 => 'org' ), $this->ids( Helper::get_social_profile( 'linkedin_profile_list' ) ) );
	}

	public function test_a_list_saved_as_an_object_still_works() {
		OptionStore::seed( self::OPTION_NAME, '{"twitter_profile_list":{"3":{"id":"x","name":"X","status":true}}}' );

		$this->assertSame( array( 3 => 'x' ), $this->ids( Helper::get_social_profile( 'twitter_profile_list' ) ) );
	}

	// can_add_social_profile()

	public function test_a_profile_can_join_an_empty_network() {
		$this->assertTrue( Helper::can_add_social_profile( 'twitter' ) );
	}

	public function test_free_refuses_a_second_profile_on_every_network() {
		foreach ( array( 'facebook', 'instagram', 'medium', 'threads', 'bluesky', 'mastodon' ) as $platform ) {
			$this->seed( array( $platform . '_profile_list' => array( array( 'id' => 'p', 'status' => true ) ) ) );
			$this->assertFalse( Helper::can_add_social_profile( $platform ), $platform );
		}
	}

	public function test_the_add_filter_allows_more() {
		$args = null;
		add_filter(
			'wpsp_social_can_add_profile',
			function ( $allowed, $platform, $list ) use ( &$args ) {
				$args = array( $allowed, $platform, count( $list ) );
				return true;
			}
		);

		$this->assertTrue( Helper::can_add_social_profile( 'facebook' ) );
		$this->assertSame( array( false, 'facebook', 3 ), $args );
	}

	// Settings::limit_profile_lists()

	private function stored_list() {
		return array(
			'facebook_profile_list' => array(
				array( 'id' => 'a', 'status' => true ),
				array( 'id' => 'b', 'status' => true ),
				array( 'id' => 'c', 'status' => false ),
			),
		);
	}

	private function limit( array $stored, array $list, $key = 'facebook_profile_list' ) {
		$out = Settings::limit_profile_lists( $stored, array( $key => $list ) );
		return $out[ $key ];
	}

	public function test_profiles_already_saved_and_active_stay_as_they_are() {
		$list = $this->stored_list()['facebook_profile_list'];

		$this->assertSame( $list, $this->limit( $this->stored_list(), $list ) );
	}

	public function test_switching_on_another_profile_is_held_back_while_one_is_active() {
		$list           = $this->stored_list()['facebook_profile_list'];
		$list[2]['status'] = true;

		$this->assertFalse( $this->limit( $this->stored_list(), $list )[2]['status'] );
	}

	public function test_switching_one_off_and_another_on_is_allowed() {
		$stored = array(
			'facebook_profile_list' => array(
				array( 'id' => 'a', 'status' => true ),
				array( 'id' => 'c', 'status' => false ),
			),
		);
		$list   = array(
			array( 'id' => 'a', 'status' => false ),
			array( 'id' => 'c', 'status' => true ),
		);

		$this->assertSame( $list, $this->limit( $stored, $list ) );
	}

	public function test_a_new_profile_joins_an_empty_network_and_only_one() {
		$list = array(
			array( 'id' => 'p1', 'status' => true ),
			array( 'id' => 'p2', 'status' => true ),
		);

		$this->assertSame( array( array( 'id' => 'p1', 'status' => true ) ), $this->limit( array(), $list ) );
	}

	public function test_a_new_profile_is_dropped_while_the_network_has_one() {
		$list   = $this->stored_list()['facebook_profile_list'];
		$list[] = array( 'id' => 'new', 'status' => true );

		$this->assertSame( array( 'a', 'b', 'c' ), array_column( $this->limit( $this->stored_list(), $list ), 'id' ) );
	}

	public function test_removing_the_profile_and_adding_another_in_one_save_is_allowed() {
		$stored = array( 'twitter_profile_list' => array( array( 'id' => 'old', 'status' => true ) ) );
		$list   = array( array( 'id' => 'new', 'status' => true ) );

		$this->assertSame( $list, $this->limit( $stored, $list, 'twitter_profile_list' ) );
	}

	public function test_the_add_filter_lifts_the_save_guard() {
		add_filter(
			'wpsp_social_can_add_profile',
			function () {
				return true;
			}
		);
		$list   = $this->stored_list()['facebook_profile_list'];
		$list[] = array( 'id' => 'new', 'status' => true );

		$this->assertSame( $list, $this->limit( $this->stored_list(), $list ) );
	}

	public function test_other_settings_pass_through() {
		$out = Settings::limit_profile_lists( $this->stored_list(), array( 'title_length' => '45', 'facebook_profile_list' => 'x' ) );

		$this->assertSame( array( 'title_length' => '45', 'facebook_profile_list' => 'x' ), $out );
	}

	// InstantShare::find_profile_key()

	private function find( $profiles, $profile_id, $platform_key, $fields = array( 'id' ) ) {
		$class  = new ReflectionClass( InstantShare::class );
		$method = $class->getMethod( 'find_profile_key' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		return $method->invoke( $class->newInstanceWithoutConstructor(), $profiles, $profile_id, $platform_key, $fields );
	}

	private function profiles() {
		return array(
			1 => (object) array( 'id' => 'b', '__id' => 'urn-b' ),
			2 => (object) array( 'id' => 'c', '__id' => 'urn-c' ),
		);
	}

	public function test_the_profile_is_found_by_id_at_its_stored_position() {
		$this->assertSame( 2, $this->find( $this->profiles(), 'c', '' ) );
	}

	public function test_an_unknown_profile_is_refused_not_swapped_for_the_first() {
		$this->assertNull( $this->find( $this->profiles(), 'zzz', '' ) );
		$this->assertNull( $this->find( $this->profiles(), '', '0' ) );
	}

	public function test_without_an_id_the_given_position_is_used() {
		$this->assertSame( 1, $this->find( $this->profiles(), '', '1' ) );
	}

	public function test_the_given_position_wins_when_two_entries_share_an_id() {
		$profiles = array(
			0 => (object) array( 'id' => 'acct' ),
			1 => (object) array( 'id' => 'acct' ),
		);

		$this->assertSame( 1, $this->find( $profiles, 'acct', '1' ) );
	}

	public function test_another_id_field_can_be_searched() {
		$this->assertSame( 2, $this->find( $this->profiles(), 'urn-c', '', array( '__id', 'id' ) ) );
	}
}
