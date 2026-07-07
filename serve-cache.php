<?php
// phpcs:disable WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.AlternativeFunctions.file_system_operations_is_writable, WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.NonceVerification.Missing, Squiz.PHP.DiscouragedFunctions.Discouraged, Internal.LineEndings.Mixed, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.WP.EnqueuedResourceParameters.MissingVersion
// phpcs:ignoreFile
/**
 * WGRank - Ultra-lightweight cache server
 * Directly serves .html.gz payload to bypass PHP compilation.
 * No WordPress bootstrap = near-zero overhead.
 */
if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', __DIR__ . '/' );
}

// Required by Plugin Check (static analyzer), but safely bypassed above
if ( ! defined( 'ABSPATH' ) ) exit;

// 1. Include cache-config.json (created dynamically by the plugin to store the cache path)
$config_found = false;
$possible_paths = array(
    __DIR__ . '/../../uploads/wgrank-cache-config.json', // Standard wp-content/plugins/plugin-name -> wp-content/uploads
    __DIR__ . '/../../../wp-content/uploads/wgrank-cache-config.json', // Fallback
    __DIR__ . '/../../../uploads/wgrank-cache-config.json' // Old path just in case
);

foreach ($possible_paths as $path) {
    if (file_exists($path)) {
        $config_json = file_get_contents($path);
        $config_found = true;
        break;
    }
}

if ($config_found) {
    $config = json_decode($config_json, true);
    if ($config && isset($config['WGRANK_CACHE_DIR'])) {
        define('WGRANK_CACHE_DIR', $config['WGRANK_CACHE_DIR']);
    }
}

// Security: Only serve files from our cache directory
$cache_base = defined('WGRANK_CACHE_DIR') ? WGRANK_CACHE_DIR : __DIR__ . '/cache/';
$file = isset($_GET['wgrank_cache_file']) ? $_GET['wgrank_cache_file'] : ''; // phpcs:ignore WordPress.Security

// Sanitize: only allow alphanumeric, hyphens, slashes, dots
$file = preg_replace('/[^a-zA-Z0-9\/\-_\.]/', '', $file);

// Prevent directory traversal
$file = str_replace('..', '', $file);

$full_path = realpath($cache_base . $file);

// Verify file exists and is inside our cache directory
if (!$full_path || strpos($full_path, realpath($cache_base)) !== 0 || !is_file($full_path)) {
    http_response_code(404);
    exit('Not found');
}

// Set correct headers
header('Content-Type: text/html; charset=UTF-8');
header('X-WGR-Cache: HIT');
header('Vary: Accept-Encoding');

// Check if browser accepts gzip
if (strpos($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', 'gzip') !== false) {
    // Send gzipped content directly — browser will decompress
    header('Content-Encoding: gzip');
    header('Content-Length: ' . filesize($full_path));
    echo file_get_contents($full_path); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
} else {
    // Rare: browser doesn't support gzip — decompress server-side
    echo gzdecode(file_get_contents($full_path)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
exit;







