<?php
/*
 * Plugin Name: SchedulePress
 * Description: Automate your content workflow with SchedulePress. Take a quick glance at your content planning with Schedule Calendar, Dashboard widget & Sitewide admin bar. Instantly share your posts on social media platforms such as Facebook, Twitter & many more.
 * Version: 5.4.1
 * Author: WPDeveloper
 * Author URI: https://wpdeveloper.com
 * License: GPLv3 or later
 * License URI: http://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: wp-scheduled-posts
 */

if (!defined('ABSPATH')) exit;

// Matches "Requires PHP" in readme.txt; the code uses PHP 7.3+ syntax.
if ( ! version_compare( PHP_VERSION, '7.4', '>=' ) ) {
	add_action( 'admin_notices', 'wpsp_fail_php_version', 51 );
	return;
}
else {
	if (file_exists(dirname(__FILE__) . '/vendor/autoload.php')) {
		require_once dirname(__FILE__) . '/vendor/autoload.php';
	}
	// Loaded here rather than through Composer's `files` autoload. That autoload
	// runs in any PHP process that pulls in vendor/autoload.php, including the
	// PHPUnit binary, where functions.php hit its `exit` guard and killed the
	// run before PHPUnit printed anything -- a green exit 0 with zero tests.
	require_once dirname(__FILE__) . '/includes/functions.php';

	/**
	 * Bundled AI building blocks (the WordPress Abilities API).
	 *
	 * Loaded through the Jetpack Autoloader so that if the same library is also
	 * shipped by another plugin — or lands in WordPress core — the newest copy
	 * wins and loads once, with no fatal class collisions. This lets
	 * SchedulePress serve its MCP endpoint out of the box, without requiring the
	 * standalone Abilities API plugin.
	 *
	 * Guarded on PHP 7.4: the Abilities API requires it, while this plugin still
	 * boots on 7.2. On an older PHP the MCP layer simply never loads and the
	 * rest of the plugin is unaffected.
	 */
	if (version_compare(PHP_VERSION, '7.4', '>=')) {
		$wpsp_mcp_runtime = dirname(__FILE__) . '/dependencies/vendor/autoload_packages.php';
		if (is_readable($wpsp_mcp_runtime)) {
			require_once $wpsp_mcp_runtime;
		}
		unset($wpsp_mcp_runtime);
	}

	// Plugin Start
	WPSP_Start();
}


final class WPSP
{
	private $installer;
	private $assets;
	private $admin;
	private $email;
	private $social;
	private $api;
	private $mcp;
	private $abilities;
	private $basename = 'wp-scheduled-posts-pro/wp-scheduled-posts-pro.php';

	private function __construct()
	{
		$this->define_constants();
		add_action('admin_init', function () {
			// Only nags about a Pro that is actually running: an inactive copy
			// sitting in the plugins folder is not serving anything.
			if (\WPSP\Helper::pro_needs_update(defined('WPSP_PRO_VERSION') ? WPSP_PRO_VERSION : null)) {
				add_action('admin_notices', [$this, 'wpsp_fail_pro_version'], 52);
			}

			if ($this->check_pro_compatibility()) {
				if (!is_plugin_active($this->basename) && $this->check_pro_compatibility('4.3.3', '=')) {
					if (!get_option('wpsp_activated_pro_once')) {
						activate_plugins($this->basename);
						add_option('wpsp_activated_pro_once', true, false);
					}
				}
			}
			$this->set_global_settings();
		});

		register_activation_hook(__FILE__, [$this, 'activate']);
		register_deactivation_hook(__FILE__, [$this, 'deactivate']);
		$this->installer = new WPSP\Installer();
		$this->getMCP();
		add_action('init', [$this, 'init_plugin']);
		add_action('wp_loaded', [$this, 'run_migrator']);
		add_action('init', [$this, 'load_calendar']);
		add_filter('jwt_auth_whitelist', array($this, 'whitelist_API'));
	}

	public static function init()
	{
		static $instance = false;

		if (!$instance) {
			$instance = new self();
		}

		return $instance;
	}
	public function define_constants()
	{
		/**
		 * Defines CONSTANTS for Whole plugins.
		 */
		define('WPSP_VERSION', '5.4.1');
		/**
		 * Oldest SchedulePress Pro this release can hand its Pro-only features to.
		 *
		 * Bump this — not the version check itself — whenever a feature moves out
		 * of free. Anything older keeps working, it just cannot serve what it no
		 * longer has the code for, which is what the admin notice explains.
		 */
		define('WPSP_MIN_PRO_VERSION', '5.3.5');
		define('WPSP_SETTINGS_NAME_OLD', 'wpsp_settings');
		define('WPSP_SETTINGS_NAME', 'wpsp_settings_v5');
		define('WPSP_PLUGIN_FILE', __FILE__);
		define('WPSP_PLUGIN_BASENAME', plugin_basename(__FILE__));
		define('WPSP_PLUGIN_SLUG', 'wp-scheduled-posts');
		define('WPSP_SETTINGS_SLUG', 'schedulepress');
		define('WPSP_PLUGIN_ROOT_URI', plugins_url("/", __FILE__));
		define('WPSP_PLUGIN_ROOT_PATH', plugin_basename(dirname(__FILE__)));
		define('WPSP_ADMIN_URL', WPSP_PLUGIN_ROOT_URI . 'includes/Admin/');
		define('WPSP_ROOT_DIR_PATH', plugin_dir_path(__FILE__));
		define('WPSP_INCLUDES_DIR_PATH', WPSP_ROOT_DIR_PATH . 'includes/');
		define('WPSP_VIEW_DIR_PATH', WPSP_ROOT_DIR_PATH . 'views/');
		define('WPSP_ASSETS_DIR_PATH', WPSP_ROOT_DIR_PATH . 'assets/');
		define('WPSP_ASSETS_URI', WPSP_PLUGIN_ROOT_URI . 'assets/');
		define('WPSCP_ADMIN_DIR_PATH', WPSP_ROOT_DIR_PATH . '/includes/Admin/');
		// Midleware
		define('WPSP_SOCIAL_OAUTH2_TOKEN_MIDDLEWARE', 'https://api.schedulepress.com/callback.php');
		define('WPSP_SOCIAL_OAUTH2_TOKEN_MIDDLEWARE_DEV', 'https://devapi.schedulepress.com/v2/callback.php');
		define('WPSP_SOCIAL_OAUTH2_PINTEREST_APP_ID', '1478596');
		define('WPSP_SOCIAL_OAUTH2_LINKEDIN_APP_ID', '77nbfvpkganvt6');

	}

	public function check_pro_compatibility($version2 = '5.0.0', $operator = '<'){
		if ( ! function_exists( 'is_plugin_active' ) ) {
			include_once( ABSPATH . 'wp-admin/includes/plugin.php' );
		}

		$abs_path = WP_PLUGIN_DIR . '/' . $this->basename;

		if (
			$this->is_plugin_installed( $this->basename ) &&
			version_compare( get_plugin_data( $abs_path )['Version'], $version2, $operator )
		) {
			return true;
		}
		return false;
	}

    /**
     * Check if a plugin is installed
     *
     * @since 2.0.0
     */
    public function is_plugin_installed($basename)
    {
        $plugins = get_plugins();
        return isset($plugins[$basename]);
    }

	/**
	 * Shown when the running Pro is older than this release can work with.
	 *
	 * Deliberately says nothing about which feature is affected: the version
	 * gate is what matters, and the list changes every time something moves.
	 */
	public function wpsp_fail_pro_version() {
		?>
		<div class="notice notice-error">
			<p>
				<?php
					printf(
						/* translators: 1: free plugin version, 2: minimum Pro version, 3: installed Pro version, 4: URL to the WordPress updates screen, 5: URL to the SchedulePress support page */
						__( 'SchedulePress %1$s needs SchedulePress Pro %2$s or newer, and you are running Pro %3$s. Some Pro features stay unavailable until you <a href="%4$s">update SchedulePress Pro</a>. Contact our <a href="%5$s" target="_blank">Support</a> if you need any assistance.', 'wp-scheduled-posts' ),
						esc_html( WPSP_VERSION ),
						esc_html( WPSP_MIN_PRO_VERSION ),
						esc_html( defined('WPSP_PRO_VERSION') ? WPSP_PRO_VERSION : '' ),
						esc_url( admin_url( 'update-core.php' ) ),
						'https://wpdeveloper.com/support/'
					);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Initialize the plugin
	 *
	 * @return void
	 */
	public function init_plugin()
	{
		$this->getAssets();
		$this->getEmail();
		$this->getSocial();
		$this->getAPI();

		if (is_admin()) {
			$this->getAdmin();
			// Your admin code here
		}

		$this->load_textdomain();
	}

	public function getAssets() {
		if (!$this->assets) {
			$this->assets = new WPSP\Assets();
		}
		return $this->assets;
	}

	/**
	 * Undocumented function
	 *
	 * @return WPSP\Admin
	 */
	public function getAdmin() {
		if (!$this->admin) {
			$this->admin = new WPSP\Admin();
		}
		return $this->admin;
	}

	public function getEmail() {
		if (!$this->email) {
			$this->email = new WPSP\Email();
		}
		return $this->email;
	}

	public function getSocial() {
		if (!$this->social) {
			$this->social = new WPSP\Social();
		}
		return $this->social;
	}

	public function getAPI() {
		if (!$this->api) {
			$this->api = new WPSP\API();
		}
		return $this->api;
	}

	/**
	 * Boot the MCP server and the abilities registry.
	 *
	 * Wired from the constructor rather than init_plugin() because both
	 * components attach to `init` themselves (rewrite rules and the abilities
	 * hook), and a callback added while `init` is already running would never
	 * fire.
	 *
	 * Abilities are registered unconditionally: each carries its own capability
	 * check, so registering exposes nothing on its own, and it makes
	 * SchedulePress discoverable to generic Abilities clients. Only the MCP
	 * endpoint itself is gated behind the `enable_mcp` setting, inside
	 * WPSP\MCP\Manager.
	 *
	 * @return void
	 */
	public function getMCP() {
		// The Abilities API ships in dependencies/ and needs PHP 7.4+; on an
		// older PHP, or an incomplete build, the whole MCP layer stays dormant.
		if (version_compare(PHP_VERSION, '7.4', '<')) {
			return;
		}
		if (!$this->abilities) {
			$this->abilities = new WPSP\Abilities\Registrar();
			$this->abilities->init();
		}
		if (!$this->mcp) {
			$this->mcp = new WPSP\MCP\Manager();
			$this->mcp->init();
		}
		return $this->mcp;
	}

	public function load_textdomain()
	{

		load_plugin_textdomain(
			'wp-scheduled-posts',
			false,
			dirname(dirname(plugin_basename(__FILE__))) . '/languages/'
		);
	}

	public function set_global_settings()
	{
		$this->social_profile_status_handler();
		$GLOBALS['wpsp_settings_v5'] = json_decode(get_option(WPSP_SETTINGS_NAME));
		if($this->check_pro_compatibility('5.0.0', '=')){
			$GLOBALS['wpsp_settings'] = $GLOBALS['wpsp_settings_v5'];
		}
		else if($this->check_pro_compatibility('5.0.0', '<')){
			$GLOBALS['wpsp_settings'] = json_decode(get_option(WPSP_SETTINGS_NAME_OLD));
		}
	}

	public function social_profile_status_handler()
	{
		$settings = json_decode(get_option(WPSP_SETTINGS_NAME), true);
		$multi_profile = \WPSP\Helper::social_profile_limit() > 1;
		// The stored key keeps its old name so existing sites don't flip on update.
		if( !empty($settings) && (!isset( $settings['is_pro'] ) || ( $settings['is_pro'] !== $multi_profile ) )) {
			$settings['is_pro'] = $multi_profile;
			if( $multi_profile ) {
				$this->installer->get_social_profile_status_modified_data( $settings, 'revert');
			}else{
				$this->installer->get_social_profile_status_modified_data( $settings, 'convert');
			}
		}
	}

	/**
	 * Do stuff upon plugin activation
	 *
	 * @return void
	 */
	public function activate()
	{
		// No saved version = first install on this site: open the setup screen once instead of Settings.
		// Its own option: Pro's Installer also reads (and deletes) wpsp_do_activation_redirect.
		if (false === get_option('wpsp_version')) {
			update_option('wpsp_do_onboarding_redirect', 1, false);
			return;
		}
		update_option('wpsp_do_activation_redirect', true);
	}

	/**
	 * Do stuff upon plugin deactive
	 *
	 * @return void
	 */
	public function deactivate()
	{
		do_action('wpsp_run_deactivate_installer');
	}

	public function run_migrator()
	{
		$this->installer->migrate();
	}
	public function load_calendar()
	{
		new WPSP\Admin\Calendar();
	}
	public function whitelist_API($endpoints)
	{
		$endpoints[] = '/wp-json/wp-scheduled-posts/v1/*';
		$endpoints[] = '/wp-json/wp-scheduled-posts-pro/v1/*';
		$endpoints[] = '/wpscp/v1/*';
		$endpoints[] = '/index.php?rest_route=/wp-scheduled-posts/v1/*';
		return $endpoints;
	}
}

/**
 * Initializes the main plugin
 *
 * @return \WPSP
 */
function WPSP_Start()
{
	return WPSP::init();
}

function wpsp_fail_php_version() {
	$message = sprintf(
		/* translators: 1: `<h3>` opening tag, 2: `</h3>` closing tag, 3: PHP version. 4: Link opening tag, 5: Link closing tag. */
		esc_html__( '%1$sSchedulePress isn’t running because PHP is outdated.%2$s Update to PHP version %3$s and get back to creating!', 'wp-scheduled-posts' ),
		'<h3>',
		'</h3>',
		'7.4'
	);
	$html_message = sprintf( '<div class="error">%s</div>', wpautop( $message ) );
	echo wp_kses_post( $html_message );
}