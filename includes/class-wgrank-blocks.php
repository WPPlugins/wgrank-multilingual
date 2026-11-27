<?php
/**
 * WGRank Gutenberg Blocks Class
 * Handles registration and rendering for WGRank Gutenberg blocks.
 */

if (!defined('ABSPATH')) {
    exit;
}

class WGRANK_Blocks {

    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('init', array($this, 'register_blocks'));

        // Register custom block category
        if (version_compare(get_bloginfo('version'), '5.8', '>=')) {
            add_filter('block_categories_all', array($this, 'register_block_category'), 10, 2);
        } else {
            add_filter('block_categories', array($this, 'register_block_category'), 10, 2);
        }
    }

    /**
     * Register WGRank block category
     */
    public function register_block_category($categories, $block_editor_context = null) {
        $category_slugs = wp_list_pluck($categories, 'slug');
        if (!in_array('wgrank', $category_slugs, true)) {
            $categories[] = array(
                'slug'  => 'wgrank',
                'title' => __('WGRank Multilingual', 'wgrank-multilingual'),
                'icon'  => 'translation',
            );
        }
        return $categories;
    }

    /**
     * Register blocks and their assets
     */
    public function register_blocks() {
        if (!function_exists('register_block_type')) {
            return;
        }

        // Register editor script
        $js_file = WGRANK_PLUGIN_DIR . 'assets/js/wgrank-blocks.js';
        $js_ver  = file_exists($js_file) ? filemtime($js_file) : WGRANK_VERSION;
        wp_register_script(
            'wgrank-blocks-js',
            WGRANK_PLUGIN_URL . 'assets/js/wgrank-blocks.js',
            array('wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render'),
            $js_ver,
            true
        );

        // Pass localized data to script
        wp_localize_script('wgrank-blocks-js', 'wgrankBlockData', array(
            'pluginUrl'   => WGRANK_PLUGIN_URL,
            'settingsUrl' => admin_url('admin.php?page=wgrank-settings'),
        ));

        // Register editor styles
        $editor_css_file = WGRANK_PLUGIN_DIR . 'assets/css/wgrank-blocks-editor.css';
        $editor_css_ver  = file_exists($editor_css_file) ? filemtime($editor_css_file) : WGRANK_VERSION;
        wp_register_style(
            'wgrank-blocks-editor-css',
            WGRANK_PLUGIN_URL . 'assets/css/wgrank-blocks-editor.css',
            array('wgrank-switcher'),
            $editor_css_ver
        );

        // Ensure frontend switcher CSS is also registered
        $switcher_css_file = WGRANK_PLUGIN_DIR . 'assets/css/wgrank-switcher.css';
        $switcher_css_ver  = file_exists($switcher_css_file) ? filemtime($switcher_css_file) : WGRANK_VERSION;
        wp_register_style(
            'wgrank-switcher',
            WGRANK_PLUGIN_URL . 'assets/css/wgrank-switcher.css',
            array(),
            $switcher_css_ver
        );

        // 1. Language Switcher Block
        register_block_type('wgrank/language-switcher', array(
            'api_version'     => 2,
            'editor_script'   => 'wgrank-blocks-js',
            'editor_style'    => 'wgrank-blocks-editor-css',
            'style'           => 'wgrank-switcher',
            'render_callback' => array($this, 'render_language_switcher_block'),
            'attributes'      => array(
                'style' => array(
                    'type'    => 'string',
                    'default' => 'default',
                ),
                'align' => array(
                    'type'    => 'string',
                    'default' => '',
                ),
            ),
            'supports'        => array(
                'align'           => array('left', 'center', 'right'),
                'customClassName' => true,
                'spacing'         => array(
                    'margin'  => true,
                    'padding' => true,
                ),
            ),
        ));

        // 2. Do Not Translate Block
        register_block_type('wgrank/notranslate', array(
            'api_version'   => 2,
            'editor_script' => 'wgrank-blocks-js',
            'editor_style'  => 'wgrank-blocks-editor-css',
            'supports'      => array(
                'html'            => false,
                'customClassName' => true,
            ),
        ));
    }

    /**
     * Render callback for Language Switcher Block
     */
    public function render_language_switcher_block($attributes, $content = '') {
        $style = !empty($attributes['style']) ? sanitize_text_field($attributes['style']) : 'default';
        $switcher = WGRANK_Switcher::get_instance();

        // Ensure frontend JS and CSS are enqueued
        if (!is_admin()) {
            $switcher->enqueue_assets();
        }

        $align = !empty($attributes['align']) ? sanitize_html_class($attributes['align']) : '';
        $custom_class = !empty($attributes['className']) ? sanitize_html_class($attributes['className']) : '';

        $wrapper_classes = array('wgrank-block-language-switcher');
        if ($align) {
            $wrapper_classes[] = 'align' . $align;
        }
        if ($custom_class) {
            $wrapper_classes[] = $custom_class;
        }

        $switcher_html = $switcher->render_switcher('block', $style);

        if (empty($switcher_html)) {
            return '';
        }

        return sprintf(
            '<div class="%s">%s</div>',
            esc_attr(implode(' ', $wrapper_classes)),
            $switcher_html
        );
    }
}
