<?php
// phpcs:disable WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.AlternativeFunctions.file_system_operations_is_writable, WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.NonceVerification.Missing, Squiz.PHP.DiscouragedFunctions.Discouraged, Internal.LineEndings.Mixed, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.WP.EnqueuedResourceParameters.MissingVersion
/**
 * WGR Admin Class
 * Handles admin menu and page routing
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class WGRANK_Admin {
    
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
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        $icon_svg = $this->get_menu_icon();
        
        // Main menu
        add_menu_page(
            'WGRank',
            'WGRank',
            'manage_options',
            'wgrank-multilingual',
            array($this, 'dashboard_page'),
            $icon_svg,
            30
        );
        
        // Dashboard submenu
        add_submenu_page(
            'wgrank-multilingual',
            __('Dashboard', 'wgrank-multilingual'),
            __('Dashboard', 'wgrank-multilingual'),
            'manage_options',
            'wgrank-multilingual',
            array($this, 'dashboard_page')
        );
        
        // Settings submenu
        add_submenu_page(
            'wgrank-multilingual',
            __('Settings', 'wgrank-multilingual'),
            __('Settings', 'wgrank-multilingual'),
            'manage_options',
            'wgrank-settings',
            array($this, 'settings_page')
        );
        
        // Sitemap submenu
        add_submenu_page(
            'wgrank-multilingual',
            __('Sitemap', 'wgrank-multilingual'),
            __('Sitemap', 'wgrank-multilingual'),
            'manage_options',
            'wgrank-sitemap',
            array($this, 'sitemap_page')
        );
        

        // Cache submenu
        add_submenu_page(
            'wgrank-multilingual',
            __('Translations', 'wgrank-multilingual'),
            __('Translations', 'wgrank-multilingual'),
            'manage_options',
            'wgrank-cache',
            array($this, 'cache_page')
        );
        
        // Advanced submenu
        add_submenu_page(
            'wgrank-multilingual',
            __('Advanced', 'wgrank-multilingual'),
            __('Advanced', 'wgrank-multilingual'),
            'manage_options',
            'wgrank-advanced',
            array($this, 'advanced_page')
        );
        
        
    }
    
    /**
     * Get menu icon from SVG file
     */
    private function get_menu_icon() {
        $icon_path = WGRANK_PLUGIN_DIR . 'icon.svg';
        
        if (file_exists($icon_path)) {
            $svg_content = file_get_contents($icon_path);
            // Encode SVG for use in menu
            return 'data:image/svg+xml;base64,' . base64_encode($svg_content);
        }
        
        return 'dashicons-translation';
    }
    
    /**
     * Dashboard page
     */
    public function dashboard_page() {
        $dashboard = new WGRANK_Dashboard();
        $dashboard->render();
    }
    
    /**
     * Settings page
     */
    public function settings_page() {
        $settings = new WGRANK_Settings();
        $settings->render();
    }
    
    /**
     * Sitemap page
     */
    public function sitemap_page() {
        $sitemap = new WGRANK_Sitemap();
        $sitemap->render();
    }
    
    /**
     * Cache page
     */
    public function cache_page() {
        $cache = new WGRANK_Cache();
        $cache->render();
    }
    
    /**
     * Advanced page
     */
    public function advanced_page() {
        $advanced = new WGRANK_Advanced();
        $advanced->render();
    }
    
    
    
    /**
     * Enqueue admin assets
     */
    public function enqueue_admin_assets($hook) {
        // Only load on our plugin pages
        if (strpos($hook, 'wgr') === false && strpos($hook, 'wgrank-multilingual') === false) {
            return;
        }
        
        // Enqueue CSS with cache busting
        $css_file = WGRANK_PLUGIN_DIR . 'assets/css/admin.css';
        $css_version = file_exists($css_file) ? filemtime($css_file) : WGRANK_VERSION;
        
        wp_enqueue_style(
            'wgrank-admin-css',
            WGRANK_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            $css_version
        );
        
        // Enqueue JS
        $js_file = WGRANK_PLUGIN_DIR . 'assets/js/admin.js';
        $js_version = file_exists($js_file) ? filemtime($js_file) : WGRANK_VERSION;
        wp_enqueue_script(
            'wgrank-admin-js',
            WGRANK_PLUGIN_URL . 'assets/js/admin.js',
            array('jquery'),
            $js_version,
            true
        );
        
        // Localize script
        wp_localize_script('wgrank-admin-js', 'wgrAdmin', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('wgrank-admin-nonce'),
            'pluginUrl' => WGRANK_PLUGIN_URL
        ));
    }
}






