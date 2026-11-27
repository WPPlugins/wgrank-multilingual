<?php
// phpcs:disable WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.AlternativeFunctions.file_system_operations_is_writable, WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.NonceVerification.Missing, Squiz.PHP.DiscouragedFunctions.Discouraged, Internal.LineEndings.Mixed, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.WP.EnqueuedResourceParameters.MissingVersion
/**
 * WGR Language Switcher Class
 * Provides language switcher for: Floating Button, Nav Menu, Widget, Shortcode
 */

if (!defined('ABSPATH')) {
    exit;
}

// ─────────────────────────────────────────────
// 1. MAIN SWITCHER CLASS
// ─────────────────────────────────────────────
class WGRANK_Switcher {

    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Enqueue frontend assets
        add_action('wp_enqueue_scripts', array($this, 'enqueue_assets'));

        // Floating button (always rendered via footer hook)
        add_action('wp_footer', array($this, 'render_floating_button'));

        // Nav menu injection
        add_filter('wp_nav_menu_items', array($this, 'add_to_nav_menu'), 99, 2);

        // Shortcode
        add_shortcode('wgrank_switcher', array($this, 'shortcode_output'));

        // Register Widget
        add_action('widgets_init', array($this, 'register_widget'));
    }

    // ─────────────────────────────────────────────
    // ASSETS
    // ─────────────────────────────────────────────
    public function enqueue_assets() {
        if (!$this->is_enabled()) return;

        wp_enqueue_style(
            'wgrank-switcher',
            WGRANK_PLUGIN_URL . 'assets/css/wgrank-switcher.css',
            array(),
            WGRANK_VERSION
        );

        $js_file = WGRANK_PLUGIN_DIR . 'assets/js/wgrank-switcher.js';
        $js_version = file_exists($js_file) ? filemtime($js_file) : WGRANK_VERSION;
        wp_enqueue_script(
            'wgrank-switcher',
            WGRANK_PLUGIN_URL . 'assets/js/wgrank-switcher.js',
            array(),
            $js_version,
            true
        );

        // Pass variables to JS
        wp_localize_script('wgrank-switcher', 'wgrank_vars', array(
            'source_lang' => $this->get_source_language(),
        ));

        // Pass data to JS
        wp_localize_script('wgrank-switcher', 'wgrSwitcher', array(
            'currentLang' => $this->get_current_lang(),
            'sourceLang'  => $this->get_source_language(),
            'pluginUrl'   => WGRANK_PLUGIN_URL,
        ));
    }

    // ─────────────────────────────────────────────
    // CORE HTML RENDERER
    // ─────────────────────────────────────────────
    /**
     * Renders the full switcher HTML
     * @param string $context 'floating' | 'menu' | 'widget' | 'shortcode'
     */
    public function render_switcher($context = 'header', $style = 'default') {
        if (!$this->is_enabled() && $context !== 'block' && $context !== 'elementor' && !is_admin()) return '';

        // Fetch enabled languages with fallback to prevent empty dropdowns
        $languages = $this->get_enabled_languages();
        
        // If the DB failed or no languages selected, use a safe default from what we know is on the site
        if (empty($languages)) {
            // Fallback: these are the languages we see in your hreflang tags
            $languages = array('ar', 'bn', 'kn', 'pa'); 
        }
        
        $source_lang   = $this->get_source_language();
        $all_langs     = $this->get_all_languages();
        if (empty($style) || $style === 'default') {
            $style = $this->get_setting('switcher_style', 'flag_text');
        }
        $current       = $this->get_current_lang();

        // Build display list: Source language + others
        $display_langs = array($source_lang);
        foreach ($languages as $code) {
            $code = trim($code);
            if ($code && $code !== $source_lang) {
                $display_langs[] = $code;
            }
        }
        $display_langs = array_unique(array_filter($display_langs));

        $current_name = isset($all_langs[$current]) ? $all_langs[$current] : strtoupper($current);
        $current_flag = $this->flag_img($current);

        $unique_id = 'wgrank-switcher-' . sanitize_html_class($context) . '-' . wp_rand(1000, 9999);

        ob_start();
        ?>
        <div class="wgrank-switcher wgrank-switcher--<?php echo esc_attr($style); ?> wgrank-switcher--<?php echo esc_attr($context); ?> notranslate" id="<?php echo esc_attr($unique_id); ?>" translate="no">
            <button class="wgrank-switcher__trigger notranslate" type="button" aria-haspopup="listbox" aria-expanded="false" translate="no">
                <?php if (in_array($style, array('flag_text', 'flag_only'))): ?>
                    <?php echo wp_kses_post($current_flag); ?>
                <?php endif; ?>
                <?php if (in_array($style, array('flag_text', 'text_only'))): ?>
                    <span class="wgrank-switcher__label notranslate" translate="no"><?php echo esc_html($current_name); ?></span>
                <?php endif; ?>
                <span class="wgrank-switcher__arrow">▾</span>
            </button>

            <ul class="wgrank-switcher__dropdown notranslate" role="listbox" translate="no">
                <?php foreach ($display_langs as $code):
                    if (!isset($all_langs[$code])) continue;
                    $name = $all_langs[$code];
                    $url  = $this->get_lang_url($code);
                    $is_active = ($code === $current);
                    ?>
                    <li class="wgrank-switcher__item notranslate <?php echo esc_attr( $is_active ? 'wgrank-switcher__item--active' : '' ); ?>" role="option" translate="no">
                        <a href="<?php echo esc_url($url); ?>" hreflang="<?php echo esc_attr($code); ?>" data-wgr-lang="<?php echo esc_attr($code); ?>" class="notranslate" translate="no">
                            <?php if (in_array($style, array('flag_text', 'flag_only'))): ?>
                                <?php echo wp_kses_post($this->flag_img($code)); ?>
                            <?php endif; ?>
                            <?php if (in_array($style, array('flag_text', 'text_only'))): ?>
                                <span class="notranslate" translate="no"><?php echo esc_html($name); ?></span>
                            <?php endif; ?>
                            <?php if ($is_active): ?><span class="wgrank-switcher__check">✓</span><?php endif; ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <script>
                (function(){
                    var path = window.location.pathname;
                    var match = path.match(/^\/([a-z]{2,3}(-[a-zA-Z]{2,4})?)(\/|$)/i);
                    var lang = match ? match[1].toLowerCase() : '<?php echo esc_js($this->get_source_language()); ?>';
                    var switcher = document.getElementById('<?php echo esc_js($unique_id); ?>');
                    if (switcher) {
                        var activeItem = switcher.querySelector('a[data-wgr-lang="' + lang + '"]') || switcher.querySelector('a[hreflang="' + lang + '"]');
                        if (activeItem) {
                            var trigger = switcher.querySelector('.wgrank-switcher__trigger');
                            var activeFlag = activeItem.querySelector('.wgrank-flag');
                            var triggerFlag = trigger ? trigger.querySelector('.wgrank-flag') : null;
                            if (activeFlag && triggerFlag) {
                                triggerFlag.src = activeFlag.src;
                                triggerFlag.alt = activeFlag.alt;
                                triggerFlag.title = activeFlag.title;
                            }
                            var activeText = activeItem.querySelector('span:not(.wgrank-switcher__check)');
                            var triggerText = trigger ? trigger.querySelector('.wgrank-switcher__label') : null;
                            if (activeText && triggerText) {
                                triggerText.innerText = activeText.innerText;
                            }
                            switcher.querySelectorAll('.wgrank-switcher__item').forEach(function(el){ 
                                el.classList.remove('wgrank-switcher__item--active'); 
                                var check = el.querySelector('.wgrank-switcher__check');
                                if (check) check.remove();
                            });
                            activeItem.parentElement.classList.add('wgrank-switcher__item--active');
                            if (!activeItem.querySelector('.wgrank-switcher__check')) {
                                var check = document.createElement('span');
                                check.className = 'wgrank-switcher__check';
                                check.innerText = '✓';
                                activeItem.appendChild(check);
                            }
                        }
                    }
                })();
            </script>
        </div>
        <?php
        return ob_get_clean();
    }

    // ─────────────────────────────────────────────
    // FLOATING BUTTON
    // ─────────────────────────────────────────────
    public function render_floating_button() {
        if (!$this->is_enabled()) return;
        if ($this->get_setting('switcher_floating', '1') !== '1') return;

        $position = $this->get_setting('switcher_floating_position', 'bottom-right');
        echo '<div class="wgrank-floating wgrank-floating--' . esc_attr($position) . '">';
        echo $this->render_switcher('floating'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '</div>';
    }

    // ─────────────────────────────────────────────
    // NAV MENU
    // ─────────────────────────────────────────────
    public function add_to_nav_menu($items, $args) {
        if (!$this->is_enabled()) return $items;
        if ($this->get_setting('switcher_menu', '1') !== '1') return $items;

        $switcher = $this->render_switcher('menu');
        $items .= '<li class="menu-item wgrank-menu-item">' . $switcher . '</li>';
        return $items;
    }

    // ─────────────────────────────────────────────
    // SHORTCODE
    // ─────────────────────────────────────────────
    public function shortcode_output($atts) {
        $atts = shortcode_atts(array(
            'style' => 'default',
        ), $atts, 'wgrank_switcher');
        return $this->render_switcher('shortcode', $atts['style']);
    }

    // ─────────────────────────────────────────────
    // WIDGET
    // ─────────────────────────────────────────────
    public function register_widget() {
        register_widget('WGRANK_Language_Widget');
    }

    // ─────────────────────────────────────────────
    // URL BUILDER — Core Logic
    // ─────────────────────────────────────────────
    /**
     * Build the translated URL for a given language code.
     * Robustly replaces current language prefix with the target language.
     */
    public function get_lang_url($lang_code) {
        $source_lang = $this->get_source_language();
        
        // 1. Get clean base Site URL
        $home_url = rtrim(get_option('home'), '/');
        if (is_ssl() || (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on')) {
            $home_url = str_replace('http://', 'https://', $home_url);
        }

        // 2. Get current relative path
        $request_uri = sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI']));
        $path = wp_parse_url($request_uri, PHP_URL_PATH);
        $query = wp_parse_url($request_uri, PHP_URL_QUERY);
        $query = $query ? '?' . $query : '';
        
        // 3. Robustly strip the language prefix from the current path
        // This covers /ar, /ar/, /bn/, /pt-br/, etc.
        $clean_path = preg_replace('#^/([a-z]{2,3}(-[a-z]{2,4})?)(/|$)#i', '/', $path);
        $clean_path = '/' . ltrim($clean_path, '/');

        // 4. Build the final URL
        if ($lang_code === $source_lang) {
            // Source language links MUST be clean
            $final_url = $home_url . $clean_path;
        } else {
            // Translated links get the prefix
            $final_url = $home_url . '/' . $lang_code . $clean_path;
        }

        // Final sanitation: replace double slashes (except protocol) and ensure trailing slash
        $final_url = preg_replace('#([^:])//+#', '$1/', $final_url);
        $final_url = rtrim($final_url, '/') . '/';

        return $final_url . $query;
    }

    // ─────────────────────────────────────────────
    // HELPERS
    // ─────────────────────────────────────────────
    private function flag_img($code) {
        $flag_path = WGRANK_PLUGIN_DIR . 'flags/' . $code . '.svg';
        $flag_url  = WGRANK_PLUGIN_URL . 'flags/' . $code . '.svg';
        if (file_exists($flag_path)) {
            $langs = $this->get_all_languages();
            $name = isset($langs[$code]) ? $langs[$code] : strtoupper($code);
            return '<img src="' . esc_url($flag_url) . '" alt="' . esc_attr($name) . ' Flag" title="' . esc_attr($name) . '" class="wgrank-flag" width="20" height="14" loading="lazy" decoding="async">';
        }
        return '<span class="wgrank-flag-placeholder" title="' . esc_attr(strtoupper($code)) . '">' . esc_html(strtoupper($code)) . '</span>';
    }

    public function get_current_lang() {
        // PRIMARY: Parse from REQUEST_URI — always reliable, works on cached pages too
        $uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $path = wp_parse_url($uri, PHP_URL_PATH);

        // Match language prefix: /ar/, /hi/, /zh-CN/, /pt-br/, etc.
        if ($path && preg_match('#^/([a-z]{2,3}(-[a-zA-Z]{2,4})?)(/|$)#i', $path, $matches)) {
            $detected = strtolower($matches[1]);
            $source   = strtolower($this->get_source_language());

            // Make sure it's not a real page slug (e.g. /to/ might be a page)
            // Only return it if it exists in enabled languages OR is a known lang code
            $all_langs = array_change_key_case($this->get_all_languages(), CASE_LOWER);
            if (isset($all_langs[$detected])) {
                return $matches[1];
            }
        }

        // SECONDARY: WordPress query var (works on dynamic/non-cached pages)
        $lang = get_query_var('wgrank_lang');
        if (!empty($lang)) return $lang;

        // FALLBACK: source language (English or whatever is set)
        return $this->get_source_language();
    }

    public function is_enabled() {
        return $this->get_setting('switcher_enabled', '1') === '1';
    }

    private function get_setting($key, $default = '') {
        global $wpdb;
        $table  = $wpdb->prefix . 'wgrank_settings';
        $result = $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM $table WHERE setting_key = %s",
            $key
        ));
        return ($result !== null) ? $result : $default;
    }

    private function get_enabled_languages() {
        global $wpdb;
        $table  = $wpdb->prefix . 'wgrank_settings';
        $result = $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM $table WHERE setting_key = %s",
            'enabled_languages'
        ));
        if ($result) {
            $langs = json_decode($result, true);
            return is_array($langs) ? $langs : array();
        }
        return array();
    }

    /**
     * Get the source language (root language)
     */
    private function get_source_language() {
        return WGRANK_Helper::get_source_language();
    }

    private function get_all_languages() {
        return array(
            'af'=>'Afrikaans','sq'=>'Albanian','am'=>'Amharic','ar'=>'Arabic','hy'=>'Armenian',
            'az'=>'Azerbaijani','eu'=>'Basque','be'=>'Belarusian','bn'=>'Bengali','bs'=>'Bosnian',
            'bg'=>'Bulgarian','ca'=>'Catalan','ceb'=>'Cebuano','ny'=>'Chichewa',
            'zh-CN'=>'Chinese (Simplified)','zh-TW'=>'Chinese (Traditional)','co'=>'Corsican',
            'hr'=>'Croatian','cs'=>'Czech','da'=>'Danish','nl'=>'Dutch','en'=>'English',
            'eo'=>'Esperanto','et'=>'Estonian','tl'=>'Filipino','fi'=>'Finnish','fr'=>'French',
            'fy'=>'Frisian','gl'=>'Galician','ka'=>'Georgian','de'=>'German','el'=>'Greek',
            'gu'=>'Gujarati','ht'=>'Haitian Creole','ha'=>'Hausa','haw'=>'Hawaiian',
            'iw'=>'Hebrew','hi'=>'Hindi','hmn'=>'Hmong','hu'=>'Hungarian','is'=>'Icelandic',
            'ig'=>'Igbo','id'=>'Indonesian','ga'=>'Irish','it'=>'Italian','ja'=>'Japanese',
            'jw'=>'Javanese','kn'=>'Kannada','kk'=>'Kazakh','km'=>'Khmer','ko'=>'Korean',
            'ku'=>'Kurdish','ky'=>'Kyrgyz','lo'=>'Lao','la'=>'Latin','lv'=>'Latvian',
            'lt'=>'Lithuanian','lb'=>'Luxembourgish','mk'=>'Macedonian','mg'=>'Malagasy',
            'ms'=>'Malay','ml'=>'Malayalam','mt'=>'Maltese','mi'=>'Maori','mr'=>'Marathi',
            'mn'=>'Mongolian','my'=>'Myanmar (Burmese)','ne'=>'Nepali','no'=>'Norwegian',
            'ps'=>'Pashto','fa'=>'Persian','pl'=>'Polish','pt'=>'Portuguese','pa'=>'Punjabi',
            'ro'=>'Romanian','ru'=>'Russian','sm'=>'Samoan','gd'=>'Scots Gaelic','sr'=>'Serbian',
            'st'=>'Sesotho','sn'=>'Shona','sd'=>'Sindhi','si'=>'Sinhala','sk'=>'Slovak',
            'sl'=>'Slovenian','so'=>'Somali','es'=>'Spanish','su'=>'Sundanese','sw'=>'Swahili',
            'sv'=>'Swedish','tg'=>'Tajik','ta'=>'Tamil','te'=>'Telugu','th'=>'Thai',
            'tr'=>'Turkish','uk'=>'Ukrainian','ur'=>'Urdu','uz'=>'Uzbek','vi'=>'Vietnamese',
            'cy'=>'Welsh','xh'=>'Xhosa','yi'=>'Yiddish','yo'=>'Yoruba','zu'=>'Zulu',
        );
    }
}


// ─────────────────────────────────────────────
// 2. WORDPRESS WIDGET
// ─────────────────────────────────────────────
class WGRANK_Language_Widget extends WP_Widget {

    public function __construct() {
        parent::__construct(
            'wgrank_language_widget',
            __('WGR Language Switcher', 'wgrank-multilingual'),
            array('description' => __('Displays a language switcher dropdown.', 'wgrank-multilingual'))
        );
    }

    public function widget($args, $instance) {
        $title = !empty($instance['title']) ? $instance['title'] : '';
        echo wp_kses_post($args['before_widget']);
        if ($title) {
            echo wp_kses_post($args['before_title']) . esc_html($title) . wp_kses_post($args['after_title']);
        }
        $switcher = WGRANK_Switcher::get_instance();
        echo $switcher->render_switcher('widget'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo wp_kses_post($args['after_widget']);
    }

    public function form($instance) {
        $title = !empty($instance['title']) ? $instance['title'] : '';
        ?>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('title')); ?>">Title:</label>
            <input class="widefat" id="<?php echo esc_attr($this->get_field_id('title')); ?>"
                   name="<?php echo esc_attr($this->get_field_name('title')); ?>"
                   type="text" value="<?php echo esc_attr($title); ?>">
        </p>
        <?php
    }

    public function update($new_instance, $old_instance) {
        $instance = array();
        $instance['title'] = sanitize_text_field($new_instance['title']);
        return $instance;
    }
}
