<?php
/**
 * Minimal WordPress function stubs so plugin classes can be tested without WP.
 */

declare(strict_types=1);

define('ABSPATH', '/');
define('HOUR_IN_SECONDS', 3600);
define('DAY_IN_SECONDS', 86400);
define('MINUTE_IN_SECONDS', 60);

$GLOBALS['ptv_test_options'] = array();
$GLOBALS['ptv_test_locale']  = 'fi';
$GLOBALS['ptv_test_store']   = array(); // post_type => content_id => data
$GLOBALS['ptv_test_connections'] = array();

function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function esc_attr($text) { return esc_html($text); }
function esc_url($url) { $url = trim((string) $url); return preg_match('#^(https?:|mailto:|tel:)#i', $url) ? htmlspecialchars($url, ENT_QUOTES) : ''; }
function esc_textarea($t) { return esc_html($t); }
function is_email($email) { return (bool) filter_var($email, FILTER_VALIDATE_EMAIL); }
function __($text, $domain = null) { return $text; }
function esc_html__($text, $domain = null) { return esc_html($text); }
function sanitize_title($t) { return strtolower(preg_replace('/[^a-z0-9-]+/i', '-', (string) $t)); }
function determine_locale() { return $GLOBALS['ptv_test_locale']; }
function get_locale() { return $GLOBALS['ptv_test_locale']; }
function get_option($key, $default = false) { return $GLOBALS['ptv_test_options'][$key] ?? $default; }
function update_option($key, $value, $autoload = null) { $GLOBALS['ptv_test_options'][$key] = $value; return true; }
function get_transient($key) { return $GLOBALS['ptv_test_options']['_t_' . $key] ?? false; }
function set_transient($key, $value, $ttl = 0) { $GLOBALS['ptv_test_options']['_t_' . $key] = $value; return true; }
function wp_date($format, $ts = null) { return date($format, $ts ?? time()); }
function wp_json_encode($data, $flags = 0) { return json_encode($data, $flags); }
function wp_slash($v) { return $v; }
function str_starts_with_polyfill() {}
function add_query_arg($args, $url) { return $url . '?' . http_build_query($args); }
function wp_kses($html, $allowed) { return strip_tags((string) $html, '<' . implode('><', array_keys($allowed)) . '>'); }
function apply_filters($hook, $value, ...$args) { return $GLOBALS['ptv_test_filters'][$hook] ?? $value; }
$GLOBALS['ptv_test_filters'] = array('ptv_log_file' => '/dev/null'); // keep Ptv_Logger quiet in tests
$GLOBALS['ptv_test_mt'] = array(); // post_type => content_id => mt

/* ---- cron, mail and misc stubs ---- */
$GLOBALS['ptv_test_cron'] = array(); // hook => timestamp
$GLOBALS['ptv_test_mail'] = array();
$GLOBALS['ptv_test_actions'] = array();
function wp_next_scheduled($hook) { return $GLOBALS['ptv_test_cron'][$hook] ?? false; }
function wp_schedule_single_event($ts, $hook) { $GLOBALS['ptv_test_cron'][$hook] = $ts; return true; }
function wp_schedule_event($ts, $recurrence, $hook) { $GLOBALS['ptv_test_cron'][$hook] = $ts; return true; }
function wp_clear_scheduled_hook($hook) { unset($GLOBALS['ptv_test_cron'][$hook]); return 0; }
function add_action($hook, $cb) {}
function do_action($hook, ...$args) { $GLOBALS['ptv_test_actions'][] = $hook; }
function wp_mail($to, $subject, $body) { $GLOBALS['ptv_test_mail'][] = compact('to', 'subject', 'body'); return true; }
function delete_option($key) { unset($GLOBALS['ptv_test_options'][$key]); return true; }
function add_option($key, $value, $deprecated = '', $autoload = null) { if (array_key_exists($key, $GLOBALS['ptv_test_options'])) { return false; } $GLOBALS['ptv_test_options'][$key] = $value; return true; }
function delete_transient($key) { unset($GLOBALS['ptv_test_options']['_t_' . $key]); return true; }
function wp_generate_password($len = 12, $special = true) { return substr(md5((string) mt_rand()), 0, $len); }
function get_bloginfo($show = '') { return 'Testisivusto'; }
function wp_specialchars_decode($text, $quote = 0) { return html_entity_decode((string) $text, ENT_QUOTES); }
function admin_url($path = '') { return 'http://example.test/wp-admin/' . $path; }
function wp_mkdir_p($dir) { return is_dir($dir) || mkdir($dir, 0777, true); }
function get_post_meta($post_id, $key = '', $single = false) { return $GLOBALS['ptv_test_meta'][$post_id][$key] ?? ''; }
$GLOBALS['ptv_test_meta'] = array();

/* ---- pomo stubs (wp-includes/pomo): entries are keyed by their text, so duplicates merge ---- */
class Translation_Entry
{
	public $singular = null;
	public $translations = array();
	public function __construct($args = array()) { foreach ($args as $k => $v) { $this->$k = $v; } }
	public function key() { return $this->singular; }
}
class Translations
{
	public $entries = array();
	public function add_entry($entry) { $this->entries[$entry->key()] = $entry; return true; }
}
/* ---- Polylang stub: only what Ptv_Translator::pll_language() needs ---- */
function PLL() { return (object) array('model' => new class { public function get_language($slug) { return (object) array('slug' => $slug, 'locale' => $slug); } }); }

/* ---- $wpdb double: an in-memory posts table, only what services_used_in_blocks() needs ---- */
class Ptv_Test_Wpdb
{
	public string $posts = 'wp_posts';
	/** @var array<int, array{0:string,1:string,2:string}> [post_status, post_type, post_content] */
	public array $rows = array();
	public function esc_like($text) { return addcslashes((string) $text, '_%\\'); }
	public function prepare($query, ...$args) { foreach ($args as $arg) { $query = preg_replace('/%s/', "'" . addslashes((string) $arg) . "'", $query, 1); } return $query; }
	/** Understands: post_status IN (...), post_type NOT IN (...), post_content LIKE '%...%'. */
	public function get_col($sql)
	{
		preg_match("/post_status IN \(([^)]*)\)/", $sql, $s);
		preg_match("/post_type NOT IN \(([^)]*)\)/", $sql, $t);
		preg_match("/post_content LIKE '%(.*?)%'/", $sql, $l);
		$statuses = $s ? str_getcsv(str_replace("'", '"', $s[1])) : null;
		$not_types = $t ? str_getcsv(str_replace("'", '"', $t[1])) : array();
		$needle    = $l ? stripcslashes($l[1]) : '';
		$out = array();
		foreach ($this->rows as [$status, $type, $content]) {
			if ($statuses !== null && ! in_array($status, $statuses, true)) { continue; }
			if (in_array($type, $not_types, true)) { continue; }
			if ($needle !== '' && ! str_contains($content, $needle)) { continue; }
			$out[] = $content;
		}
		return $out;
	}
}
$GLOBALS['wpdb'] = new Ptv_Test_Wpdb();

class WP_Error
{
	public function __construct(private string $code = '', private string $message = '', private $data = null) {}
	public function get_error_code(): string { return $this->code; }
	public function get_error_message(): string { return $this->message; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error($thing) { return $thing instanceof WP_Error; }

require_once __DIR__ . '/../includes/class-ptv-settings.php';
require_once __DIR__ . '/../includes/class-ptv-lang.php';
require_once __DIR__ . '/../includes/class-ptv-markdown.php';
require_once __DIR__ . '/../includes/class-ptv-hours.php';
require_once __DIR__ . '/../includes/class-ptv-api-client.php';

/**
 * Test double for Ptv_Store: in-memory, same static API as the real class.
 * Posts are keyed by a numeric id; content ids map to post ids.
 */
final class Ptv_Store
{
	public const CPT_SERVICE = 'ptv_service';
	public const CPT_CHANNEL = 'ptv_channel';
	public const CPT_GD      = 'ptv_gd';
	public const META_CONTENT_ID = '_ptv_content_id';

	/** @var array<int, array{type:string, id:string, data:array, run:string, mt:array, connections:array}> */
	public static array $posts = array();
	private static int $next = 100;

	public static function reset(): void
	{
		self::$posts = array();
		self::$next  = 100;
		$GLOBALS['ptv_test_meta'] = array();
	}

	/* --- helpers used by tests --- */
	public static function put(string $type, array $data, string $run = 'seed'): int
	{
		return self::upsert($type, $data, $run);
	}
	public static function put_mt(string $type, string $id, array $mt): void
	{
		self::set_mt(self::find_post_id($type, $id), $mt);
	}
	public static function set_connections_for(string $service_id, array $connections): void
	{
		self::set_connections(self::find_post_id(self::CPT_SERVICE, $service_id), $connections);
	}
	public static function get_by_content_id(string $type, string $id): ?array
	{
		$pid = self::find_post_id($type, $id);
		return $pid ? self::$posts[$pid]['data'] : null;
	}
	public static function content_ids(string $type): array
	{
		$ids = array();
		foreach (self::$posts as $p) { if ($p['type'] === $type) { $ids[] = $p['id']; } }
		sort($ids);
		return $ids;
	}

	/* --- real API --- */
	public static function find_post_id(string $type, string $id): int
	{
		foreach (self::$posts as $pid => $p) { if ($p['type'] === $type && $p['id'] === $id) { return $pid; } }
		return 0;
	}
	public static function upsert(string $type, array $data, string $run): int
	{
		$id = (string) ($data['contentId'] ?? '');
		if ($id === '') { return 0; }
		$pid = self::find_post_id($type, $id) ?: self::$next++;
		self::$posts[$pid] = array('type' => $type, 'id' => $id, 'data' => $data, 'run' => $run, 'mt' => self::$posts[$pid]['mt'] ?? array(), 'connections' => self::$posts[$pid]['connections'] ?? array());
		$GLOBALS['ptv_test_meta'][$pid][self::META_CONTENT_ID] = $id;
		return $pid;
	}
	public static function touch(int $pid, string $run): void { if (isset(self::$posts[$pid])) { self::$posts[$pid]['run'] = $run; } }
	public static function get_data(int $pid): ?array { return self::$posts[$pid]['data'] ?? null; }
	public static function get_mt(int $pid): array { return self::$posts[$pid]['mt'] ?? array(); }
	public static function set_mt(int $pid, array $mt): void { if (isset(self::$posts[$pid])) { self::$posts[$pid]['mt'] = $mt; } }
	public static function set_connections(int $pid, array $c): void { if (isset(self::$posts[$pid])) { self::$posts[$pid]['connections'] = array_values($c); } }
	public static function get_connections(int $pid): array { return self::$posts[$pid]['connections'] ?? array(); }
	public static function get_entity(string $type, string $id): ?array
	{
		$pid = self::find_post_id($type, $id);
		return $pid ? array('post_id' => $pid, 'data' => self::$posts[$pid]['data'], 'mt' => self::$posts[$pid]['mt']) : null;
	}
	public static function all_ids(string $type): array
	{
		$ids = array();
		foreach (self::$posts as $pid => $p) { if ($p['type'] === $type) { $ids[] = $pid; } }
		return $ids;
	}
	public static function delete_by_content_id(string $type, string $id): bool
	{
		$pid = self::find_post_id($type, $id);
		if (! $pid) { return false; }
		unset(self::$posts[$pid]);
		return true;
	}
	public static function delete_stale(string $type, string $run): int
	{
		$n = 0;
		foreach (self::$posts as $pid => $p) { if ($p['type'] === $type && $p['run'] !== $run) { unset(self::$posts[$pid]); $n++; } }
		return $n;
	}
	public static function count(string $type): int { return count(self::all_ids($type)); }
	public static function delete_all(): void { self::reset(); }
}

require_once __DIR__ . '/../includes/class-ptv-codes.php';
require_once __DIR__ . '/../includes/class-ptv-translator.php';
require_once __DIR__ . '/../includes/class-ptv-html.php';
require_once __DIR__ . '/../includes/class-ptv-channel-renderer.php';
require_once __DIR__ . '/../includes/class-ptv-renderer.php';
require_once __DIR__ . '/../includes/class-ptv-logger.php';
require_once __DIR__ . '/../includes/class-ptv-sync.php';
require_once __DIR__ . '/fakes.php';
require_once __DIR__ . '/fixtures.php';

/* ------------------------------------------------------------ tiny runner */

$GLOBALS['ptv_tests'] = array('passed' => 0, 'failed' => 0);

function test(string $name, callable $fn): void
{
	try {
		$fn();
		$GLOBALS['ptv_tests']['passed']++;
		echo "  ok   $name\n";
	} catch (Throwable $e) {
		$GLOBALS['ptv_tests']['failed']++;
		echo "  FAIL $name\n       " . $e->getMessage() . "\n";
	}
}

function assert_same($expected, $actual, string $message = ''): void
{
	if ($expected !== $actual) {
		throw new RuntimeException(($message ? $message . ': ' : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
	}
}

function assert_contains(string $needle, string $haystack, string $message = ''): void
{
	if (! str_contains($haystack, $needle)) {
		throw new RuntimeException(($message ? $message . ': ' : '') . "'$needle' not found in:\n$haystack");
	}
}

function assert_not_contains(string $needle, string $haystack, string $message = ''): void
{
	if (str_contains($haystack, $needle)) {
		throw new RuntimeException(($message ? $message . ': ' : '') . "'$needle' unexpectedly found in:\n$haystack");
	}
}

function lv(array $map): array
{
	return $map;
}
