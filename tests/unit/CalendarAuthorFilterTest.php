<?php
/**
 * Unit tests for the Calendar's author filter: which authors a calendar request may show.
 *
 * @package WPScheduledPosts
 */

namespace WPSP\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use WPSP\Admin\Calendar;
use WPSP\Tests\Stubs\CapStore;
use WPSP\Tests\Stubs\FakeRequest;
use WPSP\Tests\Stubs\UserStore;

require_once dirname( __DIR__ ) . '/stubs/cron-health-functions.php';

class CalendarAuthorFilterTest extends TestCase {

	/** @var Calendar */
	private $calendar;

	protected function setUp(): void {
		parent::setUp();
		CapStore::reset();
		$this->calendar = ( new ReflectionClass( Calendar::class ) )->newInstanceWithoutConstructor();
	}

	private function authors( $author = null ) {
		$params = null === $author ? array() : array( 'author' => $author );
		return $this->calendar->get_author_filter( new FakeRequest( $params ) );
	}

	public function test_author_sees_only_their_own_posts_whatever_they_ask_for() {
		UserStore::login( 3, 'author' );
		CapStore::grant( 'edit_posts' );
		$this->assertSame( array( 3 ), $this->authors() );
		$this->assertSame( array( 3 ), $this->authors( array( 1, 4 ) ) );
	}

	public function test_editor_without_a_filter_sees_everyone() {
		UserStore::login( 4, 'editor' );
		CapStore::grant( 'edit_posts', 'edit_others_posts' );
		$this->assertSame( array(), $this->authors() );
		$this->assertSame( array(), $this->authors( array() ) );
		$this->assertSame( array(), $this->authors( '' ) );
	}

	public function test_editor_gets_the_authors_they_picked_as_ids() {
		UserStore::login( 4, 'editor' );
		CapStore::grant( 'edit_posts', 'edit_others_posts' );
		$this->assertSame( array( 3, 1 ), $this->authors( array( 3, '1', 'x', 0, 3 ) ) );
		$this->assertSame( array( 3, 1 ), $this->authors( '3,1' ) );
	}
}
