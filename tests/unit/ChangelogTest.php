<?php
/**
 * The Changelog page reads readme.txt; these pin how a release is read.
 *
 * @package WPScheduledPosts
 */

namespace WPSP\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPSP\Admin\Changelog;

if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__, 2) . '/');
}

class ChangelogTest extends TestCase
{
    const README = "=== SchedulePress ===\n\n== Description ==\n= Not a release =\n- not an entry\n\n== Changelog ==\n\n"
        . "= 5.4.2 - 2026-12-22 =\n- Improved: X logo everywhere.\n- Fixed: Facebook preview.\n- Few minor bug fixes & improvements\n\n"
        . "= 5.4.1 - 2026-12-01 =\r\n* Added: MCP sign-in.\r\n\r\n"
        . "= 5.4.0 =\n- fixed: lower-case prefix.\n\n"
        . "== Upgrade Notice ==\n= 6.0 =\n- not a release either\n";

    public function test_reads_only_the_changelog_section()
    {
        $releases = Changelog::parse(self::README);

        $this->assertSame(['5.4.2', '5.4.1', '5.4.0'], array_column($releases, 'version'));
    }

    public function test_entries_get_their_type_and_lose_the_prefix()
    {
        $items = Changelog::parse(self::README)[0]['items'];

        $this->assertSame(['type' => 'improved', 'text' => 'X logo everywhere.'], $items[0]);
        $this->assertSame(['type' => 'fixed', 'text' => 'Facebook preview.'], $items[1]);
        $this->assertSame(['type' => 'other', 'text' => 'Few minor bug fixes & improvements'], $items[2]);
    }

    public function test_windows_line_endings_star_bullets_and_lower_case_prefixes()
    {
        $releases = Changelog::parse(self::README);

        $this->assertSame([['type' => 'added', 'text' => 'MCP sign-in.']], $releases[1]['items']);
        $this->assertSame('fixed', $releases[2]['items'][0]['type']);
    }

    public function test_date_is_empty_when_the_heading_has_none()
    {
        $releases = Changelog::parse(self::README);

        $this->assertSame('2026-12-22', $releases[0]['date']);
        $this->assertSame('', $releases[2]['date']);
    }

    public function test_limit_keeps_the_newest_releases()
    {
        $this->assertSame(['5.4.2', '5.4.1'], array_column(Changelog::parse(self::README, 2), 'version'));
    }

    public function test_no_changelog_section_gives_no_releases()
    {
        $this->assertSame([], Changelog::parse("=== SchedulePress ===\n= 1.0 =\n- Added: thing\n"));
    }

    public function test_the_shipped_readme_parses()
    {
        $releases = Changelog::parse((string) file_get_contents(dirname(__DIR__, 2) . '/readme.txt'), 3);

        $this->assertCount(3, $releases);
        $this->assertSame(1, preg_match('/^\d+\.\d+\.\d+$/', $releases[0]['version']));
        $this->assertNotEmpty($releases[0]['items']);
    }
}
