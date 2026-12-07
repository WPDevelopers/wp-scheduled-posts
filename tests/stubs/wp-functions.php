<?php
/**
 * Minimal WordPress function stubs for the `unit` suite.
 *
 * Only what the units under test actually call. Every stub is guarded with
 * function_exists() so this file is inert if a real WordPress ever loads first.
 *
 * Post meta lives in a simple in-memory store that tests seed directly through
 * WPSP\Tests\Stubs\MetaStore.
 *
 * @package WPScheduledPosts
 */

namespace WPSP\Tests\Stubs {

/**
 * In-memory stand-in for the post meta table.
 */
class MetaStore {

	/** @var array<int,array<string,mixed>> */
	private static $meta = array();

	public static function reset() {
		self::$meta = array();
	}

	/**
	 * @param int    $post_id
	 * @param string $key
	 * @param mixed  $value Stored exactly as given, so tests can plant a raw
	 *                      string the way a corrupt database row would hold one.
	 */
	public static function set( $post_id, $key, $value ) {
		self::$meta[ $post_id ][ $key ] = $value;
	}

	/**
	 * @param int    $post_id
	 * @param string $key
	 * @return mixed Empty string when absent, matching get_post_meta( ..., true ).
	 */
	public static function get( $post_id, $key ) {
		return isset( self::$meta[ $post_id ][ $key ] ) ? self::$meta[ $post_id ][ $key ] : '';
	}
}

}

namespace {

	if ( ! function_exists( 'get_post_meta' ) ) {
		/**
		 * @param int    $post_id
		 * @param string $key
		 * @param bool   $single
		 * @return mixed
		 */
		function get_post_meta( $post_id, $key = '', $single = false ) {
			$value = \WPSP\Tests\Stubs\MetaStore::get( $post_id, $key );
			return $single ? $value : ( '' === $value ? array() : array( $value ) );
		}
	}

	if ( ! function_exists( 'is_serialized' ) ) {
		/**
		 * Copy of the WordPress implementation, so the unit suite exercises the
		 * same acceptance rule the plugin sees in production.
		 *
		 * @param mixed $data
		 * @param bool  $strict
		 * @return bool
		 */
		function is_serialized( $data, $strict = true ) {
			if ( ! is_string( $data ) ) {
				return false;
			}
			$data = trim( $data );
			if ( 'N;' === $data ) {
				return true;
			}
			if ( strlen( $data ) < 4 ) {
				return false;
			}
			if ( ':' !== $data[1] ) {
				return false;
			}
			if ( $strict ) {
				$lastc = substr( $data, -1 );
				if ( ';' !== $lastc && '}' !== $lastc ) {
					return false;
				}
			} else {
				$semicolon = strpos( $data, ';' );
				$brace     = strpos( $data, '}' );
				if ( false === $semicolon && false === $brace ) {
					return false;
				}
				if ( false !== $semicolon && $semicolon < 3 ) {
					return false;
				}
				if ( false !== $brace && $brace < 4 ) {
					return false;
				}
			}
			$token = $data[0];
			switch ( $token ) {
				case 's':
					if ( $strict ) {
						if ( '"' !== substr( $data, -2, 1 ) ) {
							return false;
						}
					} elseif ( false === strpos( $data, '"' ) ) {
						return false;
					}
					// break intentionally omitted, matching core.
				case 'a':
				case 'O':
				case 'E':
					return (bool) preg_match( "/^{$token}:[0-9]+:/s", $data );
				case 'b':
				case 'i':
				case 'd':
					$end = $strict ? '$' : '';
					return (bool) preg_match( "/^{$token}:[0-9.E+-]+;$end/", $data );
			}
			return false;
		}
	}

	if ( ! function_exists( 'sanitize_text_field' ) ) {
		/**
		 * @param string $str
		 * @return string
		 */
		function sanitize_text_field( $str ) {
			$filtered = strip_tags( (string) $str );
			$filtered = preg_replace( '/[\r\n\t ]+/', ' ', $filtered );
			return trim( $filtered );
		}
	}

	if ( ! function_exists( '__' ) ) {
		/**
		 * @param string $text
		 * @param string $domain
		 * @return string
		 */
		function __( $text, $domain = 'default' ) {
			return $text;
		}
	}
}

namespace WPSP\Tests\Stubs {

	/**
	 * In-memory stand-in for the options table.
	 *
	 * update_option() is modelled faithfully, including the part that matters
	 * here: it returns false when the stored value has not changed, so a caller
	 * cannot tell "nothing to do" from "the write failed" by the return alone.
	 */
	class OptionStore {

		/** @var array<string,mixed> */
		private static $options = array();

		/** @var bool When true, every write is reported as failed. */
		public static $failWrites = false;

		public static function reset() {
			self::$options    = array();
			self::$failWrites = false;
		}

		public static function get( $name ) {
			return array_key_exists( $name, self::$options ) ? self::$options[ $name ] : false;
		}

		/** Seed a value without going through the update semantics. */
		public static function seed( $name, $value ) {
			self::$options[ $name ] = $value;
		}

		public static function update( $name, $value ) {
			if ( self::$failWrites ) {
				return false;
			}
			if ( array_key_exists( $name, self::$options ) && self::$options[ $name ] === $value ) {
				return false; // Unchanged, exactly as WordPress reports it.
			}
			self::$options[ $name ] = $value;
			return true;
		}
	}
}

namespace {

	if ( ! class_exists( 'WP_Error' ) ) {
		class WP_Error {

			/** @var array<string,string[]> */
			protected $errors = array();

			/** @var array<string,mixed> */
			protected $error_data = array();

			public function __construct( $code = '', $message = '', $data = '' ) {
				if ( '' === $code ) {
					return;
				}
				$this->errors[ $code ][] = $message;
				if ( '' !== $data ) {
					$this->error_data[ $code ] = $data;
				}
			}

			public function get_error_code() {
				$codes = array_keys( $this->errors );
				return empty( $codes ) ? '' : $codes[0];
			}

			public function get_error_message( $code = '' ) {
				if ( '' === $code ) {
					$code = $this->get_error_code();
				}
				return isset( $this->errors[ $code ][0] ) ? $this->errors[ $code ][0] : '';
			}

			public function get_error_data( $code = '' ) {
				if ( '' === $code ) {
					$code = $this->get_error_code();
				}
				return isset( $this->error_data[ $code ] ) ? $this->error_data[ $code ] : null;
			}
		}
	}

	if ( ! function_exists( 'is_wp_error' ) ) {
		function is_wp_error( $thing ) {
			return $thing instanceof \WP_Error;
		}
	}

	if ( ! function_exists( 'get_option' ) ) {
		function get_option( $name, $default = false ) {
			$value = \WPSP\Tests\Stubs\OptionStore::get( $name );
			return false === $value ? $default : $value;
		}
	}

	if ( ! function_exists( 'update_option' ) ) {
		function update_option( $name, $value, $autoload = null ) {
			return \WPSP\Tests\Stubs\OptionStore::update( $name, $value );
		}
	}

	if ( ! function_exists( 'wp_json_encode' ) ) {
		function wp_json_encode( $data, $options = 0, $depth = 512 ) {
			return json_encode( $data, $options, $depth );
		}
	}
}

namespace WPSP\Tests\Stubs {

	/**
	 * In-memory stand-in for the posts table, enough for the post-panel handlers.
	 */
	class PostStore {

		/** @var array<int,object> */
		private static $posts = array();

		/** @var string|null Error code to fail the next wp_update_post() with. */
		public static $failUpdateWith = null;

		/** @var bool When true, delete_post_meta() reports failure. */
		public static $failMetaDelete = false;

		/** @var string[] Actions fired, so tests can assert Pro was not notified. */
		public static $firedActions = array();

		public static function reset() {
			self::$posts          = array();
			self::$failUpdateWith = null;
			self::$failMetaDelete = false;
			self::$firedActions   = array();
			MetaStore::reset();
		}

		/**
		 * @param int    $id
		 * @param string $status
		 * @param string $date     Local post_date, 'Y-m-d H:i:s'.
		 * @param string $date_gmt GMT post_date, 'Y-m-d H:i:s'.
		 */
		public static function seed( $id, $status, $date, $date_gmt ) {
			self::$posts[ $id ] = (object) array(
				'ID'            => $id,
				'post_status'   => $status,
				'post_date'     => $date,
				'post_date_gmt' => $date_gmt,
			);
		}

		public static function get( $id ) {
			return isset( self::$posts[ $id ] ) ? self::$posts[ $id ] : null;
		}

		public static function update( array $args ) {
			$id = isset( $args['ID'] ) ? (int) $args['ID'] : 0;
			if ( ! isset( self::$posts[ $id ] ) ) {
				return new \WP_Error( 'invalid_post', 'Invalid post ID.' );
			}
			if ( self::$failUpdateWith ) {
				return new \WP_Error( self::$failUpdateWith, 'Simulated update failure.' );
			}
			foreach ( array( 'post_status', 'post_date', 'post_date_gmt', 'post_author', 'post_type' ) as $field ) {
				if ( isset( $args[ $field ] ) ) {
					self::$posts[ $id ]->{$field} = $args[ $field ];
				}
			}
			return $id;
		}
	}

	/**
	 * Minimal WP_REST_Request stand-in: the handlers only read params.
	 */
	class FakeRequest {

		/** @var array<string,mixed> */
		private $params;

		public function __construct( array $params = array() ) {
			$this->params = $params;
		}

		public function get_param( $key ) {
			return array_key_exists( $key, $this->params ) ? $this->params[ $key ] : null;
		}
	}

	/**
	 * The current user's capabilities, for current_user_can(). Empty by default,
	 * so a test grants exactly what the role under test has.
	 */
	class CapStore {

		/** @var array<string,bool> */
		private static $caps = array();

		public static function reset() {
			self::$caps = array();
		}

		public static function grant( ...$caps ) {
			foreach ( $caps as $cap ) {
				self::$caps[ $cap ] = true;
			}
		}

		public static function has( $cap ) {
			return ! empty( self::$caps[ $cap ] );
		}
	}

	/**
	 * The logged-in user and SchedulePress's "Allow users" roles, the two
	 * things Helper::is_user_allow() reads.
	 */
	class UserStore {

		public static function login( $id, ...$roles ) {
			$GLOBALS['current_user'] = (object) array( 'ID' => $id, 'roles' => $roles );
		}

		public static function allowRoles( ...$roles ) {
			if ( ! defined( 'WPSP_SETTINGS_NAME' ) ) {
				define( 'WPSP_SETTINGS_NAME', 'wpsp_settings_v5' );
			}
			OptionStore::seed( WPSP_SETTINGS_NAME, json_encode( array( 'allow_user_by_role' => $roles ) ) );
		}
	}

	/**
	 * Thrown by the wp_send_json_* stubs where WordPress would print and die.
	 */
	class JsonResponse extends \Exception {

		/** @var bool */
		public $success;

		/** @var mixed */
		public $data;

		/** @var int|null */
		public $status;

		public function __construct( $success, $data, $status ) {
			parent::__construct( 'wp_send_json' );
			$this->success = $success;
			$this->data    = $data;
			$this->status  = $status;
		}
	}
}

namespace {

	if ( ! class_exists( 'WP_REST_Response' ) ) {
		class WP_REST_Response {

			public $data;
			public $status;

			public function __construct( $data = null, $status = 200 ) {
				$this->data   = $data;
				$this->status = $status;
			}

			public function get_data() {
				return $this->data;
			}

			public function get_status() {
				return $this->status;
			}
		}
	}

	if ( ! class_exists( 'WP_REST_Request' ) ) {
		class_alias( \WPSP\Tests\Stubs\FakeRequest::class, 'WP_REST_Request' );
	}

	if ( ! function_exists( 'get_post' ) ) {
		function get_post( $id = null ) {
			return \WPSP\Tests\Stubs\PostStore::get( (int) $id );
		}
	}

	if ( ! function_exists( 'get_post_status' ) ) {
		function get_post_status( $id = null ) {
			$post = \WPSP\Tests\Stubs\PostStore::get( (int) $id );
			return $post ? $post->post_status : false;
		}
	}

	if ( ! function_exists( 'wp_update_post' ) ) {
		function wp_update_post( $args = array(), $wp_error = false ) {
			$result = \WPSP\Tests\Stubs\PostStore::update( (array) $args );
			if ( is_wp_error( $result ) && ! $wp_error ) {
				return 0;
			}
			return $result;
		}
	}

	if ( ! function_exists( 'update_post_meta' ) ) {
		function update_post_meta( $post_id, $key, $value ) {
			\WPSP\Tests\Stubs\MetaStore::set( (int) $post_id, $key, $value );
			return true;
		}
	}

	if ( ! function_exists( 'delete_post_meta' ) ) {
		function delete_post_meta( $post_id, $key ) {
			if ( \WPSP\Tests\Stubs\PostStore::$failMetaDelete ) {
				return false;
			}
			\WPSP\Tests\Stubs\MetaStore::set( (int) $post_id, $key, '' );
			return true;
		}
	}

	if ( ! function_exists( 'current_user_can' ) ) {
		function current_user_can( $capability, ...$args ) {
			return \WPSP\Tests\Stubs\CapStore::has( $capability );
		}
	}

	if ( ! function_exists( 'get_post_type_object' ) ) {
		// Posts and pages with WordPress's own capability names; any other type does not exist.
		function get_post_type_object( $post_type ) {
			$plural = array( 'post' => 'posts', 'page' => 'pages' );
			if ( ! is_scalar( $post_type ) || ! isset( $plural[ $post_type ] ) ) {
				return null;
			}
			$p = $plural[ $post_type ];
			return (object) array(
				'name'  => $post_type,
				'label' => ucfirst( $p ),
				'cap'   => (object) array( 'create_posts' => "edit_$p", 'edit_posts' => "edit_$p", 'publish_posts' => "publish_$p" ),
			);
		}
	}

	if ( ! function_exists( 'is_super_admin' ) ) {
		// On a single site WordPress counts anyone who can delete users.
		function is_super_admin( $user_id = false ) {
			return \WPSP\Tests\Stubs\CapStore::has( 'delete_users' );
		}
	}

	if ( ! function_exists( 'absint' ) ) {
		function absint( $maybeint ) {
			return abs( (int) $maybeint );
		}
	}

	if ( ! function_exists( 'wp_parse_args' ) ) {
		function wp_parse_args( $args, $defaults = array() ) {
			return array_merge( $defaults, (array) $args );
		}
	}

	if ( ! function_exists( 'check_ajax_referer' ) ) {
		function check_ajax_referer( $action = -1, $query_arg = false, $stop = true ) {
			return 1;
		}
	}

	if ( ! function_exists( 'wp_send_json_error' ) ) {
		function wp_send_json_error( $data = null, $status_code = null, $flags = 0 ) {
			throw new \WPSP\Tests\Stubs\JsonResponse( false, $data, $status_code );
		}
	}

	if ( ! function_exists( 'get_gmt_from_date' ) ) {
		function get_gmt_from_date( $date_string, $format = 'Y-m-d H:i:s' ) {
			return $date_string;
		}
	}

	if ( ! function_exists( 'current_time' ) ) {
		function current_time( $type = 'mysql', $gmt = 0 ) {
			return gmdate( 'Y-m-d H:i:s' );
		}
	}

	// A real enough hook store. The no-op version was fine while nothing under
	// test read a filter back, but the social-platform registry is built
	// entirely out of `wpsp_social_platforms`, so a test has to be able to
	// register one and see it come out the other side.
	if ( ! function_exists( 'do_action' ) ) {
		function do_action( $hook, ...$args ) {
			\WPSP\Tests\Stubs\PostStore::$firedActions[] = $hook;

			foreach ( \WPSP\Tests\Stubs\HookStore::callbacks( $hook ) as $callback ) {
				call_user_func_array( $callback, $args );
			}
		}
	}

	if ( ! function_exists( 'add_filter' ) ) {
		function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
			\WPSP\Tests\Stubs\HookStore::add( $hook, $callback, $priority );
			return true;
		}
	}

	if ( ! function_exists( 'apply_filters' ) ) {
		function apply_filters( $hook, $value, ...$args ) {
			foreach ( \WPSP\Tests\Stubs\HookStore::callbacks( $hook ) as $callback ) {
				$value = call_user_func_array( $callback, array_merge( array( $value ), $args ) );
			}

			return $value;
		}
	}

	if ( ! function_exists( 'has_filter' ) ) {
		function has_filter( $hook, $callback = false ) {
			return \WPSP\Tests\Stubs\HookStore::has( $hook );
		}
	}

	if ( ! function_exists( 'has_action' ) ) {
		function has_action( $hook, $callback = false ) {
			return \WPSP\Tests\Stubs\HookStore::has( $hook );
		}
	}

	if ( ! function_exists( 'remove_filter' ) ) {
		function remove_filter( $hook, $callback, $priority = 10 ) {
			\WPSP\Tests\Stubs\HookStore::remove( $hook, $callback );
			return true;
		}
	}

	if ( ! function_exists( 'remove_action' ) ) {
		function remove_action( $hook, $callback, $priority = 10 ) {
			\WPSP\Tests\Stubs\HookStore::remove( $hook, $callback );
			return true;
		}
	}

	if ( ! function_exists( 'remove_all_filters' ) ) {
		function remove_all_filters( $hook, $priority = false ) {
			\WPSP\Tests\Stubs\HookStore::reset( $hook );
			return true;
		}
	}

	if ( ! function_exists( 'add_action' ) ) {
		function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
			\WPSP\Tests\Stubs\HookStore::add( $hook, $callback, $priority );
			return true;
		}
	}

	if ( ! function_exists( 'admin_url' ) ) {
		function admin_url( $path = '' ) {
			return 'https://example.test/wp-admin/' . ltrim( $path, '/' );
		}
	}
}

namespace WPSP\Tests\Stubs {

	/**
	 * Canned responses for wp_remote_get(), matched by URL prefix and used in order.
	 */
	class HttpStore {

		/** @var array<string,array[]> URL prefix => responses still to hand out */
		private static $routes = array();

		/** @var string[] URLs requested, in order */
		public static $requests = array();

		/** @var array[] Bodies sent with wp_remote_post(), in order */
		public static $bodies = array();

		/** @var array[] Arguments sent with wp_remote_request(), in order */
		public static $args = array();

		public static function reset() {
			self::$routes   = array();
			self::$requests = array();
			self::$bodies   = array();
			self::$args     = array();
		}

		public static function on( $url_prefix, array $responses ) {
			self::$routes[ $url_prefix ] = $responses;
		}

		public static function json( $code, $data ) {
			return array( 'response' => array( 'code' => $code ), 'body' => json_encode( $data ) );
		}

		public static function get( $url ) {
			self::$requests[] = $url;
			foreach ( array_keys( self::$routes ) as $prefix ) {
				if ( 0 === strpos( $url, $prefix ) && self::$routes[ $prefix ] ) {
					return array_shift( self::$routes[ $prefix ] );
				}
			}
			return self::json( 404, array( 'error' => array( 'message' => 'No canned response for ' . $url ) ) );
		}
	}
}

namespace {

	if ( ! function_exists( 'wp_remote_get' ) ) {
		function wp_remote_get( $url, $args = array() ) {
			return \WPSP\Tests\Stubs\HttpStore::get( $url );
		}
	}

	if ( ! function_exists( 'wp_remote_post' ) ) {
		function wp_remote_post( $url, $args = array() ) {
			\WPSP\Tests\Stubs\HttpStore::$bodies[] = isset( $args['body'] ) ? $args['body'] : array();
			return \WPSP\Tests\Stubs\HttpStore::get( $url );
		}
	}

	if ( ! function_exists( 'wp_remote_request' ) ) {
		function wp_remote_request( $url, $args = array() ) {
			\WPSP\Tests\Stubs\HttpStore::$args[] = $args;
			return \WPSP\Tests\Stubs\HttpStore::get( $url );
		}
	}

	if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
		function wp_remote_retrieve_response_code( $response ) {
			return is_array( $response ) && isset( $response['response']['code'] ) ? $response['response']['code'] : '';
		}
	}

	if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
		function wp_remote_retrieve_body( $response ) {
			return is_array( $response ) && isset( $response['body'] ) ? $response['body'] : '';
		}
	}
}

namespace WPSP\Tests\Stubs {

	/**
	 * In-memory stand-in for the WP-Cron event list.
	 */
	class CronStore {

		/** @var array<int,array{timestamp:int,hook:string,args:array}> */
		public static $events = array();

		/** @var bool What wp_doing_cron() reports. */
		public static $doingCron = false;

		/**
		 * Every do_action_ref_array() call, the way wp-cron.php runs an event.
		 *
		 * @var array<int,array{hook:string,args:array,queued:bool}> `queued` is
		 *      whether the event was still scheduled when its hook ran.
		 */
		public static $ran = array();

		public static function reset() {
			self::$events    = array();
			self::$doingCron = false;
			self::$ran       = array();
		}

		/**
		 * @param int    $timestamp
		 * @param string $hook
		 * @param array  $args
		 */
		public static function schedule( $timestamp, $hook, array $args = array() ) {
			self::$events[] = array(
				'timestamp' => (int) $timestamp,
				'hook'      => $hook,
				'args'      => $args,
			);
		}

		/**
		 * @param string $hook
		 * @param array  $args
		 * @return bool
		 */
		public static function is_queued( $hook, array $args = array() ) {
			return false !== \wp_next_scheduled( $hook, $args );
		}
	}

}

namespace {

	if ( ! function_exists( 'wp_next_scheduled' ) ) {
		function wp_next_scheduled( $hook, $args = array() ) {
			$next = false;
			foreach ( \WPSP\Tests\Stubs\CronStore::$events as $event ) {
				// Real WP-Cron matches args by md5( serialize() ), so types matter.
				if ( $event['hook'] === $hook && $event['args'] === $args
					&& ( false === $next || $event['timestamp'] < $next ) ) {
					$next = $event['timestamp'];
				}
			}
			return $next;
		}
	}

	if ( ! function_exists( 'wp_unschedule_event' ) ) {
		function wp_unschedule_event( $timestamp, $hook, $args = array(), $wp_error = false ) {
			foreach ( \WPSP\Tests\Stubs\CronStore::$events as $i => $event ) {
				if ( $event['timestamp'] === (int) $timestamp && $event['hook'] === $hook && $event['args'] === $args ) {
					unset( \WPSP\Tests\Stubs\CronStore::$events[ $i ] );
					return true;
				}
			}
			return false;
		}
	}

	if ( ! function_exists( 'wp_doing_cron' ) ) {
		function wp_doing_cron() {
			return \WPSP\Tests\Stubs\CronStore::$doingCron;
		}
	}

	if ( ! function_exists( 'do_action_ref_array' ) ) {
		function do_action_ref_array( $hook, $args ) {
			\WPSP\Tests\Stubs\CronStore::$ran[] = array(
				'hook'   => $hook,
				'args'   => $args,
				'queued' => \WPSP\Tests\Stubs\CronStore::is_queued( $hook, $args ),
			);
		}
	}
}

namespace WPSP\Tests\Stubs {

	/**
	 * Permalinks by post ID, for get_permalink().
	 */
	class PermalinkStore {

		/** @var array<int,string> */
		public static $links = array();

		public static function reset() {
			self::$links = array();
		}
	}
}

namespace {

	if ( ! function_exists( 'get_permalink' ) ) {
		function get_permalink( $post = 0, $leavename = false ) {
			$id = is_object( $post ) ? (int) $post->ID : (int) $post;
			return isset( \WPSP\Tests\Stubs\PermalinkStore::$links[ $id ] ) ? \WPSP\Tests\Stubs\PermalinkStore::$links[ $id ] : false;
		}
	}

	if ( ! function_exists( 'esc_url_raw' ) ) {
		function esc_url_raw( $url, $protocols = null ) {
			return (string) $url;
		}
	}
}
