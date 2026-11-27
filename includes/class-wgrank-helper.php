<?php
// phpcs:disable WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.AlternativeFunctions.file_system_operations_is_writable, WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.NonceVerification.Missing, Squiz.PHP.DiscouragedFunctions.Discouraged, Internal.LineEndings.Mixed, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.WP.EnqueuedResourceParameters.MissingVersion
/**
 * WGR Helper Class
 * Common helper functions for admin pages
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class WGRANK_Helper {
    
    /**
     * Render tab navigation
     */
    public static function render_tabs($current_page = 'wgrank-multilingual') {
        $tabs = array(
            'wgrank-multilingual' => array(
                'title' => esc_html__('Dashboard', 'wgrank-multilingual'),
                'icon' => 'dashicons-dashboard'
            ),
            'wgrank-settings' => array(
                'title' => esc_html__('Settings', 'wgrank-multilingual'),
                'icon' => 'dashicons-admin-settings'
            ),
            'wgrank-sitemap' => array(
                'title' => esc_html__('Sitemap', 'wgrank-multilingual'),
                'icon' => 'dashicons-location'
            ),

            'wgrank-cache' => array(
                'title' => esc_html__('Translations', 'wgrank-multilingual'),
                'icon' => 'dashicons-database'
            ),
            'wgrank-advanced' => array(
                'title' => esc_html__('Advanced', 'wgrank-multilingual'),
                'icon' => 'dashicons-admin-tools'
            ),
            
        );
        
        ?>
        <div class="wgrank-tabs">
            <?php foreach ($tabs as $page => $tab): 
                $active_class = ($current_page === $page) ? 'nav-tab-active' : ''; ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=' . $page)); ?>" 
                   class="wgrank-tab <?php echo esc_attr($active_class); ?>">
                    <span class="dashicons <?php echo esc_attr($tab['icon']); ?>"></span>
                    <?php echo esc_html($tab['title']); ?>
                </a>
            <?php endforeach; ?>
        </div>
        <?php
    }
    
    /**
     * Render header with logo and tabs
     */
    public static function render_header($title, $current_page = 'wgrank-multilingual') {
        ?>
        <!-- Standard WP Classes for Notice Placement -->
        <h1 class="wp-heading-inline screen-reader-text"><?php echo esc_html($title); ?></h1>
        <hr class="wp-header-end">
        
        <div class="wgrank-header">
            <div class="wgrank-header-top">
                <img src="<?php echo esc_url(WGRANK_PLUGIN_URL); ?>logo.png" alt="WGRank" class="wgrank-logo">
                <span class="wgrank-version">v <?php echo esc_attr(WGRANK_VERSION); ?></span>
            </div>
            <?php self::render_tabs($current_page); ?>
        </div>
        <?php
    }
    /**
     * Get Cache Directory
     */
    public static function get_cache_dir() {
        $upload_dir = wp_upload_dir();
        $cache_dir = $upload_dir['basedir'] . '/wgrank-cache/';
        if (!file_exists($cache_dir)) {
            wp_mkdir_p($cache_dir);
        }
        return $cache_dir;
    }

    /**
     * Log message to debug file
     */
    public static function get_log_file() {
        $upload_dir = wp_upload_dir();
        $log_dir = $upload_dir['basedir'] . '/wgrank';
        if (!file_exists($log_dir)) {
            wp_mkdir_p($log_dir);
        }
        return $log_dir . '/debug_log.txt';
    }
    public static function get_log_url() {
        $upload_dir = wp_upload_dir();
        return $upload_dir['baseurl'] . '/wgrank/debug_log.txt';
    }

    public static function log($message) {
        // Check if debug mode is enabled
        // Also respect global WP_DEBUG constant for extra safety in production
        if (get_option('wgrank_debug_mode') !== '1' && (!defined('WP_DEBUG') || !WP_DEBUG)) {
            return;
        }
        
        $log_file = self::get_log_file();
        $timestamp = gmdate('Y-m-d H:i:s');
        if (is_array($message) || is_object($message)) {
            $message = print_r($message, true); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r
        }
        $entry = "[$timestamp] " . $message . PHP_EOL;
        
        // Check if directory is writable or file is writable
        $log_dir = dirname($log_file);
        if (!is_dir($log_dir) || !is_writable($log_dir)) {
            if (!file_exists($log_file) || !is_writable($log_file)) {
                return;
            }
        }

        // Append new log entry safely
        @file_put_contents($log_file, $entry, FILE_APPEND);

        // Auto-rotation / Truncation
        // Limit to 1500 lines and strictly keep size under 5MB
        if (!file_exists($log_file)) {
            return;
        }
        clearstatcache(true, $log_file);
        $size = @filesize($log_file);
        
        // Failsafe if file balloons unexpectedly above 5MB
        if ($size && $size > 5 * 1024 * 1024) {
            // Read only last ~1MB to avoid memory limits and extract the last 1500 lines
            $content = @file_get_contents($log_file, false, null, -1000000); 
            if ($content !== false) {
                $lines = explode("\n", trim($content));
                if (count($lines) > 1500) {
                    $lines = array_slice($lines, -1500);
                }
                @file_put_contents($log_file, implode("\n", $lines) . "\n");
            }
        } else if ($size && ($size > 150 * 1024 || wp_rand(1, 15) === 1)) {
            // For normal file growth, run array slice check periodically to maintain strictly max 1500 lines.
            $lines = @file($log_file);
            if (is_array($lines) && count($lines) > 1500) {
                @file_put_contents($log_file, implode('', array_slice($lines, -1500)));
            }
        }
    }

    /**
     * Centralized method to get the source language (root language)
     */
    public static function get_source_language() {
        global $wpdb;
        $table = $wpdb->prefix . 'wgrank_settings';
        
        // 1. Try saved setting first
        $source = $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM $table WHERE setting_key = %s",
            'source_language'
        )); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.SchemaChange

        // 2. Get Site Locale (WPLANG is the setting in General Settings)
        $site_locale = get_option('WPLANG');
        if (empty($site_locale)) {
            $site_locale = get_locale(); // Fallback
        }
        
        // If it's explicitly 'en' or default, but the site locale is clearly NOT English
        // we force a re-detection to prevent link corruption.
        if (empty($source) || ($source === 'en' && stripos($site_locale, 'en') === false)) {
            $parts = explode('_', $site_locale);
            $lang  = $parts[0];
            
            if ($lang === 'zh') {
                return (stripos($site_locale, 'tw') !== false || stripos($site_locale, 'hk') !== false) ? 'zh-TW' : 'zh-CN';
            }
            return !empty($lang) ? $lang : 'en';
        }

        return $source;
    }

}






