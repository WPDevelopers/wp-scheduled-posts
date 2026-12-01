<?php

namespace WPSP\Admin;

/**
 * SchedulePress screens (Dashboard, Settings, Calendar and each post type's
 * Calendar) show SchedulePress notices only: free and Pro. Other plugins' and
 * core's notices still show on every other admin screen.
 *
 * A notice belongs to SchedulePress when the code that prints it lives in this
 * plugin's folder or in wp-scheduled-posts-pro's. The one exception is the
 * WPDeveloper review/upsell notice library: it is shared by several plugins and
 * prints whichever plugin's notice is next in line, so on our screens it is
 * swapped for one that prints SchedulePress's notice only.
 */
class ScreenNotices
{
    const HOOKS = ['admin_notices', 'all_admin_notices', 'network_admin_notices', 'user_admin_notices'];

    /** The shared library skips every plugin's notice while this is set. */
    const SHARED_PAUSE_KEY = 'wpnotice_priority_time_expired';

    const SHARED_LIBRARY = 'PriyoMukul\\WPNotice\\Utils\\CacheBank';

    const SHARED_ACCOUNT = 'PriyoMukul\\WPNotice\\Notices';

    /** The id SchedulePress registers in the shared library (see Admin::admin_notice()). */
    const SHARED_ACCOUNT_ID = 'schedulepress';

    /**
     * SchedulePress's own account in the shared notice library.
     *
     * @var \PriyoMukul\WPNotice\Notices|null
     */
    private $notices;

    public function __construct($notices = null)
    {
        $this->notices = $notices;
        // in_admin_header runs right before the notice hooks fire; last so every plugin has added its own
        add_action('in_admin_header', [$this, 'filter'], PHP_INT_MAX);
    }

    public function filter()
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || !self::is_plugin_screen($screen->id)) {
            return;
        }

        global $wp_filter;
        $own_dirs = self::own_dirs();

        foreach (self::HOOKS as $hook) {
            if (empty($wp_filter[$hook]) || !isset($wp_filter[$hook]->callbacks)) {
                continue;
            }
            foreach (self::foreign_callbacks($wp_filter[$hook]->callbacks, $own_dirs) as $item) {
                /**
                 * Keep a notice that is not SchedulePress's on SchedulePress screens.
                 *
                 * @param bool     $keep     False.
                 * @param callable $callback What prints the notice.
                 * @param string   $hook     admin_notices, all_admin_notices, ...
                 */
                if (apply_filters('wpsp_keep_admin_notice', false, $item['function'], $hook)) {
                    continue;
                }
                remove_action($hook, $item['function'], $item['priority']);
            }
        }

        $this->replace_shared_library();
    }

    /**
     * Toplevel_page_schedulepress, schedulepress_page_schedulepress-dashboard,
     * posts_page_schedulepress-post (a post type's Calendar), ...
     */
    public static function is_plugin_screen($screen_id)
    {
        if (!is_string($screen_id) || $screen_id === '') {
            return false;
        }

        return (bool) preg_match('/_page_' . preg_quote(WPSP_SETTINGS_SLUG, '/') . '(-[a-z0-9_-]+)?$/', $screen_id);
    }

    /**
     * @param array    $callbacks WP_Hook::$callbacks: priority => [id => ['function' => ..., ...]].
     * @param string[] $own_dirs  Normalized plugin folders, with a trailing slash.
     * @return array<int, array{priority: int, function: mixed}> The callbacks that are not SchedulePress's.
     */
    public static function foreign_callbacks(array $callbacks, array $own_dirs)
    {
        $foreign = [];
        foreach ($callbacks as $priority => $items) {
            foreach ((array) $items as $item) {
                if (!isset($item['function'])) {
                    continue;
                }
                if (!self::is_own_callback($item['function'], $own_dirs)) {
                    $foreign[] = ['priority' => $priority, 'function' => $item['function']];
                }
            }
        }

        return $foreign;
    }

    public static function is_own_callback($callback, array $own_dirs)
    {
        // shared library: may print another plugin's notice even when loaded from our folder
        if (is_array($callback) && isset($callback[0]) && is_a($callback[0], self::SHARED_LIBRARY, true)) {
            return false;
        }
        // one plugin's account in that library (older versions hook it directly)
        if (is_array($callback) && isset($callback[0]) && is_a($callback[0], self::SHARED_ACCOUNT)) {
            return $callback[0]->app === self::SHARED_ACCOUNT_ID;
        }

        $file = self::callback_file($callback);
        if ($file === '') {
            return false;
        }
        $file = self::normalize($file);

        foreach ($own_dirs as $dir) {
            if ($dir !== '' && strpos($file, $dir) === 0) {
                return true;
            }
        }

        return false;
    }

    /** The file that defines the callback, '' when it cannot be told. */
    public static function callback_file($callback)
    {
        try {
            if ($callback instanceof \Closure) {
                $reflection = new \ReflectionFunction($callback);
            } elseif (is_string($callback)) {
                $reflection = strpos($callback, '::') !== false
                    ? new \ReflectionMethod($callback)
                    : new \ReflectionFunction($callback);
            } elseif (is_array($callback) && count($callback) === 2 && isset($callback[0], $callback[1]) && is_string($callback[1])) {
                $reflection = new \ReflectionMethod($callback[0], $callback[1]);
            } elseif (is_object($callback) && method_exists($callback, '__invoke')) {
                $reflection = new \ReflectionMethod($callback, '__invoke');
            } else {
                return '';
            }
        } catch (\ReflectionException $e) {
            return '';
        }

        $file = $reflection->getFileName();

        return is_string($file) ? $file : '';
    }

    /** @return string[] */
    public static function own_dirs()
    {
        $dirs = [];
        foreach (['WPSP_ROOT_DIR_PATH', 'WPSP_PRO_ROOT_PATH'] as $constant) {
            if (!defined($constant)) {
                continue;
            }
            $dir = constant($constant);
            $real = realpath($dir);
            foreach (array_unique([$dir, $real ?: $dir]) as $path) {
                $dirs[] = rtrim(self::normalize($path), '/') . '/';
            }
        }

        return array_values(array_unique($dirs));
    }

    private static function normalize($path)
    {
        return function_exists('wp_normalize_path') ? wp_normalize_path($path) : str_replace('\\', '/', $path);
    }

    /**
     * The shared library was removed above; print SchedulePress's notice from it,
     * with the dismiss script it needs.
     */
    private function replace_shared_library()
    {
        global $wp_filter;
        if (!empty($wp_filter['admin_footer']) && isset($wp_filter['admin_footer']->callbacks)) {
            foreach ($wp_filter['admin_footer']->callbacks as $priority => $items) {
                foreach ((array) $items as $item) {
                    if (isset($item['function'][0]) && is_array($item['function']) && is_a($item['function'][0], self::SHARED_LIBRARY)) {
                        remove_action('admin_footer', $item['function'], $priority);
                    }
                }
            }
        }

        if (!$this->notices || !method_exists($this->notices, 'notices')) {
            return;
        }
        add_action('admin_notices', [$this, 'print_own_shared_notice']);
        add_action('admin_footer', [$this, 'print_own_shared_script']);
    }

    public function print_own_shared_notice()
    {
        if (!get_transient(self::SHARED_PAUSE_KEY)) {
            $this->notices->notices();
        }
    }

    public function print_own_shared_script()
    {
        if (!get_transient(self::SHARED_PAUSE_KEY)) {
            $this->notices->scripts();
        }
    }
}
