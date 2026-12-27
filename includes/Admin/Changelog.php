<?php

namespace WPSP\Admin;

/**
 * Release notes for the Changelog page and the "What's new" panel, read from
 * the `== Changelog ==` section of readme.txt so there is one source of truth.
 *
 * @since 5.5.0
 */
class Changelog
{
    /**
     * Releases shown in the admin; older ones stay on wordpress.org.
     */
    const LIMIT = 20;

    /**
     * Releases from this plugin's readme.txt.
     *
     * @return array[] See parse().
     */
    public static function releases()
    {
        $file = WPSP_ROOT_DIR_PATH . 'readme.txt';
        if (!is_readable($file)) {
            return [];
        }
        $text = (string) file_get_contents($file);

        return self::parse($text, self::LIMIT);
    }

    /**
     * Turn readme.txt text into releases, newest first as the readme lists them.
     *
     * A release heading is `= 5.4.2 - 2026-12-22 =`; each `- ` or `* ` line under
     * it is one entry. `Added:`, `Improved:` and `Fixed:` prefixes become the
     * entry type; any other line is `other`.
     *
     * @param string $text  Whole readme.txt.
     * @param int    $limit Most releases to return; 0 for all.
     * @return array[] [ [ 'version' => '5.4.2', 'date' => '2026-12-22', 'items' => [ [ 'type' => 'fixed', 'text' => '…' ] ] ] ]
     */
    public static function parse($text, $limit = 0)
    {
        $text = str_replace(["\r\n", "\r"], "\n", (string) $text);
        if (!preg_match('/^==\s*Changelog\s*==\s*$/mi', $text, $match, PREG_OFFSET_CAPTURE)) {
            return [];
        }
        $section = substr($text, $match[0][1] + strlen($match[0][0]));
        // The section ends at the next `== Heading ==`.
        if (preg_match('/^==[^=].*==\s*$/m', $section, $next, PREG_OFFSET_CAPTURE)) {
            $section = substr($section, 0, $next[0][1]);
        }

        $releases = [];
        $current  = null;
        foreach (explode("\n", $section) as $line) {
            $line = trim($line);
            if ('' === $line) {
                continue;
            }
            if (preg_match('/^=\s*(.+?)\s*=$/', $line, $heading)) {
                if (null !== $current) {
                    $releases[] = $current;
                    if ($limit > 0 && count($releases) >= $limit) {
                        $current = null;
                        break;
                    }
                }
                $parts   = preg_split('/\s+[-–]\s+/u', $heading[1], 2);
                $current = [
                    'version' => trim($parts[0]),
                    'date'    => isset($parts[1]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($parts[1])) ? trim($parts[1]) : '',
                    'items'   => [],
                ];
                continue;
            }
            if (null === $current || !preg_match('/^[-*]\s+(.+)$/', $line, $entry)) {
                continue;
            }
            $item = ['type' => 'other', 'text' => trim($entry[1])];
            if (preg_match('/^(Added|Improved|Fixed)\s*:\s*(.+)$/i', $item['text'], $typed)) {
                $item = ['type' => strtolower($typed[1]), 'text' => trim($typed[2])];
            }
            $current['items'][] = $item;
        }
        if (null !== $current) {
            $releases[] = $current;
        }

        return $releases;
    }
}
