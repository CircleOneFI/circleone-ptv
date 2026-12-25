<?php
/**
 * Minimal WordPress function stubs so plugin classes can be tested without WP.
 */

declare(strict_types=1);

define( 'ABSPATH', '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );

$GLOBALS['ptv_test_options']     = array();
$GLOBALS['ptv_test_locale']      = 'fi';
$GLOBALS['ptv_test_store']       = array(); // post_type => content_id => data
$GLOBALS['ptv_test_connections'] = array();

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}
function esc_attr( $text ) {
	return esc_html( $text );
}
function esc_url( $url ) {
	$url = trim( (string) $url );
	return preg_match( '#^(https?:|mailto:|tel:)#i', $url ) ? htmlspecialchars( $url, ENT_QUOTES ) : '';
}
function esc_textarea( $t ) {
	return esc_html( $t );
}
function is_email( $email ) {
	return (bool) filter_var( $email, FILTER_VALIDATE_EMAIL );
}
function __( $text, $domain = null ) {
	return $text;
}
function esc_html__( $text, $domain = null ) {
	return esc_html( $text );
}
function sanitize_title( $t ) {
	return strtolower( preg_replace( '/[^a-z0-9-]+/i', '-', (string) $t ) );
}
function determine_locale() {
	return $GLOBALS['ptv_test_locale'];
}
function get_locale() {
	return $GLOBALS['ptv_test_locale'];
}
/**
 * $GLOBALS['ptv_test_after_read'][$key]($value), when set, runs right after
 * a read of that option, as another process acting between this read and
 * the next write. It stays until it returns true.
 */
function get_option( $key, $default_value = false ) {
	$value = $GLOBALS['ptv_test_options'][ $key ] ?? $default_value;
	if ( isset( $GLOBALS['ptv_test_after_read'][ $key ] ) && ( $GLOBALS['ptv_test_after_read'][ $key ] )( $value ) ) {
		unset( $GLOBALS['ptv_test_after_read'][ $key ] );
	}
	return $value;
}
function update_option( $key, $value, $autoload = null ) {
	$GLOBALS['ptv_test_options'][ $key ] = $value;
	return true;
}
function get_transient( $key ) {
	return $GLOBALS['ptv_test_options'][ '_t_' . $key ] ?? false;
}
function set_transient( $key, $value, $ttl = 0 ) {
	$GLOBALS['ptv_test_options'][ '_t_' . $key ] = $value;
	return true;
}
function wp_date( $format, $ts = null ) {
	return date( $format, $ts ?? time() );
}
function wp_json_encode( $data, $flags = 0 ) {
	return json_encode( $data, $flags );
}
function wp_slash( $v ) {
	return $v;
}
function str_starts_with_polyfill() {
}
function add_query_arg( $args, $url ) {
	return $url . '?' . http_build_query( $args );
}
function wp_kses( $html, $allowed ) {
	return strip_tags( (string) $html, '<' . implode( '><', array_keys( $allowed ) ) . '>' );
}
function apply_filters( $hook, $value, ...$args ) {
	return $GLOBALS['ptv_test_filters'][ $hook ] ?? $value;
}
$GLOBALS['ptv_test_filters'] = array( 'ptv_log_file' => '/dev/null' ); // keep Ptv_Logger quiet in tests
$GLOBALS['ptv_test_mt']      = array(); // post_type => content_id => mt

/* ---- cron, mail and misc stubs ---- */
$GLOBALS['ptv_test_cron']    = array(); // hook => timestamp
$GLOBALS['ptv_test_mail']    = array();
$GLOBALS['ptv_test_actions'] = array();
function wp_next_scheduled( $hook ) {
	return $GLOBALS['ptv_test_cron'][ $hook ] ?? false;
}
function wp_schedule_single_event( $ts, $hook ) {
	$GLOBALS['ptv_test_cron'][ $hook ] = $ts;
	return true;
}
function wp_schedule_event( $ts, $recurrence, $hook ) {
	$GLOBALS['ptv_test_cron'][ $hook ] = $ts;
	return true;
}
function wp_clear_scheduled_hook( $hook ) {
	unset( $GLOBALS['ptv_test_cron'][ $hook ] );
	return 0;
}
function add_action( $hook, $cb ) {
}
$GLOBALS['ptv_test_added_filters'] = array(); // hook => callbacks add_filter() was given
function add_filter( $hook, $cb, $priority = 10, $args = 1 ) {
	$GLOBALS['ptv_test_added_filters'][ $hook ][] = $cb;
	return true;
}
function do_action( $hook, ...$args ) {
	$GLOBALS['ptv_test_actions'][] = $hook;
}
function wp_mail( $to, $subject, $body ) {
	$GLOBALS['ptv_test_mail'][] = compact( 'to', 'subject', 'body' );
	return true;
}
function wp_cache_get( $key, $group = '' ) {
	return false;
} // no object cache: every get_option() reads the "database"
function wp_cache_set( $key, $data, $group = '' ) {
	return true;
}
function wp_cache_delete( $key, $group = '' ) {
	return true;
}
function delete_option( $key ) {
	unset( $GLOBALS['ptv_test_options'][ $key ] );
	return true;
}
function add_option( $key, $value, $deprecated = '', $autoload = null ) {
	if ( array_key_exists( $key, $GLOBALS['ptv_test_options'] ) ) {
		return false;
	} $GLOBALS['ptv_test_options'][ $key ] = $value;
	return true;
}
function sanitize_email( $email ) {
	return trim( (string) $email );
}
function wp_unslash( $v ) {
	return is_string( $v ) ? stripslashes( $v ) : $v;
}
function delete_transient( $key ) {
	unset( $GLOBALS['ptv_test_options'][ '_t_' . $key ] );
	return true;
}
function wp_generate_password( $len = 12, $special = true ) {
	return substr( md5( (string) mt_rand() ), 0, $len );
}
function get_bloginfo( $show = '' ) {
	return 'version' === $show ? $GLOBALS['ptv_test_wp_version'] : 'Testisivusto';
}
function wp_specialchars_decode( $text, $quote = 0 ) {
	return html_entity_decode( (string) $text, ENT_QUOTES );
}
function admin_url( $path = '' ) {
	return 'http://example.test/wp-admin/' . $path;
}
function wp_mkdir_p( $dir ) {
	return is_dir( $dir ) || mkdir( $dir, 0777, true );
}
function pll_current_language( $field = 'slug' ) {
	return $GLOBALS['ptv_test_pll_current'] ?? false;
}
function pll_get_post_language( $post_id, $field = 'slug' ) {
	return $GLOBALS['ptv_test_pll_post_lang'][ $post_id ] ?? false;
}
function get_post_type( $post = null ) {
	return $GLOBALS['ptv_test_post_type_of'][ (int) $post ] ?? false;
}
function get_the_ID() {
	return $GLOBALS['ptv_test_post_id'] ?? false;
}
function get_post_meta( $post_id, $key = '', $single = false ) {
	return $GLOBALS['ptv_test_meta'][ $post_id ][ $key ] ?? '';
}
$GLOBALS['ptv_test_meta'] = array();

/* ---- pomo stubs (wp-includes/pomo): entries are keyed by their text, so duplicates merge ---- */
class Translation_Entry {

	public $singular     = null;
	public $translations = array();
	public function __construct( $args = array() ) {
		foreach ( $args as $k => $v ) {
			$this->$k = $v;
		}
	}
	public function key() {
		return $this->singular;
	}
}
class Translations {

	public $entries = array();
	public function add_entry( $entry ) {
		$this->entries[ $entry->key() ] = $entry;
		return true;
	}
}
/* ---- Polylang stub: only what Ptv_Translator::pll_language() needs ---- */
function PLL() {
	return (object) array(
		'model' => new class() { public function get_language( $slug ) {
				return (object) array(
					'slug'   => $slug,
					'locale' => $slug,
				);
		}
		},
	);
}

/* ---- post types: name => viewable. The plugin's own types and wp_block are hidden, like in WordPress. ---- */
$GLOBALS['ptv_test_post_types'] = array(
	'post'             => true,
	'page'             => true,
	'attachment'       => true,
	'revision'         => false,
	'wp_block'         => false,
	'ptv_service'      => false,
	'ptv_channel'      => false,
	'ptv_gd'           => false,
	'flamingo_inbound' => false,
);
function get_post_types( $args = array(), $output = 'names' ) {
	return array_keys( $GLOBALS['ptv_test_post_types'] );
}
function is_post_type_viewable( $type ) {
	return ! empty( $GLOBALS['ptv_test_post_types'][ is_object( $type ) ? $type->name : $type ] );
}

/* ---- $wpdb double: an in-memory posts table, only what services_used_in_blocks() needs ---- */
class Ptv_Test_Wpdb {

	public string $posts   = 'wp_posts';
	public string $options = 'wp_options';
	/** @var array<int, array{ID:int, post_status:string, post_type:string, post_content:string}> */
	public array $rows = array();
	public function esc_like( $text ) {
		return addcslashes( (string) $text, '_%\\' );
	}
	/** Each %s or %d takes the next argument, inserted literally (no replacement-string parsing of $1 or backslashes). */
	public function prepare( $query, ...$args ) {
		return preg_replace_callback(
			'/%[sd]/',
			static function () use ( &$args ) {
				$arg = array_shift( $args );
				return is_int( $arg ) ? (string) $arg : "'" . addslashes( (string) $arg ) . "'";
			},
			$query
		);
	}
	/**
	 * Understands INSERT IGNORE, compare-and-swap UPDATE and conditional
	 * DELETE of one row in the options table, backed by the option stubs.
	 * Returns the number of rows changed; values compare as strings, like
	 * MySQL compares option_value.
	 */
	public function query( $sql ) {
		$o = &$GLOBALS['ptv_test_options'];
		if ( preg_match( "/^INSERT IGNORE INTO wp_options \\(option_name, option_value, autoload\\) VALUES \\('([^']*)', '([^']*)'/", (string) $sql, $m ) ) {
			if ( array_key_exists( $m[1], $o ) ) {
				return 0;
			}
			$o[ $m[1] ] = $m[2];
			return 1;
		}
		if ( preg_match( "/^UPDATE wp_options SET option_value = '([^']*)' WHERE option_name = '([^']*)' AND option_value = '([^']*)'/", (string) $sql, $m ) ) {
			if ( ! array_key_exists( $m[2], $o ) || (string) $o[ $m[2] ] !== $m[3] ) {
				return 0;
			}
			$o[ $m[2] ] = $m[1];
			return 1;
		}
		if ( preg_match( "/^DELETE FROM wp_options WHERE option_name = '([^']*)' AND option_value = '([^']*)'/", (string) $sql, $m ) ) {
			if ( ! array_key_exists( $m[1], $o ) || (string) $o[ $m[1] ] !== $m[2] ) {
				return 0;
			}
			unset( $o[ $m[1] ] );
			return 1;
		}
		return false;
	}
	/** Understands: post_status IN (...), post_type IN (...), post_type NOT IN (...), ID IN (...), post_content LIKE '%...%' (any of several). */
	public function get_col( $sql ) {
		$list      = static function ( string $pattern ) use ( $sql ): ?array {
			if ( ! preg_match( $pattern, $sql, $m ) ) {
				return null;
			}
			preg_match_all( "/'([^']*)'|(\d+)/", $m[1], $v );
			return array_map( static fn( $q, $d ) => $q !== '' ? $q : $d, $v[1], $v[2] );
		};
		$statuses  = $list( '/post_status IN \(([^)]*)\)/' );
		$types     = $list( '/post_type IN \(([^)]*)\)/' );
		$not_types = $list( '/post_type NOT IN \(([^)]*)\)/' ) ?? array();
		$ids       = $list( "/\bID IN \(([^)]*)\)/" );
		preg_match_all( "/post_content LIKE '%(.*?)%'/", $sql, $l );
		$needles = array_map( 'stripcslashes', $l[1] );
		$out     = array();
		foreach ( $this->rows as $row ) {
			if ( $statuses !== null && ! in_array( $row['post_status'], $statuses, true ) ) {
				continue;
			}
			if ( $types !== null && ! in_array( $row['post_type'], $types, true ) ) {
				continue;
			}
			if ( in_array( $row['post_type'], $not_types, true ) ) {
				continue;
			}
			if ( $ids !== null && ! in_array( (string) $row['ID'], $ids, true ) ) {
				continue;
			}
			if ( $needles && ! array_filter( $needles, static fn( $n ) => str_contains( $row['post_content'], $n ) ) ) {
				continue;
			}
			$out[] = $row['post_content'];
		}
		return $out;
	}
}
$GLOBALS['wpdb'] = new Ptv_Test_Wpdb();
function get_post( $id ) {
	foreach ( $GLOBALS['wpdb']->rows as $row ) {
		if ( $row['ID'] === (int) $id ) {
			return (object) $row;
		}
	} return null;
}

/* ---- parse_blocks stub: block comment delimiters with attributes and nesting, enough for the translator ---- */
function parse_blocks( $content ) {
	$root  = array( 'innerBlocks' => array() );
	$stack = array( &$root );
	preg_match_all( '#<!--\s+(/)?wp:([a-z][a-z0-9_-]*/)?([a-z][a-z0-9_-]*)\s*(\{.*?\})?\s*(/)?-->#s', (string) $content, $m, PREG_SET_ORDER );
	foreach ( $m as $t ) {
		$name = ( $t[2] !== '' ? $t[2] : 'core/' ) . $t[3];
		if ( $t[1] === '/' ) {
			array_pop( $stack );
			continue;
		}
		$block                   = array(
			'blockName'    => $name,
			'attrs'        => ( $t[4] ?? '' ) !== '' ? (array) json_decode( $t[4], true ) : array(),
			'innerBlocks'  => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
		);
		$parent                  = &$stack[ count( $stack ) - 1 ];
		$parent['innerBlocks'][] = $block;
		if ( ( $t[5] ?? '' ) !== '/' ) {
			$stack[] = &$parent['innerBlocks'][ count( $parent['innerBlocks'] ) - 1 ];
		}
		unset( $parent );
	}
	return $root['innerBlocks'];
}

class WP_Error {

	public function __construct( private string $code = '', private string $message = '', private $data = null ) {
	}
	public function get_error_code(): string {
		return $this->code;
	}
	public function get_error_message(): string {
		return $this->message;
	}
	public function get_error_data() {
		return $this->data;
	}
}
function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

/* ---- site transients, HTTP and plugin headers for Ptv_Updater ---- */
$GLOBALS['ptv_test_http']          = array(); // responses wp_remote_get() returns, in order
$GLOBALS['ptv_test_http_requests'] = array(); // addresses it was asked for
function get_site_transient( $key ) {
	return $GLOBALS['ptv_test_options'][ '_st_' . $key ] ?? false;
}
function set_site_transient( $key, $value, $ttl = 0 ) {
	$GLOBALS['ptv_test_options'][ '_st_' . $key ] = $value;
	return true;
}
function delete_site_transient( $key ) {
	unset( $GLOBALS['ptv_test_options'][ '_st_' . $key ] );
	return true;
}
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['ptv_test_http_requests'][] = $url;
	return array_shift( $GLOBALS['ptv_test_http'] ) ?? new WP_Error( 'http_request_failed', 'no response queued' );
}
$GLOBALS['ptv_test_downloads'] = array(); // url => body that download_url() saves
/** Like WordPress: the body of the address in a temporary file, or a WP_Error. */
function download_url( $url, $timeout = 300 ) {
	if ( 1 !== preg_match( '#^https?://#i', (string) $url ) ) {
		return new WP_Error( 'http_request_failed', 'A valid URL was not provided.' ); // as wp_safe_remote_get()
	}
	if ( ! isset( $GLOBALS['ptv_test_downloads'][ $url ] ) ) {
		return new WP_Error( 'http_404', 'Not Found' );
	}
	$file = sys_get_temp_dir() . '/ptv-download-' . bin2hex( random_bytes( 6 ) ) . '.tmp';
	file_put_contents( $file, $GLOBALS['ptv_test_downloads'][ $url ] );
	return $file;
}
function wp_delete_file( $file ) {
	if ( is_file( $file ) ) {
		unlink( $file );
	}
}
function wp_remote_retrieve_response_code( $response ) {
	return is_array( $response ) ? ( $response['response']['code'] ?? '' ) : '';
}
function wp_remote_retrieve_body( $response ) {
	return is_array( $response ) ? ( $response['body'] ?? '' ) : '';
}
function plugin_basename( $file ) {
	return basename( dirname( $file ) ) . '/' . basename( $file );
}
$GLOBALS['ptv_test_wp_version'] = '7.2'; // the WordPress the site runs
function get_file_data( $file, $headers ) {
	$top  = (string) file_get_contents( $file, false, null, 0, 8192 );
	$data = array();
	foreach ( $headers as $key => $header ) {
		$found        = preg_match( '/^[ \t\/*#@]*' . preg_quote( $header, '/' ) . ':(.*)$/mi', $top, $match );
		$data[ $key ] = $found ? trim( $match[1] ) : '';
	}
	return $data;
}
function get_plugin_data( $file, $markup = true, $translate = true ) {
	return array(
		'Name'        => 'CircleOne PTV-palvelut',
		'Author'      => 'CircleOne',
		'Description' => 'Hakee <PTV:n> palvelut.',
		'RequiresWP'  => '7.2',
		'RequiresPHP' => '8.4',
	);
}
function wpautop( $text ) {
	return '<p>' . $text . '</p>';
}

require_once __DIR__ . '/../includes/class-ptv-settings.php';
require_once __DIR__ . '/../includes/class-ptv-lang.php';
require_once __DIR__ . '/../includes/class-ptv-markdown.php';
require_once __DIR__ . '/../includes/class-ptv-hours.php';
require_once __DIR__ . '/../includes/class-ptv-api-client.php';

/**
 * Test double for Ptv_Store: in-memory, same static API as the real class.
 * Posts are keyed by a numeric id; content ids map to post ids.
 */
final class Ptv_Store {

	public const CPT_SERVICE     = 'ptv_service';
	public const CPT_CHANNEL     = 'ptv_channel';
	public const CPT_GD          = 'ptv_gd';
	public const META_CONTENT_ID = '_ptv_content_id';

	/** @var array<int, array{type:string, id:string, data:array, run:string, mt:array, connections:array}> */
	public static array $posts = array();
	private static int $next   = 100;

	public static function reset(): void {
		self::$posts              = array();
		self::$next               = 100;
		$GLOBALS['ptv_test_meta'] = array();
	}

	/* --- helpers used by tests --- */
	public static function put( string $type, array $data, string $run = 'seed' ): int {
		return self::upsert( $type, $data, $run );
	}
	public static function put_mt( string $type, string $id, array $mt ): void {
		self::set_mt( self::find_post_id( $type, $id ), $mt );
	}
	public static function set_connections_for( string $service_id, array $connections ): void {
		self::set_connections( self::find_post_id( self::CPT_SERVICE, $service_id ), $connections );
	}
	public static function get_by_content_id( string $type, string $id ): ?array {
		$pid = self::find_post_id( $type, $id );
		return $pid ? self::$posts[ $pid ]['data'] : null;
	}
	public static function content_ids( string $type ): array {
		$ids = array();
		foreach ( self::$posts as $p ) {
			if ( $p['type'] === $type ) {
				$ids[] = $p['id'];
			}
		}
		sort( $ids );
		return $ids;
	}

	/* --- real API --- */
	public static function find_post_id( string $type, string $id ): int {
		foreach ( self::$posts as $pid => $p ) {
			if ( $p['type'] === $type && $p['id'] === $id ) {
				return $pid;
			}
		}
		return 0;
	}
	public static function upsert( string $type, array $data, string $run ): int {
		$id = (string) ( $data['contentId'] ?? '' );
		if ( $id === '' ) {
			return 0;
		}
		$pid                 = self::find_post_id( $type, $id ) ?: self::$next++;
		self::$posts[ $pid ] = array(
			'type'        => $type,
			'id'          => $id,
			'data'        => $data,
			'run'         => $run,
			'mt'          => self::$posts[ $pid ]['mt'] ?? array(),
			'connections' => self::$posts[ $pid ]['connections'] ?? array(),
		);
		$GLOBALS['ptv_test_meta'][ $pid ][ self::META_CONTENT_ID ] = $id;
		return $pid;
	}
	public static function touch( int $pid, string $run ): void {
		if ( isset( self::$posts[ $pid ] ) ) {
			self::$posts[ $pid ]['run'] = $run;
		}
	}
	public static function get_data( int $pid ): ?array {
		return self::$posts[ $pid ]['data'] ?? null;
	}
	public static function get_mt( int $pid ): array {
		return self::$posts[ $pid ]['mt'] ?? array();
	}
	public static function set_mt( int $pid, array $mt ): void {
		if ( isset( self::$posts[ $pid ] ) ) {
			self::$posts[ $pid ]['mt'] = $mt;
		}
	}
	public static function set_connections( int $pid, array $c ): void {
		if ( isset( self::$posts[ $pid ] ) ) {
			self::$posts[ $pid ]['connections'] = array_values( $c );
		}
	}
	public static function get_connections( int $pid ): array {
		return self::$posts[ $pid ]['connections'] ?? array();
	}
	public static function get_entity( string $type, string $id ): ?array {
		$pid = self::find_post_id( $type, $id );
		return $pid ? array(
			'post_id' => $pid,
			'data'    => self::$posts[ $pid ]['data'],
			'mt'      => self::$posts[ $pid ]['mt'],
		) : null;
	}
	public static function all_ids( string $type ): array {
		$ids = array();
		foreach ( self::$posts as $pid => $p ) {
			if ( $p['type'] === $type ) {
				$ids[] = $pid;
			}
		}
		return $ids;
	}
	public static function delete_by_content_id( string $type, string $id ): bool {
		$pid = self::find_post_id( $type, $id );
		if ( ! $pid ) {
			return false;
		}
		unset( self::$posts[ $pid ] );
		return true;
	}
	public static function delete_stale( string $type, string $run ): int {
		$n = 0;
		foreach ( self::$posts as $pid => $p ) {
			if ( $p['type'] === $type && $p['run'] !== $run ) {
				unset( self::$posts[ $pid ] );
				++$n;
			}
		}
		return $n;
	}
	public static function count( string $type ): int {
		return count( self::all_ids( $type ) );
	}
	public static function delete_all(): void {
		self::reset();
	}
}

require_once __DIR__ . '/../includes/class-ptv-codes.php';
require_once __DIR__ . '/../includes/class-ptv-translator.php';
require_once __DIR__ . '/../includes/enum-ptv-channel-type.php';
require_once __DIR__ . '/../includes/class-ptv-html.php';
require_once __DIR__ . '/../includes/class-ptv-phone.php';
require_once __DIR__ . '/../includes/class-ptv-channel-renderer.php';
require_once __DIR__ . '/../includes/class-ptv-renderer.php';
require_once __DIR__ . '/../includes/class-ptv-logger.php';
require_once __DIR__ . '/../includes/enum-ptv-sync-mode.php';
require_once __DIR__ . '/../includes/enum-ptv-sync-step.php';
require_once __DIR__ . '/../includes/class-ptv-sync.php';
require_once __DIR__ . '/../includes/class-ptv-admin-columns.php';
require_once __DIR__ . '/../includes/class-ptv-capabilities.php';
require_once __DIR__ . '/../includes/class-ptv-admin.php';
require_once __DIR__ . '/../includes/class-ptv-updater.php';
require_once __DIR__ . '/fakes.php';
require_once __DIR__ . '/fixtures.php';

/* ------------------------------------------------------------ tiny runner */

$GLOBALS['ptv_tests'] = array(
	'passed' => 0,
	'failed' => 0,
);

function test( string $name, callable $callback ): void {
	try {
		$callback();
		++$GLOBALS['ptv_tests']['passed'];
		echo "  ok   $name\n";
	} catch ( Throwable $e ) {
		++$GLOBALS['ptv_tests']['failed'];
		echo "  FAIL $name\n       " . $e->getMessage() . "\n";
	}
}

function assert_same( $expected, $actual, string $message = '' ): void {
	if ( $expected !== $actual ) {
		throw new RuntimeException( ( $message ? $message . ': ' : '' ) . 'expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
	}
}

function assert_contains( string $needle, string $haystack, string $message = '' ): void {
	if ( ! str_contains( $haystack, $needle ) ) {
		throw new RuntimeException( ( $message ? $message . ': ' : '' ) . "'$needle' not found in:\n$haystack" );
	}
}

function assert_not_contains( string $needle, string $haystack, string $message = '' ): void {
	if ( str_contains( $haystack, $needle ) ) {
		throw new RuntimeException( ( $message ? $message . ': ' : '' ) . "'$needle' unexpectedly found in:\n$haystack" );
	}
}

function lv( array $map ): array {
	return $map;
}
