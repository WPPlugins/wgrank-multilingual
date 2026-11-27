<?php
// phpcs:disable WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.AlternativeFunctions.file_system_operations_is_writable, WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.NonceVerification.Missing, Squiz.PHP.DiscouragedFunctions.Discouraged, Internal.LineEndings.Mixed, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.WP.EnqueuedResourceParameters.MissingVersion
/**
 * Plugin Name:       WGRank Translate – Fast & Indexable Multilingual Translation
 * Plugin URI:        https://wgrank.com/
 * Description:       Automatically translate your WordPress site into 100+ languages. Features advanced AI translation, separate SEO sitemaps for each language, automatic Hreflang tags, high-performance caching, and content exclusion controls. The professional multilingual SEO solution.
 * Version:           1.2.8
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Anil Singh
 * Author URI:        https://wgrank.com/
 * Text Domain:       wgrank-multilingual
 * Domain Path:       /languages
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('WGRANK_VERSION', '1.2.8');
define('WGRANK_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('WGRANK_PLUGIN_URL', plugin_dir_url(__FILE__));
define('WGRANK_PLUGIN_BASENAME', plugin_basename(__FILE__));

// Backend API endpoint

define('WGRANK_TDN_URL', 'https://tdn.wgrank.com');

/**
 * Main WGRank Class
 */
class WGRANK_Global_Rank {
    
    /**
     * Instance of this class
     */
    private static $instance = null;
    
    /**
     * Get instance
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    private function __construct() {
        $this->includes();
        $this->init_hooks();
    }
    
    /**
     * Include required files
     */
    private function includes() {
        require_once WGRANK_PLUGIN_DIR . 'includes/class-wgrank-helper.php';
        require_once WGRANK_PLUGIN_DIR . 'includes/class-wgrank-admin.php';
        require_once WGRANK_PLUGIN_DIR . 'includes/class-wgrank-dashboard.php';
        require_once WGRANK_PLUGIN_DIR . 'includes/class-wgrank-settings.php';
        require_once WGRANK_PLUGIN_DIR . 'includes/class-wgrank-sitemap.php';

        require_once WGRANK_PLUGIN_DIR . 'includes/class-wgrank-cache.php';
        require_once WGRANK_PLUGIN_DIR . 'includes/class-wgrank-advanced.php';
        require_once WGRANK_PLUGIN_DIR . 'includes/class-wgrank-translator.php';
        require_once WGRANK_PLUGIN_DIR . 'includes/class-wgrank-rewrite.php';
        require_once WGRANK_PLUGIN_DIR . 'includes/class-wgrank-switcher.php';
        require_once WGRANK_PLUGIN_DIR . 'includes/class-wgrank-blocks.php';
        require_once WGRANK_PLUGIN_DIR . 'includes/class-wgrank-elementor.php';
    }
    
    /**
     * Initialize hooks
     */
    private function init_hooks() {
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
        
        add_action('plugins_loaded', array($this, 'init'));
        add_action('admin_init', array($this, 'check_database_tables'));
        add_filter('plugin_action_links_' . WGRANK_PLUGIN_BASENAME, array($this, 'add_plugin_action_links'));
        add_filter('load_textdomain_mofile', array($this, 'fallback_to_two_letter_mofile'), 10, 2);
    }

    /**
     * Fallback to 2-letter language code .mo file if WP locale file is not found
     */
    public function fallback_to_two_letter_mofile($mofile, $domain) {
        if ($domain === 'wgrank-multilingual' && !file_exists($mofile)) {
            $locale = determine_locale();
            $lang_code = substr($locale, 0, 2);
            $fallback_mofile = WGRANK_PLUGIN_DIR . 'languages/wgrank-multilingual-' . $lang_code . '.mo';
            if (file_exists($fallback_mofile)) {
                return $fallback_mofile;
            }
        }
        return $mofile;
    }

    /**
     * Add Settings link to plugins page
     */
    public function add_plugin_action_links($links) {
        $settings_link = '<a href="admin.php?page=wgrank-settings">' . __('Settings', 'wgrank-multilingual') . '</a>';
        array_unshift($links, $settings_link);
        return $links;
    }

    /**
     * Ensure DB tables exist on admin load (useful for manual zip updates)
     */
    public function check_database_tables() {
        if (get_option('wgrank_version') !== WGRANK_VERSION) {
            $this->activate();
            update_option('wgrank_version', WGRANK_VERSION);
        }
    }
    
    /**
     * Initialize plugin
     */
    public function init() {
        // Translations are automatically loaded by WordPress 4.6+ 
        
        // Always initialize admin menu (even without license)
        if (is_admin()) {
            WGRANK_Admin::get_instance();
        }


        // Check license for frontend translation functionality
        
        
        // Initialize translator for frontend (only with valid license)
        WGRANK_Translator::get_instance();
        WGRANK_Rewrite::get_instance();
        WGRANK_Switcher::get_instance();
        
        // Initialize Gutenberg blocks
        WGRANK_Blocks::get_instance();

        // Initialize Elementor widgets
        WGRANK_Elementor::get_instance();
        
        // Initialize caching and automatic invalidation
        WGRANK_Cache::init_js_caching();
        WGRANK_Cache::init_hooks();

        // Initialize automatic sitemap generation on content updates
        WGRANK_Sitemap::init_hooks();
    }
    
    /**
     * Plugin activation
     */
    public function activate() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        // Create settings table
        $table_settings = $wpdb->prefix . 'wgrank_settings';
        $sql_settings = "CREATE TABLE $table_settings (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            setting_key varchar(255) NOT NULL,
            setting_value longtext,
            PRIMARY KEY  (id),
            UNIQUE KEY setting_key (setting_key)
        ) $charset_collate;";
        
        // Create cache table
        $table_cache = $wpdb->prefix . 'wgrank_cache';
        $sql_cache = "CREATE TABLE $table_cache (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            url varchar(500) NOT NULL,
            language varchar(10) NOT NULL,
            content longtext,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY url_lang (url, language)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql_settings);
        dbDelta($sql_cache);
        
        // Set default settings
        $this->set_default_settings();
        
        // Flush rewrite rules
        flush_rewrite_rules();
        
        // Update htaccess with high-performance rules
        require_once WGRANK_PLUGIN_DIR . 'includes/class-wgrank-rewrite.php';
        WGRANK_Rewrite::get_instance()->update_htaccess();
    }
    
    /**
     * Set default settings
     */
    private function set_default_settings() {
        global $wpdb;
        $table = $wpdb->prefix . 'wgrank_settings';
        
        // Safety check: make sure the table exists before querying it
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") !== $table) { // phpcs:ignore
            return;
        }
        
        $defaults = array(
            'enabled_languages' => json_encode(array()),
            'source_language'   => 'en',
            'lang_href'         => '1',
            'canonical_tag'     => '1',
            'content_types'     => json_encode(array('post', 'page')),
            'tdn_enabled'       => '1',
        );
        
        foreach ($defaults as $key => $value) {
            $exists = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE setting_key = %s", $key)); // phpcs:ignore
            if (!$exists) {
                $this->update_setting($key, $value);
            }
        }
    }
    
    /**
     * Update setting
     */
    private function update_setting($key, $value) {
        global $wpdb;
        $table = $wpdb->prefix . 'wgrank_settings';
        
        $wpdb->replace(
            $table,
            array(
                'setting_key' => $key,
                'setting_value' => $value
            ),
            array('%s', '%s')
        );
    }
    
    /**
     * Plugin deactivation
     */
    public function deactivate() {
        // Flush rewrite rules
        flush_rewrite_rules();
    }
}

/**
 * Initialize the plugin
 */
function wgrank_init() {
    return WGRANK_Global_Rank::get_instance();
}

// Start the plugin
wgrank_init();






