<?php
/**
 * WGRank Elementor Integration Class
 * Handles registration and setup for Elementor Language Switcher Widget.
 */

if (!defined('ABSPATH')) {
    exit;
}

class WGRANK_Elementor {

    /**
     * Instance of this class
     */
    private static $instance = null;

    /**
     * Track if widget has been registered to avoid duplicate registration
     */
    private static $widget_registered = false;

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
        $this->init();
    }

    /**
     * Initialize Elementor hooks
     */
    public function init() {
        // Register custom category in Elementor panel
        add_action('elementor/elements/categories_registered', array($this, 'register_category'));

        // Register Elementor widget (Elementor v3.5.0+ uses elementor/widgets/register, older uses widgets_registered)
        add_action('elementor/widgets/register', array($this, 'register_widgets'));
        add_action('elementor/widgets/widgets_registered', array($this, 'register_widgets'));

        // Enqueue styles in Elementor visual editor and frontend
        add_action('elementor/editor/after_enqueue_styles', array($this, 'enqueue_editor_styles'));
        add_action('elementor/frontend/after_enqueue_styles', array($this, 'enqueue_frontend_styles'));
    }

    /**
     * Register WGRank category in Elementor panel
     */
    public function register_category($elements_manager) {
        $elements_manager->add_category(
            'wgrank',
            array(
                'title' => esc_html__('WGRank Multilingual', 'wgrank-multilingual'),
                'icon'  => 'eicon-globe',
            )
        );
    }

    /**
     * Register widget across all Elementor versions
     */
    public function register_widgets($widgets_manager) {
        if (self::$widget_registered) {
            return;
        }

        require_once WGRANK_PLUGIN_DIR . 'includes/class-wgrank-elementor-widget.php';

        if (method_exists($widgets_manager, 'register')) {
            $widgets_manager->register(new WGRANK_Elementor_Widget());
            self::$widget_registered = true;
        } elseif (method_exists($widgets_manager, 'register_widget_type')) {
            $widgets_manager->register_widget_type(new WGRANK_Elementor_Widget());
            self::$widget_registered = true;
        }
    }

    /**
     * Enqueue switcher styles in Elementor visual editor canvas
     */
    public function enqueue_editor_styles() {
        wp_enqueue_style(
            'wgrank-switcher',
            WGRANK_PLUGIN_URL . 'assets/css/wgrank-switcher.css',
            array(),
            WGRANK_VERSION
        );
    }

    /**
     * Enqueue switcher styles on frontend when Elementor widget is rendered
     */
    public function enqueue_frontend_styles() {
        wp_enqueue_style(
            'wgrank-switcher',
            WGRANK_PLUGIN_URL . 'assets/css/wgrank-switcher.css',
            array(),
            WGRANK_VERSION
        );
    }
}
