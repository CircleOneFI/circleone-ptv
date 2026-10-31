<?php
/**
 * Minimal WordPress function stubs so plugin classes can be tested without WP.
 */

declare(strict_types=1);

define('ABSPATH', '/');
define('HOUR_IN_SECONDS', 3600);
define('DAY_IN_SECONDS', 86400);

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
$GLOBALS['ptv_test_filters'] = array();
$GLOBALS['ptv_test_mt'] = array(); // post_type => content_id => mt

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
 */
final class Ptv_Store
{
	public const CPT_SERVICE = 'ptv_service';
	public const CPT_CHANNEL = 'ptv_channel';
	public const CPT_GD      = 'ptv_gd';

	public static function put(string $type, array $data): void
	{
		$GLOBALS['ptv_test_store'][$type][$data['contentId']] = $data;
	}
	public static function find_post_id(string $type, string $id): int
	{
		return isset($GLOBALS['ptv_test_store'][$type][$id]) ? crc32($type . $id) : 0;
	}
	public static function get_data(int $post_id): ?array
	{
		foreach ($GLOBALS['ptv_test_store'] as $type => $items) {
			foreach ($items as $id => $data) {
				if (crc32($type . $id) === $post_id) {
					return $data;
				}
			}
		}
		return null;
	}
	public static function get_by_content_id(string $type, string $id): ?array
	{
		return $GLOBALS['ptv_test_store'][$type][$id] ?? null;
	}
	public static function put_mt(string $type, string $id, array $mt): void
	{
		$GLOBALS['ptv_test_mt'][$type][$id] = $mt;
	}
	public static function get_entity(string $type, string $id): ?array
	{
		$data = self::get_by_content_id($type, $id);
		return $data ? array('post_id' => self::find_post_id($type, $id), 'data' => $data, 'mt' => $GLOBALS['ptv_test_mt'][$type][$id] ?? array()) : null;
	}
	public static function set_connections_for(string $service_id, array $connections): void
	{
		$GLOBALS['ptv_test_connections'][$service_id] = $connections;
	}
	public static function get_connections(int $post_id): array
	{
		foreach ($GLOBALS['ptv_test_store'][self::CPT_SERVICE] ?? array() as $id => $data) {
			if (crc32(self::CPT_SERVICE . $id) === $post_id) {
				return $GLOBALS['ptv_test_connections'][$id] ?? array();
			}
		}
		return array();
	}
}

require_once __DIR__ . '/../includes/class-ptv-translator.php';
require_once __DIR__ . '/../includes/class-ptv-renderer.php';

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
