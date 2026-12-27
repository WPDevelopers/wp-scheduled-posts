<?php

namespace WPSP\Admin;

/**
 * Keeps other plugins' admin notices off the SchedulePress screens.
 *
 * On a SchedulePress page every callback on the notice hooks is checked, and
 * the ones whose code lives outside SchedulePress (this plugin and
 * wp-scheduled-posts-pro) are removed before the hooks run. Notices on every
 * other admin page are left alone.
 */
class NoticeFilter
{
    const HOOKS = ['admin_notices', 'all_admin_notices', 'user_admin_notices', 'network_admin_notices'];

    public function __construct()
    {
        // in_admin_header runs right before the notice hooks fire.
        add_action('in_admin_header', [$this, 'filter'], PHP_INT_MAX);
    }

    /**
     * True on the SchedulePress dashboard, settings and calendar pages.
     *
     * @param string $page The `page` query argument.
     */
    public static function is_plugin_page($page)
    {
        return is_string($page) && 0 === strpos($page, WPSP_SETTINGS_SLUG);
    }

    public function filter()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check.
        $page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
        if (! self::is_plugin_page($page)) {
            return;
        }
        global $wp_filter;
        $dirs = self::own_dirs();
        foreach (self::HOOKS as $hook) {
            if (empty($wp_filter[$hook]) || ! is_object($wp_filter[$hook])) {
                continue;
            }
            foreach ($wp_filter[$hook]->callbacks as $priority => $callbacks) {
                foreach ($callbacks as $entry) {
                    $callback = $entry['function'];
                    /**
                     * Whether a notice callback may show on SchedulePress pages.
                     *
                     * @param bool     $keep     True when the callback's code is SchedulePress's own.
                     * @param callable $callback The notice callback.
                     * @param string   $hook     The notice hook.
                     */
                    $keep = apply_filters('wpsp_keep_admin_notice', self::is_own_callback($callback, $dirs), $callback, $hook);
                    if (! $keep) {
                        remove_action($hook, $callback, $priority);
                    }
                }
            }
        }
    }

    /**
     * Directories whose code counts as SchedulePress's own.
     *
     * @return string[]
     */
    public static function own_dirs()
    {
        $dirs = [wp_normalize_path(WPSP_ROOT_DIR_PATH)];
        if (defined('WPSP_PRO_PLUGIN_FILE')) {
            $dirs[] = wp_normalize_path(dirname(WPSP_PRO_PLUGIN_FILE) . '/');
        } else {
            $dirs[] = wp_normalize_path(dirname(rtrim(WPSP_ROOT_DIR_PATH, '/\\')) . '/wp-scheduled-posts-pro/');
        }
        return $dirs;
    }

    /**
     * Whether a callback is defined in one of the given directories.
     *
     * A callback whose source file cannot be found (a PHP internal, or a name
     * that no longer resolves) counts as foreign.
     *
     * @param mixed    $callback
     * @param string[] $dirs Normalised directory paths with a trailing slash.
     */
    public static function is_own_callback($callback, array $dirs)
    {
        $file = self::callback_file($callback);
        if (! $file) {
            return false;
        }
        $file = str_replace('\\', '/', $file);
        foreach ($dirs as $dir) {
            $dir = rtrim(str_replace('\\', '/', $dir), '/') . '/';
            if (0 === strpos($file, $dir)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param mixed $callback
     * @return string|false
     */
    private static function callback_file($callback)
    {
        try {
            if (is_string($callback) && false !== strpos($callback, '::')) {
                $callback = explode('::', $callback, 2);
            }
            if (is_array($callback) && 2 === count($callback)) {
                $reflection = new \ReflectionMethod($callback[0], $callback[1]);
            } elseif ($callback instanceof \Closure || (is_string($callback) && function_exists($callback))) {
                $reflection = new \ReflectionFunction($callback);
            } elseif (is_object($callback) && method_exists($callback, '__invoke')) {
                $reflection = new \ReflectionMethod($callback, '__invoke');
            } else {
                return false;
            }
            return $reflection->getFileName();
        } catch (\ReflectionException $e) {
            return false;
        }
    }
}
