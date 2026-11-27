<?php
/**
 * WGRank Elementor Widget Class
 * Defines the Language Switcher widget for Elementor page builder.
 */

if (!defined('ABSPATH')) {
    exit;
}

class WGRANK_Elementor_Widget extends \Elementor\Widget_Base {

    /**
     * Get widget name
     */
    public function get_name() {
        return 'wgrank_language_switcher';
    }

    /**
     * Get widget title
     */
    public function get_title() {
        return esc_html__('Language Switcher', 'wgrank-multilingual');
    }

    /**
     * Get widget icon
     */
    public function get_icon() {
        return 'eicon-globe';
    }

    /**
     * Get widget categories
     */
    public function get_categories() {
        return array('wgrank', 'general');
    }

    /**
     * Get widget keywords for search in Elementor panel
     */
    public function get_keywords() {
        return array(
            'language',
            'switcher',
            'translate',
            'multilingual',
            'wgrank',
            'translation',
            'flags',
            'elementor',
        );
    }

    /**
     * Register widget controls (modern Elementor)
     */
    protected function register_controls() {
        $this->start_controls_section(
            'section_content',
            array(
                'label' => esc_html__('Switcher Settings', 'wgrank-multilingual'),
            )
        );

        $this->add_control(
            'switcher_style',
            array(
                'label'       => esc_html__('Display Style', 'wgrank-multilingual'),
                'type'        => \Elementor\Controls_Manager::SELECT,
                'default'     => 'default',
                'options'     => array(
                    'default'   => esc_html__('Default (From Global Settings)', 'wgrank-multilingual'),
                    'flag_text' => esc_html__('Flag + Language Name', 'wgrank-multilingual'),
                    'flag_only' => esc_html__('Flag Only', 'wgrank-multilingual'),
                    'text_only' => esc_html__('Language Name Only', 'wgrank-multilingual'),
                ),
                'description' => esc_html__('Choose how you want the language switcher to appear.', 'wgrank-multilingual'),
            )
        );

        $this->add_responsive_control(
            'alignment',
            array(
                'label'     => esc_html__('Alignment', 'wgrank-multilingual'),
                'type'      => \Elementor\Controls_Manager::CHOOSE,
                'options'   => array(
                    'left'   => array(
                        'title' => esc_html__('Left', 'wgrank-multilingual'),
                        'icon'  => 'eicon-text-align-left',
                    ),
                    'center' => array(
                        'title' => esc_html__('Center', 'wgrank-multilingual'),
                        'icon'  => 'eicon-text-align-center',
                    ),
                    'right'  => array(
                        'title' => esc_html__('Right', 'wgrank-multilingual'),
                        'icon'  => 'eicon-text-align-right',
                    ),
                ),
                'default'   => 'left',
                'selectors' => array(
                    '{{WRAPPER}} .wgrank-elementor-switcher-wrapper' => 'text-align: {{VALUE}};',
                ),
            )
        );

        $settings_help_text = sprintf(
            /* translators: 1: opening link tag, 2: closing link tag */
            esc_html__('To enable or disable languages, visit %1$sWGRank Settings%2$s.', 'wgrank-multilingual'),
            '<a href="' . esc_url(admin_url('admin.php?page=wgrank-settings')) . '" target="_blank" rel="noopener noreferrer">',
            '</a>'
        );

        $this->add_control(
            'settings_help',
            array(
                'type'            => \Elementor\Controls_Manager::RAW_HTML,
                'raw'             => $settings_help_text,
                'content_classes' => 'elementor-descriptor',
            )
        );

        $this->end_controls_section();
    }

    /**
     * Backward compatibility for legacy Elementor versions (< 3.5.0)
     */
    protected function _register_controls() { // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
        $this->register_controls();
    }

    /**
     * Render widget output on frontend / editor canvas
     */
    protected function render() {
        $settings = $this->get_settings_for_display();
        $style = !empty($settings['switcher_style']) ? sanitize_text_field($settings['switcher_style']) : 'default';
        $alignment = !empty($settings['alignment']) ? sanitize_html_class($settings['alignment']) : 'left';

        $switcher = WGRANK_Switcher::get_instance();
        $switcher->enqueue_assets();

        $classes = array(
            'wgrank-elementor-switcher-wrapper',
            'wgrank-align-' . $alignment,
        );

        echo '<div class="' . esc_attr(implode(' ', $classes)) . '">';
        echo $switcher->render_switcher('elementor', $style); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '</div>';
    }
}
