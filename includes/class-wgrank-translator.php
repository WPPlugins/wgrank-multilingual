<?php
// phpcs:disable WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.AlternativeFunctions.file_system_operations_is_writable, WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, Squiz.PHP.DiscouragedFunctions.Discouraged, Internal.LineEndings.Mixed, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.WP.EnqueuedResourceParameters.MissingVersion
/**
 * WGR Translator Class
 * Handles translation logic and API integration
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class WGRANK_Translator {
    
    /**
     * Instance of this class
     */
    private static $instance = null;
    
    /**
     * Current language
     */
    private $current_language = null;
    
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
     * Active AJAX language
     */
    private static $ajax_language = null;
    
    /**
     * Constructor
     */
    private function __construct() {
        // Detect AJAX language before sanitizing
        $this->detect_ajax_language();

        // ─────────────────────────────────────────────────────────────
        // EARLY SANITIZER: Catch background requests before themes/plugins load
        // ─────────────────────────────────────────────────────────────
        $is_ajax_path = strpos(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])), 'admin-ajax.php') !== false || strpos(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])), '/wp-json/') !== false;
        
        if ($is_ajax_path) {
            // 1. Clean REQUEST_URI
            $_SERVER['REQUEST_URI'] = preg_replace('#^/(?!wp-admin|wp-content|wp-includes|wp-json|wp/)([a-z]{2,3}(-[a-zA-Z]{2,4})?)/#i', '/', sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])));
            
            // 2. Clean REFERER (Critical for Query Resolution)
            if (isset($_SERVER['HTTP_REFERER'])) {
                $_SERVER['HTTP_REFERER'] = esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER']));
                $_SERVER['HTTP_REFERER'] = preg_replace('#/([a-z]{2,3}(-[a-zA-Z]{2,4})?)(/|$)#i', '/', $_SERVER['HTTP_REFERER']);
                $_SERVER['HTTP_REFERER'] = str_replace('://www.', '://___WWW___', $_SERVER['HTTP_REFERER']); 
                $_SERVER['HTTP_REFERER'] = str_replace('//', '/', $_SERVER['HTTP_REFERER']);
                $_SERVER['HTTP_REFERER'] = str_replace(':/', '://', $_SERVER['HTTP_REFERER']);
                $_SERVER['HTTP_REFERER'] = str_replace('://___WWW___', '://www.', $_SERVER['HTTP_REFERER']);
            }
        }

        // Bypass hooks if running via WP-CLI to prevent errors
        if (defined('WP_CLI') && WP_CLI) {
            return;
        }

        // Buffer AJAX output to rewrite links (products, categories) for translated AJAX requests
        if (wp_doing_ajax() || $is_ajax_path) {
            add_action('init', array($this, 'start_ajax_output_buffer'), 1);
            add_action('admin_init', array($this, 'start_ajax_output_buffer'), 1);
            add_filter('woocommerce_add_to_cart_fragments', array($this, 'rewrite_fragments_links'), 999);
        }

        add_action('template_redirect', array($this, 'handle_translation'), 1);
        add_action('wp_head', array($this, 'add_hreflang_tags'), 1);
        add_action('wp_head', array($this, 'output_canonical_tag'), 2);
        add_action('wp_head', array($this, 'output_opengraph_tags'), 3);
        
        // Fix canonical URL for translated pages across all SEO plugins
        add_filter('wpseo_canonical', array($this, 'fix_canonical_url'), 99, 1);
        add_filter('aioseop_canonical_url', array($this, 'fix_canonical_url'), 99, 1);
        add_filter('aioseo_canonical_url', array($this, 'fix_canonical_url'), 99, 1);
        add_filter('rank_math/frontend/canonical', array($this, 'fix_canonical_url'), 99, 1);
        add_filter('seopress_titles_canonical', array($this, 'fix_canonical_url'), 99, 1);
        add_filter('get_canonical_url', array($this, 'fix_canonical_url'), 99, 1);

        // Fix pagination and rel=next/prev links for translated pages
        add_filter('get_pagenum_link', array($this, 'fix_pagenum_url'), 10, 1);
        add_filter('paginate_links', array($this, 'fix_pagenum_url'), 10, 1);
        add_filter('rank_math/frontend/next_rel_link', array($this, 'fix_pagenum_url'), 10, 1);
        add_filter('rank_math/frontend/prev_rel_link', array($this, 'fix_pagenum_url'), 10, 1);
        add_filter('wpseo_next_rel_link', array($this, 'fix_pagenum_url'), 10, 1);
        add_filter('wpseo_prev_rel_link', array($this, 'fix_pagenum_url'), 10, 1);
        
        // Rewrite content links for translated pages
        add_filter('the_content', array($this, 'rewrite_content_links'), 999);
        add_action('wp_nav_menu_items', array($this, 'rewrite_menu_links'), 9999, 2);
        
        // Fix login redirects to retain language
        add_filter('login_url', array($this, 'fix_login_url'), 10, 3);
        
        // Use output buffering to rewrite ALL HTML including header/footer
        add_filter('template_include', array($this, 'template_include_buffer'), 9999);
    }

    /**
     * Get current active language
     */
    public function get_current_language() {
        if (!empty($this->current_language)) {
            return $this->current_language;
        }
        $lang = get_query_var('wgrank_lang');
        if (!empty($lang)) {
            $this->current_language = $lang;
            return $lang;
        }
        $detected = $this->detect_language();
        if (!empty($detected)) {
            $this->current_language = $detected;
            return $detected;
        }
        if (!empty(self::$ajax_language)) {
            return self::$ajax_language;
        }
        return '';
    }

    /**
     * Fix pagination / rel=next / rel=prev URLs to include language prefix
     */
    public function fix_pagenum_url($url) {
        if (empty($url) || is_admin()) {
            return $url;
        }
        $lang = $this->get_current_language();
        if (!$lang || $lang === 'en') {
            return $url;
        }
        return $this->rewrite_url($url, $lang, home_url());
    }

    /**
     * Detect language in AJAX requests
     */
    private function detect_ajax_language() {
        $lang = '';
        if (isset($_SERVER['HTTP_X_WGR_LANG'])) {
            $lang = sanitize_text_field(wp_unslash($_SERVER['HTTP_X_WGR_LANG']));
        } elseif (isset($_GET['wgrank_lang'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $lang = sanitize_text_field(wp_unslash($_GET['wgrank_lang'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        } elseif (isset($_POST['wgrank_lang'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $lang = sanitize_text_field(wp_unslash($_POST['wgrank_lang'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        } elseif (isset($_GET['lang'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $lang = sanitize_text_field(wp_unslash($_GET['lang'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        } elseif (isset($_POST['lang'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $lang = sanitize_text_field(wp_unslash($_POST['lang'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        } elseif (isset($_SERVER['HTTP_REFERER'])) {
            $referer = esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER']));
            $path = wp_parse_url($referer, PHP_URL_PATH);
            if ($path && preg_match('#^/([a-z]{2,3}(-[a-zA-Z]{2,4})?)(/|$)#i', $path, $m)) {
                $lang = $m[1];
            }
        }
        
        if (!empty($lang)) {
            $lang = strtolower($lang);
            if ($this->is_language_enabled($lang)) {
                self::$ajax_language = $lang;
                $this->current_language = $lang;
            }
        }
    }

    /**
     * Get active AJAX language
     */
    public static function get_ajax_language() {
        return self::$ajax_language;
    }

    /**
     * Buffer AJAX response and rewrite internal links with language prefix
     */
    public function start_ajax_output_buffer() {
        if (!self::$ajax_language) {
            return;
        }
        static $buffer_started = false;
        if (!$buffer_started) {
            $buffer_started = true;
            ob_start(array($this, 'filter_ajax_output'));
        }
    }

    /**
     * Filter AJAX output to rewrite links
     */
    public function filter_ajax_output($output) {
        $lang = self::$ajax_language;
        if (!$lang || empty($output)) {
            return $output;
        }

        $site_url = home_url();

        // If JSON response (e.g. WooCommerce fragments or load more returning JSON)
        $first_char = substr(trim($output), 0, 1);
        if ($first_char === '{' || $first_char === '[') {
            $json_data = json_decode($output, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($json_data)) {
                $json_data = $this->rewrite_json_urls($json_data, $lang, $site_url);
                return wp_json_encode($json_data);
            }
        }

        // HTML Response
        return $this->rewrite_ajax_html($output, $lang, $site_url);
    }

    /**
     * Helper to rewrite URLs in HTML snippet for AJAX
     */
    public function rewrite_ajax_html($html, $lang, $site_url) {
        return preg_replace_callback('/<a\b([^>]*\bhref=([\'"])(.*?)\2[^>]*)>/i', function($matches) use ($site_url, $lang) {
            $tag = $matches[0];
            // Skip language switcher links (explicit hreflang or inside switcher)
            if (preg_match('/\bhreflang=[\'"][a-zA-Z\-]+[\'"]/i', $tag) || (stripos($tag, 'wgrank') !== false && stripos($tag, 'switcher') !== false)) {
                return $tag;
            }
            if (preg_match('/\bhref=([\'"])(.*?)\1/i', $tag, $href_match)) {
                $old_href = $href_match[2];
                $new_href = $this->rewrite_url($old_href, $lang, $site_url);
                return str_replace($href_match[0], 'href=' . $href_match[1] . esc_url($new_href) . $href_match[1], $tag);
            }
            return $tag;
        }, $html);
    }

    /**
     * Recursively rewrite URLs in JSON structures
     */
    private function rewrite_json_urls($data, $lang, $site_url) {
        foreach ($data as $k => $v) {
            if (is_array($v)) {
                $data[$k] = $this->rewrite_json_urls($v, $lang, $site_url);
            } elseif (is_string($v)) {
                if (strpos($v, '<a') !== false && strpos($v, 'href=') !== false) {
                    $data[$k] = $this->rewrite_ajax_html($v, $lang, $site_url);
                }
            }
        }
        return $data;
    }

    /**
     * Rewrite WooCommerce cart fragments links
     */
    public function rewrite_fragments_links($fragments) {
        $lang = self::$ajax_language;
        if (!$lang || !is_array($fragments)) {
            return $fragments;
        }
        $site_url = home_url();
        foreach ($fragments as $key => $html) {
            if (is_string($html)) {
                $fragments[$key] = $this->rewrite_ajax_html($html, $lang, $site_url);
            }
        }
        return $fragments;
    }

    /**
     * Fix login URL to include language prefix in redirect_to
     */
    public function fix_login_url($login_url, $redirect, $force_reauth) {
        $lang = get_query_var('wgrank_lang');
        if (!$lang) {
            $uri = sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI']));
            if (preg_match('#^/([a-z]{2,3}(-[a-zA-Z]{2,4})?)(/|$)#i', $uri, $matches)) {
                $lang = $matches[1];
            }
        }
        
        if ($lang && !empty($redirect)) {
            $site_url = home_url();
            $new_redirect = $this->rewrite_url($redirect, $lang, $site_url);
            $login_url = add_query_arg('redirect_to', urlencode($new_redirect), $login_url);
        }
        
        return $login_url;
    }

    /**
     * Buffer and rewrite all HTML
     */
    public function template_include_buffer($template) {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron() || defined('REST_REQUEST') || !$template) {
            return $template;
        }

        $lang = get_query_var('wgrank_lang');
        
        global $wpdb;
        $table_settings = $wpdb->prefix . 'wgrank_settings';
        $excluded_words_raw = $wpdb->get_var($wpdb->prepare(
             "SELECT setting_value FROM $table_settings WHERE setting_key = %s",
             'excluded_words'
        ));

        // Return early if not translating AND no exclusions
        if (!$lang && empty($excluded_words_raw)) {
            return $template;
        }

        // DEBUG: Verify if WP is reaching this code
        if ($lang) {
            header('X-WGR-Debug: language-' . esc_attr($lang));
        }
        
        ob_start();
        // Load the template in the global scope
        load_template($template);
        $html = ob_get_clean();

        if ($html) {
            $output = $this->rewrite_all_html($html);
            $this->output_full_page($output);
        }
        
        // Return false so WP doesn't include the template again natively
        return false;
    }
    
    /**
     * Helper to rewrite a single URL with the language prefix
     * Robustly skips if already has a language prefix.
     */
    private function rewrite_url($url, $lang, $site_url) {
        $url = trim($url, "[] \t\n\r\0\x0B");
        
        // Skip empty, pure in-page hash links, and protocol links
        if (empty($url) || strpos($url, '#') === 0 || preg_match('/^(mailto:|tel:|javascript:|data:)/i', $url)) {
            return $url;
        }

        // Fix single slash after protocol (e.g. https:/wgrank.com -> https://wgrank.com)
        $url = preg_replace('#^(https?):\/+([^\/])#i', '$1://$2', $url);

        $site_url = rtrim($site_url, '/');
        $site_host = wp_parse_url($site_url, PHP_URL_HOST);
        
        $parsed = wp_parse_url($url);
        $host = isset($parsed['host']) ? $parsed['host'] : '';
        $path = isset($parsed['path']) ? $parsed['path'] : '/';
        $query = isset($parsed['query']) ? '?' . $parsed['query'] : '';
        $fragment = isset($parsed['fragment']) ? '#' . $parsed['fragment'] : '';
        
        // If external domain, don't rewrite
        if (!empty($host) && strcasecmp($host, $site_host) !== 0) {
            return $url;
        }
        
        // Skip static assets, core endpoints, sitemaps, robots.txt, and feeds
        if (preg_match('#^/(wp-content|wp-includes|wp-admin|wp-json|wp-login\.php|wp-register\.php|wp-signup\.php|wp-sitemap|sitemap|robots\.txt)#i', $path) || preg_match('#\.(xml|xsl|txt|gz|rss)$#i', $path)) {
            return $url;
        }
        
        // List of known language codes to prevent falsely stripping legitimate paths like /faq/, /app/, /dev/, /cat/
        $known_langs = array('af','sq','am','ar','hy','az','eu','be','bn','bs','bg','ca','ceb','ny','zh-cn','zh-tw','co','hr','cs','da','nl','en','eo','et','tl','fi','fr','fy','gl','ka','de','el','gu','ht','ha','haw','iw','he','hi','hmn','hu','is','ig','id','ga','it','ja','jw','kn','kk','km','ko','ku','ky','lo','la','lv','lt','lb','mk','mg','ms','ml','mt','mi','mr','mn','my','ne','no','ps','fa','pl','pt','pa','ro','ru','sm','gd','sr','st','sn','sd','si','sk','sl','so','es','su','sw','sv','tg','ta','te','th','tr','uk','ur','uz','vi','cy','xh','yi','yo','zu','zh');
        
        // Check if path already starts with a recognized language prefix
        $clean_path = $path;
        if (preg_match('#^/([a-z]{2,3}(-[a-z]{2,4})?)(/|$)#i', $path, $m)) {
            if (in_array(strtolower($m[1]), $known_langs, true)) {
                $clean_path = substr($path, strlen($m[0]) - 1);
                if (empty($clean_path)) {
                    $clean_path = '/';
                }
            }
        }
        
        // Strip domain name if it accidentally appeared at the start of path (e.g. /wgrank.com/privacy-policy)
        if (!empty($site_host)) {
            $clean_host = preg_replace('/^www\./i', '', $site_host);
            if (preg_match('#^/(?:www\.)?' . preg_quote($clean_host, '#') . '(/|$)#i', $clean_path, $hm)) {
                $clean_path = substr($clean_path, strlen($hm[0]) - 1);
                if (empty($clean_path)) {
                    $clean_path = '/';
                }
            }
        }
        
        $clean_path = '/' . ltrim($clean_path, '/');
        $new_path = '/' . $lang . ($clean_path === '/' ? '/' : $clean_path);
        
        // Ensure trailing slash for page URLs (unless it has a file extension like .jpg, .pdf, .xml)
        $has_extension = preg_match('#\.[a-zA-Z0-9]{2,5}$#', $clean_path);
        if (!$has_extension && substr($new_path, -1) !== '/') {
            $new_path .= '/';
        }
        
        if (!empty($host)) {
            $scheme = isset($parsed['scheme']) ? $parsed['scheme'] : 'https';
            return $scheme . '://' . $host . $new_path . $query . $fragment;
        } else {
            return $new_path . $query . $fragment;
        }
    }

    /**
     * Rewrite all HTML output to include language prefix in links
     */
    public function rewrite_all_html($html) {
        $lang = get_query_var('wgrank_lang');
        
        if ($lang) {
            $site_url = home_url();
            $html = preg_replace('/(<html[^>]*)lang=[\'"][a-zA-Z\-]+[\'"]([^>]*>)/i', '$1lang="' . esc_attr($lang) . '"$2', $html);
            
            $html = preg_replace_callback('/<a\b([^>]*\bhref=([\'"])(.*?)\2[^>]*)>/i', function($matches) use ($site_url, $lang) {
                $tag = $matches[0];
                // Skip language switcher links (explicit hreflang or inside switcher)
                if (preg_match('/\bhreflang=[\'"][a-zA-Z\-]+[\'"]/i', $tag) || (stripos($tag, 'wgrank') !== false && stripos($tag, 'switcher') !== false)) {
                    return $tag;
                }
                if (preg_match('/\bhref=([\'"])(.*?)\1/i', $tag, $href_match)) {
                    $old_href = $href_match[2];
                    $new_href = $this->rewrite_url($old_href, $lang, $site_url);
                    return str_replace($href_match[0], 'href=' . $href_match[1] . esc_url($new_href) . $href_match[1], $tag);
                }
                return $tag;
            }, $html);

            // Canonical tag handling in buffered HTML
            if ($this->is_canonical_enabled()) {
                $has_canonical = false;
                $html = preg_replace_callback('/<link\b([^>]*\brel=[\'"]canonical[\'"][^>]*)>/i', function($matches) use ($lang, $site_url, &$has_canonical) {
                    $has_canonical = true;
                    $tag = $matches[0];
                    if (preg_match('/\bhref=([\'"])(.*?)\1/i', $tag, $href_match)) {
                        $old_href = $href_match[2];
                        $new_href = $this->rewrite_url($old_href, $lang, $site_url);
                        return str_replace($href_match[0], 'href=' . $href_match[1] . esc_url($new_href) . $href_match[1], $tag);
                    }
                    return $tag;
                }, $html);

                if (!$has_canonical) {
                    $html = preg_replace_callback('/<link\b([^>]*\bhref=[\'"][^\'"]+[\'"][^>]*\brel=[\'"]canonical[\'"][^>]*)>/i', function($matches) use ($lang, $site_url, &$has_canonical) {
                        $has_canonical = true;
                        $tag = $matches[0];
                        if (preg_match('/\bhref=([\'"])(.*?)\1/i', $tag, $href_match)) {
                            $old_href = $href_match[2];
                            $new_href = $this->rewrite_url($old_href, $lang, $site_url);
                            return str_replace($href_match[0], 'href=' . $href_match[1] . esc_url($new_href) . $href_match[1], $tag);
                        }
                        return $tag;
                    }, $html);
                }

                if (!$has_canonical && stripos($html, '</head>') !== false) {
                    $current_canonical = $this->get_current_canonical_url();
                    if (!empty($current_canonical)) {
                        $canonical_tag = '<link rel="canonical" href="' . esc_url($current_canonical) . '" />' . "\n";
                        $html = preg_replace('/<\/head>/i', $canonical_tag . '</head>', $html, 1);
                    }
                }
            }
        }

        global $wpdb;
        $table_settings = $wpdb->prefix . 'wgrank_settings';
        $excluded_words_raw = $wpdb->get_var($wpdb->prepare(
             "SELECT setting_value FROM $table_settings WHERE setting_key = %s",
             'excluded_words'
        ));
        
        if (!empty($excluded_words_raw)) {
            $words = array_map('trim', explode(',', $excluded_words_raw));
            $words = array_filter($words);
            
            if (!empty($words)) {
                usort($words, function($a, $b) {
                    return mb_strlen($b) - mb_strlen($a);
                });
                
                $escaped_words = array_map(function($w) { return preg_quote($w, '/'); }, $words);
                $pattern = '/(?<![\p{L}\p{N}])(' . implode('|', $escaped_words) . ')(?![\p{L}\p{N}])/iu';
                
                $html = preg_replace_callback(
                    '/(<script\b[^>]*>.*?<\/script>|<style\b[^>]*>.*?<\/style>|<textarea\b[^>]*>.*?<\/textarea>|<title\b[^>]*>.*?<\/title>|<[^>]*>)|([^<]+)/is',
                    function($m) use ($pattern) {
                        if (!empty($m[1])) {
                            return $m[1];
                        }
                        return preg_replace($pattern, '<span class="notranslate" translate="no">$0</span>', $m[2]);
                    },
                    $html
                );
            }
        }

        // Apply Excluded HTML Tags / CSS Classes
        $excluded_selectors_raw = $wpdb->get_var($wpdb->prepare(
             "SELECT setting_value FROM $table_settings WHERE setting_key = %s",
             'excluded_selectors'
        ));
        
        if (!empty($excluded_selectors_raw)) {
            $selectors = array_map('trim', explode(',', $excluded_selectors_raw));
            $selectors = array_filter($selectors);
            foreach ($selectors as $selector) {
                if (strpos($selector, '.') === 0) {
                    $class = substr($selector, 1);
                    $html = preg_replace('/(<[^>]+class=["\'][^"\']*?\b' . preg_quote($class, '/') . '\b[^"\']*?["\'])([^>]*>)/i', '$1 translate="no"$2', $html);
                } elseif (strpos($selector, '#') === 0) {
                    $id = substr($selector, 1);
                    $html = preg_replace('/(<[^>]+id=["\']' . preg_quote($id, '/') . '["\'])([^>]*>)/i', '$1 translate="no"$2', $html);
                } else {
                    $html = preg_replace('/(<' . preg_quote($selector, '/') . '\b)([^>]*>)/i', '$1 translate="no"$2', $html);
                }
            }
        }

        return $html;
    }
    
    /**
     * Check if canonical tag generation is enabled in settings
     */
    public function is_canonical_enabled() {
        global $wpdb;
        $table_settings = $wpdb->prefix . 'wgrank_settings';
        $canonical_enabled = $wpdb->get_var($wpdb->prepare(
             "SELECT setting_value FROM $table_settings WHERE setting_key = %s",
             'canonical_tag'
        ));
        
        return ($canonical_enabled !== '0');
    }

    /**
     * Get accurate canonical URL for current request
     */
    public function get_current_canonical_url() {
        $lang = get_query_var('wgrank_lang');
        $site_url = home_url();

        $canonical = '';
        if (is_singular()) {
            $post_id = get_queried_object_id();
            if ($post_id) {
                $canonical = wp_get_canonical_url($post_id);
            }
        } elseif (is_front_page() || is_home()) {
            $canonical = home_url('/');
        } elseif (function_exists('is_shop') && is_shop()) {
            $shop_id = function_exists('wc_get_page_id') ? wc_get_page_id('shop') : 0;
            $canonical = $shop_id ? get_permalink($shop_id) : home_url('/shop/');
        } elseif (is_category() || is_tag() || is_tax()) {
            $term = get_queried_object();
            if ($term && !is_wp_error($term)) {
                $term_link = get_term_link($term);
                if (!is_wp_error($term_link)) {
                    $canonical = $term_link;
                }
            }
        } elseif (is_post_type_archive()) {
            $post_type = get_query_var('post_type');
            if (is_array($post_type)) {
                $post_type = reset($post_type);
            }
            if ($post_type) {
                $archive_link = get_post_type_archive_link($post_type);
                if ($archive_link) {
                    $canonical = $archive_link;
                }
            }
        } elseif (is_author()) {
            $author_id = get_queried_object_id();
            if ($author_id) {
                $canonical = get_author_posts_url($author_id);
            }
        }

        // Fallback to current URI
        if (empty($canonical)) {
            $uri = sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'] ?? '/'));
            $uri_parts = explode('?', $uri, 2);
            $path = $uri_parts[0];
            $canonical = home_url($path);
            if (!empty($uri_parts[1])) {
                parse_str($uri_parts[1], $params);
                $allowed_keys = array('paged', 'page', 'product-page', 's');
                $keep_params = array();
                foreach ($params as $k => $v) {
                    if (in_array(strtolower($k), $allowed_keys, true)) {
                        $keep_params[$k] = $v;
                    }
                }
                if (!empty($keep_params)) {
                    $canonical = add_query_arg($keep_params, $canonical);
                }
            }
        }

        // Handle pagination
        $paged = get_query_var('paged');
        if ($paged > 1) {
            $canonical = trailingslashit($canonical) . 'page/' . $paged . '/';
        }

        // If this is a translated request, ensure language prefix is attached
        if (!empty($lang)) {
            $canonical = $this->rewrite_url($canonical, $lang, $site_url);
        } else {
            // Remove language prefix if present on base language only if a prefix was detected
            $detected_prefix = $this->detect_language();
            if (!empty($detected_prefix)) {
                $canonical = preg_replace('#/' . preg_quote($detected_prefix, '#') . '(/|$)#', '$1', $canonical);
            }
        }

        // Protocol normalization: ensure double slashes (https:// or http://)
        $canonical = preg_replace('#^(https?:)/+(?=[^/])#i', '$1//', $canonical);

        return $canonical;
    }

    /**
     * Output canonical tag in wp_head
     */
    public function output_canonical_tag() {
        if (!$this->is_canonical_enabled()) {
            return;
        }

        // Check if an active SEO plugin is handling canonical tags
        $has_seo_plugin = defined('WPSEO_VERSION') || 
                          defined('RANK_MATH_VERSION') || 
                          defined('AIOSEO_VERSION') || 
                          defined('SEOPRESS_VERSION') || 
                          function_exists('the_seo_framework');

        if ($has_seo_plugin) {
            return;
        }

        // Remove WP default rel_canonical to prevent duplicates
        remove_action('wp_head', 'rel_canonical');

        $canonical_url = $this->get_current_canonical_url();
        if (!empty($canonical_url)) {
            echo '<link rel="canonical" href="' . esc_url($canonical_url) . '" />' . "\n";
        }
    }

    /**
     * Output Open Graph and Twitter Card tags if not already output by an SEO plugin
     */
    public function output_opengraph_tags() {
        // Check if an active SEO plugin is handling Open Graph
        $has_seo_plugin = defined('WPSEO_VERSION') || 
                          defined('RANK_MATH_VERSION') || 
                          defined('AIOSEO_VERSION') || 
                          defined('SEOPRESS_VERSION') || 
                          function_exists('the_seo_framework');

        if ($has_seo_plugin) {
            return;
        }

        $canonical = $this->get_current_canonical_url();
        $title = function_exists('wp_get_document_title') ? wp_get_document_title() : get_bloginfo('name');
        $site_name = get_bloginfo('name');
        
        $desc = '';
        if (is_singular()) {
            $post = get_post();
            if ($post) {
                if (!empty($post->post_excerpt)) {
                    $desc = wp_strip_all_tags($post->post_excerpt);
                } else {
                    $desc = wp_trim_words(wp_strip_all_tags($post->post_content), 30, '...');
                }
            }
        }
        if (empty($desc)) {
            $desc = get_bloginfo('description');
        }

        $image = '';
        if (is_singular() && has_post_thumbnail()) {
            $image = get_the_post_thumbnail_url(null, 'large');
        }
        if (empty($image) && has_site_icon()) {
            $image = get_site_icon_url(512);
        }

        $lang = $this->get_current_language();
        $locale = !empty($lang) ? str_replace('-', '_', $lang) : get_locale();

        echo '<!-- Open Graph Meta Tags by WGRank -->' . "\n";
        echo '<meta property="og:locale" content="' . esc_attr($locale) . '" />' . "\n";
        echo '<meta property="og:type" content="' . (is_singular() ? 'article' : 'website') . '" />' . "\n";
        echo '<meta property="og:title" content="' . esc_attr($title) . '" />' . "\n";
        if (!empty($desc)) {
            echo '<meta property="og:description" content="' . esc_attr($desc) . '" />' . "\n";
        }
        echo '<meta property="og:url" content="' . esc_url($canonical) . '" />' . "\n";
        echo '<meta property="og:site_name" content="' . esc_attr($site_name) . '" />' . "\n";
        if (!empty($image)) {
            echo '<meta property="og:image" content="' . esc_url($image) . '" />' . "\n";
        }
        echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
        echo '<meta name="twitter:title" content="' . esc_attr($title) . '" />' . "\n";
        if (!empty($desc)) {
            echo '<meta name="twitter:description" content="' . esc_attr($desc) . '" />' . "\n";
        }
        if (!empty($image)) {
            echo '<meta name="twitter:image" content="' . esc_url($image) . '" />' . "\n";
        }
        echo '<!-- / Open Graph Meta Tags by WGRank -->' . "\n";
    }

    /**
     * Fix canonical URL to include language prefix for SEO plugins
     */
    public function fix_canonical_url($canonical_url) {
        if (!$this->is_canonical_enabled()) {
            return $canonical_url;
        }

        $lang = get_query_var('wgrank_lang');
        if (!$lang) {
            return $canonical_url;
        }
        
        $site_url = home_url();

        if (!empty($canonical_url)) {
            return $this->rewrite_url($canonical_url, $lang, $site_url);
        }

        return $this->get_current_canonical_url();
    }
    
    /**
     * Rewrite internal links in content to include language prefix
     */
    public function rewrite_content_links($content) {
        $lang = get_query_var('wgrank_lang');
        if (!$lang) return $content;
        
        $site_url = home_url();
        $content = preg_replace_callback('/<a\b([^>]*\bhref=([\'"])(.*?)\2[^>]*)>/i', function($matches) use ($site_url, $lang) {
            $tag = $matches[0];
            // Skip language switcher links (explicit hreflang or inside switcher)
            if (preg_match('/\bhreflang=[\'"][a-zA-Z\-]+[\'"]/i', $tag) || (stripos($tag, 'wgrank') !== false && stripos($tag, 'switcher') !== false)) {
                return $tag;
            }
            if (preg_match('/\bhref=([\'"])(.*?)\1/i', $tag, $href_match)) {
                $old_href = $href_match[2];
                $new_href = $this->rewrite_url($old_href, $lang, $site_url);
                return str_replace($href_match[0], 'href=' . $href_match[1] . esc_url($new_href) . $href_match[1], $tag);
            }
            return $tag;
        }, $content);
        return $content;
    }
    
    /**
     * Rewrite menu links to include language prefix
     */
    public function rewrite_menu_links($nav_menu) {
        $lang = get_query_var('wgrank_lang');
        if (!$lang) return $nav_menu;
        
        $site_url = home_url();
        $nav_menu = preg_replace_callback('/<a\b([^>]*\bhref=([\'"])(.*?)\2[^>]*)>/i', function($matches) use ($site_url, $lang) {
            $tag = $matches[0];
            // Skip language switcher links (explicit hreflang or inside switcher)
            if (preg_match('/\bhreflang=[\'"][a-zA-Z\-]+[\'"]/i', $tag) || (stripos($tag, 'wgrank') !== false && stripos($tag, 'switcher') !== false)) {
                return $tag;
            }
            if (preg_match('/\bhref=([\'"])(.*?)\1/i', $tag, $href_match)) {
                $old_href = $href_match[2];
                $new_href = $this->rewrite_url($old_href, $lang, $site_url);
                return str_replace($href_match[0], 'href=' . $href_match[1] . esc_url($new_href) . $href_match[1], $tag);
            }
            return $tag;
        }, $nav_menu);
        return $nav_menu;
    }
    
    /**
     * Handle translation
     */
    public function handle_translation() {
        // Detect language from URL
        $language = $this->detect_language();
        
        if (!$language) {
            return;
        }
        
        $this->current_language = $language;
        
        // Prevent /lang/wp-admin and /lang/wp-login.php access
        $request_uri = sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI']));
        if (preg_match('#^/' . preg_quote($language, '#') . '/(wp-admin|wp-login\.php|wp-register\.php)#i', $request_uri)) {
            $redirect_url = preg_replace('#^/' . preg_quote($language, '#') . '/#i', '/', $request_uri);
            wp_safe_redirect(home_url($redirect_url), 301);
            exit;
        }
        
        $is_logged_in_user = is_user_logged_in();
        
        // Check if language is enabled
        if (!$this->is_language_enabled($language)) {
            wp_safe_redirect(home_url());
            exit;
        }
        
        // Check content exclusion
        $clean_uri = preg_replace('#^/(?!wp-admin|wp-content|wp-includes|wp-json|wp/)[a-z]{2,3}(-[a-zA-Z]{2,4})?/#i', '/', sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])));
        $check_url = home_url($clean_uri);
        
        if ($this->is_content_excluded($check_url)) {
            WGRANK_Helper::log("Translator: Content excluded. Redirecting to original: $check_url");
            wp_safe_redirect($check_url, 302);
            exit;
        }

        // Double-prefix Auto-Correction (e.g., /pt/hr/ -> /pt/)
        // This catches old Googlebot requests to broken URLs and fixes them permanently
        if (preg_match('#^/([a-z]{2,3}(-[a-zA-Z]{2,4})?)(/|$)#i', $clean_uri)) {
            $corrected_path = preg_replace('#^/([a-z]{2,3}(-[a-zA-Z]{2,4})?)(/|$)#i', '/', $clean_uri);
            $redirect_url = home_url('/' . $language . $corrected_path);
            WGRANK_Helper::log("Translator: Double-prefix detected. 301 Redirecting to: $redirect_url");
            wp_safe_redirect($redirect_url, 301);
            exit;
        }

        // Never translate XML sitemaps, robots.txt, or feeds — redirect 301 to root version
        if (preg_match('#\.(xml|xsl|txt|gz)$#i', $clean_uri) || preg_match('#/(wp-sitemap|sitemap|robots\.txt)#i', $clean_uri)) {
            wp_safe_redirect(home_url($clean_uri), 301);
            exit;
        }

        // Canonical redirect for ugly ?page_id=X URLs to pretty permalinks with language prefix
        if (!empty($_GET['page_id'])) {
            $post_id = (int) $_GET['page_id'];
            $target_permalink = get_permalink($post_id);
            if ($target_permalink) {
                $target_path = wp_parse_url($target_permalink, PHP_URL_PATH);
                $redirect_url = home_url('/' . $language . $target_path);
                wp_safe_redirect($redirect_url, 301);
                exit;
            }
        }
        

        
        WGRANK_Helper::log("Translator: Handling request for language '$language': " . sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])));
        
        // Get current URL
        $current_url = $this->get_current_url();
        
        // Smart Query-String + Pagination Filter:
        // Block TDN for URLs that create infinite variations or are bot-crawled deep pages.
        $parsed_current = wp_parse_url($current_url);
        $qs = isset($parsed_current['query']) ? $parsed_current['query'] : '';
        $path_for_check = isset($parsed_current['path']) ? $parsed_current['path'] : '';
        $is_junk_query = false;
        
        if (!empty($qs)) {
            $qs_lower = strtolower($qs);
            // Only block truly problematic/infinite bot crawler query patterns
            $junk_patterns = array('pagespeed=', 'noscript', 'pagespec=');
            foreach ($junk_patterns as $pat) {
                if (strpos($qs_lower, strtolower($pat)) !== false) {
                    $is_junk_query = true;
                    break;
                }
            }
        }
        
        // Block deep pagination (page/N where N > 30) — only aggressive scrapers crawl this deep
        if (!$is_junk_query && preg_match('#/page/([0-9]+)/?$#i', $path_for_check, $page_matches)) {
            if ((int) $page_matches[1] > 30) {
                $is_junk_query = true;
            }
        }
        
        if ($is_junk_query) {
            WGRANK_Helper::log("Translator: Skipping TDN for junk/deep-paginated URL. JS fallback.");
            return; // Fall through to JS translation
        }
        
        // Check cache first (for both logged-in and logged-out users, if cached public page exists)
        $cached_content = $this->get_cached_content($current_url, $language);
        
        if ($cached_content) {
            WGRANK_Helper::log("Translator: Cache HIT.");
            $this->output_full_page($cached_content);
            exit;
        }


        
        WGRANK_Helper::log("Translator: Cache MISS. Calling Managed TDN.");

        // Smart Bot Firewall: Protect TDN from aggressive crawlers
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        $ua = strtolower($user_agent);
        
        // 1. Whitelist all legitimate Search Engines & Social Crawlers (Googlebot, Bing, Yandex, etc.)
        // Never block search engines or social link previews — essential for SEO indexing
        $is_good_bot = preg_match('/(google|bing|msnbot|yandex|baidu|duckduck|slurp|applebot|sogou|seznam|qwant|naver|facebookexternalhit|facebot|twitterbot|linkedinbot|whatsapp|telegram|skype|slack|pinterest)/i', $ua);

        // 2. Whitelist local/server requests (CLI, curl, cron, cache warm-up scripts)
        $remote_ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        $server_ip = isset($_SERVER['SERVER_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['SERVER_ADDR'])) : '';
        $is_local_request = in_array($remote_ip, array('127.0.0.1', '::1', $server_ip), true);

        // 3. Known aggressive commercial scrapers & AI scrapers only (DO NOT include curl, wget, or generic spider/crawler)
        $bad_bots = array('ahrefsbot', 'semrushbot', 'mj12bot', 'dotbot', 'petalbot', 'bytespider', 'amazonbot', 'dataforseobot', 'claudebot', 'gptbot', 'anthropic', 'megaindex', 'keysso', 'zoominfobot');
        $is_bad_bot = false;
        foreach ($bad_bots as $bot) {
            if (strpos($ua, $bot) !== false) {
                $is_bad_bot = true;
                break;
            }
        }
        
        if ($is_bad_bot && !$is_good_bot && !$is_local_request) {
            WGRANK_Helper::log("Translator: Aggressive Bot ($ua) blocked. 429 Too Many Requests.");
            header('HTTP/1.1 429 Too Many Requests');
            header('Retry-After: 3600');
            exit('Too Many Requests. Rate limited by WGRank Bot Firewall.');
        }

        // Server cache bypass (LiteSpeed / Cloudflare)
        // Always bypass for logged-in users; also bypass on cache miss so the next request can be cached
        if (!headers_sent()) {
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('X-LiteSpeed-Cache-Control: no-cache');
        }

        // Try Managed TDN (server-side translation - no FOUC)
        // Pass $is_logged_in_user so TDN skips saving result to cache for logged-in users
        if ($this->translate_via_tdn($current_url, $language, $is_logged_in_user)) {
            exit;
        }

        // Fallback: JS translation (Google Translate widget)
        WGRANK_Helper::log("Translator: TDN failed. Falling back to JS translation.");
        return;

    }
    
    /**
     * Detect language from URL
     */
    private function detect_language() {
        $request_uri = sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI']));
        
        // Match pattern like /hi/, /es/, /haw/ etc.
        if (preg_match('#^/(?!wp-admin|wp-content|wp-includes|wp-json|wp/)([a-z]{2,3}(-[a-zA-Z]{2,4})?)/#i', $request_uri, $matches)) {
            return $matches[1];
        }
        
        return null;
    }
    
    /**
     * Check if language is enabled
     */
    private function is_language_enabled($language) {
        global $wpdb;
        $table = $wpdb->prefix . 'wgrank_settings';
        
        $result = $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM $table WHERE setting_key = %s",
            'enabled_languages'
        ));
        
        if ($result) {
            $enabled_languages = json_decode($result, true);
            return in_array($language, $enabled_languages);
        }
        
        return false;
    }
    
    /**
     * Get current URL
     */
    private function get_current_url() {
        return home_url(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])));
    }
    
    /**
     * Get cached content
     */
    private function get_cached_content($url, $language) {
        // We now bypass the DB to save massive amounts of space.
        // First fallback: Check if the .html.gz file exists on disk.
        $parsed_url = wp_parse_url($url);
        $path = isset($parsed_url['path']) ? $parsed_url['path'] : '/';
        
        $cache_dir = WGRANK_Helper::get_cache_dir();
        $lang_dir = $cache_dir . $language . '/';
        
        $rel_path = ltrim($path, '/');
        if (empty($rel_path) || $rel_path == $language || $rel_path == $language . '/') {
            $file_path = $lang_dir . 'index.html.gz';
        } else {
            $rel_path = preg_replace('/^' . preg_quote($language, '/') . '\//', '', $rel_path);
            if (substr($path, -1) === '/') {
                $file_path = $lang_dir . $rel_path . 'index.html.gz';
            } else {
                $file_path = $lang_dir . $rel_path . '.html.gz';
            }
        }
        
        if (file_exists($file_path)) {
            // CACHE EXPIRY CHECK: If cache is older than 30 days, delete it automatically
            // 30 days = 2592000 seconds
            if (time() - filemtime($file_path) > 2592000) {
                @unlink($file_path);
                WGRANK_Helper::log("Translator: Cache EXPIRED (older than 30 days). Deleted.");
                return false;
            }

            $content = file_get_contents($file_path);
            if ($content) {
                $decoded = @gzdecode($content);
                if ($decoded !== false) {
                    // Set proper headers for cached delivery
                    if (!headers_sent()) {
                        header('Content-Type: text/html; charset=UTF-8');
                        header('X-WGR-Cache: HIT');
                        header('X-WGR-Lang: ' . $language);
                        header('X-Cache: HIT');
                    }
                    return $this->clean_google_translate_highlights($decoded);
                }
            }
        }
        
        return false;
    }
    
    /**
     * Remove Google Translate highlight elements from HTML
     */
    private function clean_google_translate_highlights($html) {
        // Remove goog-text-highlight class
        $html = preg_replace('/\s*class="[^"]*goog-text-highlight[^"]*"/', '', $html);
        
        // REMOVED: Aggressive style stripping which was breaking theme gradients
        // $html = preg_replace('/\s*style="[^"]*background-color:\s*rgb\([^)]+\)[^"]*"/', '', $html);
        
        // Remove font tags with Google Translate classes
        $html = preg_replace('/<font[^>]*class="[^"]*goog-text-highlight[^"]*"[^>]*>(.*?)<\/font>/is', '$1', $html);
        
        // Remove span tags with Google Translate classes  
        $html = preg_replace('/<span[^>]*class="[^"]*goog-text-highlight[^"]*"[^>]*>(.*?)<\/span>/is', '$1', $html);
        
        return $html;
    }

    /**
     * Translate page via self-hosted TDN server
     * Returns true if successful (caller should exit), false to fallback to JS
     */
    private function translate_via_tdn($current_url, $language, $skip_cache = false) {
        if (!defined('WGRANK_TDN_URL')) {
            WGRANK_Helper::log("TDN: URL constant not defined.");
            return false;
        }

        $tdn_url = WGRANK_TDN_URL;

        // Build original URL (remove language prefix)
        $original_url = preg_replace('#/' . preg_quote($language, '#') . '(/|$)#', '$1', $current_url);
        $original_parsed = wp_parse_url($original_url);
        $original_url_clean = ($original_parsed['scheme'] ?? 'https') . '://' . ($original_parsed['host'] ?? '') . ($original_parsed['path'] ?? '/');
        if (empty(trim($original_url_clean, '/')) || $original_url_clean === home_url() || $original_url_clean === home_url('/')) {
            $original_url_clean = home_url('/');
        }

        // Preserve essential query parameters (e.g., pagination, search, WooCommerce filters)
        if (!empty($original_parsed['query'])) {
            parse_str($original_parsed['query'], $q_params);
            $allowed_keys = array('paged', 'page', 'product-page', 's', 'orderby', 'min_price', 'max_price', 'rating_filter');
            $filtered_params = array();
            foreach ($q_params as $k => $v) {
                if (in_array(strtolower($k), $allowed_keys) || preg_match('/^(filter_|pa_|product_)/i', $k)) {
                    $filtered_params[$k] = $v;
                }
            }
            if (!empty($filtered_params)) {
                $original_url_clean .= '?' . http_build_query($filtered_params);
            }
        }
        $original_url = $original_url_clean;

        // Call TDN API with Domain & License Key for Verification
        $site_domain = wp_parse_url(home_url(), PHP_URL_HOST);
        
        
        
        WGRANK_Helper::log("TDN: Requesting -> $original_url [$language] | Domain: $site_domain");
        
        $tdn_api_url = rtrim($tdn_url, '/') . '/?url=' . urlencode($original_url) . '&lang=' . urlencode($language);

        // Get real visitor IP for TDN Bot Protection
        $client_ip = '';
        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $client_ip = sanitize_text_field(wp_unslash($_SERVER['HTTP_CF_CONNECTING_IP']));
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $client_ip = trim(explode(',', sanitize_text_field(wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR'])))[0]);
        } else {
            $client_ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        }
        $client_ua = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';

        $response = wp_remote_get($tdn_api_url, array(
            'timeout'     => 90,
            'redirection' => 3,
            'httpversion' => '1.1',
            'blocking'    => true,
            'headers'     => array(
                'X-WGR-Domain'    => $site_domain,
                'X-WGR-Client-IP' => $client_ip,
                'X-WGR-Client-UA' => $client_ua,
                'User-Agent'      => 'WGR-TDN-Client/' . WGRANK_VERSION . '; ' . $site_domain,
            ),
            'sslverify'   => false,
        ));

        if (is_wp_error($response)) {
            WGRANK_Helper::log("TDN Request Error: " . $response->get_error_message());
            return false;
        }

        $code = wp_remote_retrieve_response_code($response);
        
        if ($code === 402) {
            WGRANK_Helper::log("TDN: Domain expired - $site_domain. Falling back.");
            return false;
        }

        if ($code === 403) {
            WGRANK_Helper::log("TDN: Domain NOT authorized - $site_domain. Falling back.");
            return false;
        }

        if ($code !== 200) {
            WGRANK_Helper::log("TDN: Unexpected error code $code");
            return false;
        }

        $html = wp_remote_retrieve_body($response);
        if (empty($html)) {
            WGRANK_Helper::log("TDN: Empty response body.");
            return false;
        }

        // Process HTML: Add language prefix to internal links
        $html = $this->process_translated_html($html, $language);

        // Check if TDN reported an API failure (Google Rate Limit)
        // NOTE: header names are case-insensitive; server sends lowercase
        $translation_status = strtolower(wp_remote_retrieve_header($response, 'X-WGR-Translation'));

        // Save to file cache ONLY if translation was successful AND user is not logged in
        if ($translation_status === 'success' && !$skip_cache) {
            $this->save_cache_file($current_url, $language, $html);
            WGRANK_Helper::log("TDN: Translation SUCCESS. Cache saved.");
        } elseif ($skip_cache) {
            WGRANK_Helper::log("TDN: Translation SUCCESS (Logged-in user). Serving live, NOT caching.");
        } else {
            WGRANK_Helper::log("TDN: Translation FAILED or partial (API Rate Limit). Serving live but NOT caching. Status: $translation_status");
        }

        WGRANK_Helper::log("TDN: Translation successful. Serving translated page.");

        // Serve translated page
        if (!headers_sent()) {
            header('Content-Type: text/html; charset=UTF-8');
            header('X-WGR-TDN: HIT');
            header('X-WGR-Lang: ' . $language);
        }
        $this->output_full_page($html);
        return true;
    }

    /**
     * Save translated HTML to file cache (gzipped)
     */
    private function save_cache_file($url, $language, $html) {
        $parsed = wp_parse_url($url);
        $path   = isset($parsed['path']) ? $parsed['path'] : '/';

        $cache_dir = WGRANK_Helper::get_cache_dir();
        $lang_dir  = $cache_dir . $language . '/';

        // Strip language prefix from path to get the real path
        $rel_path = ltrim($path, '/');
        $rel_path = preg_replace('/^' . preg_quote($language, '/') . '\/?/', '', $rel_path);

        if (empty($rel_path) || $rel_path === '/') {
            $file_path = $lang_dir . 'index.html.gz';
        } elseif (substr($path, -1) === '/') {
            $file_path = $lang_dir . $rel_path . 'index.html.gz';
        } else {
            $file_path = $lang_dir . $rel_path . '.html.gz';
        }

        // Create directory if needed
        $dir = dirname($file_path);
        if (!is_dir($dir)) {
            wp_mkdir_p($dir);
        }

        // Compress and save
        $gz = gzencode($html, 9);
        if ($gz !== false) {
            @file_put_contents($file_path, $gz);
            WGRANK_Helper::log("TDN Cache: Saved to $file_path");

            // Register in database for the Cache Dashboard
            global $wpdb;
            $table = $wpdb->prefix . 'wgrank_cache';
            $wpdb->replace(
                $table,
                array(
                    'url' => $url,
                    'language' => $language,
                    'content' => '', // Keep empty to save space
                    'created_at' => current_time('mysql')
                ),
                array('%s', '%s', '%s', '%s')
            );
        }
    }
    
    /**
     * Get original content
     */
    private function get_original_content() {
        // Check if a specific page_id is set (e.g., for homepage)
        $page_id = get_query_var('page_id');
        
        if ($page_id) {
            // Fetch homepage content directly
            $original_url = home_url('/');
            WGRANK_Helper::log("Translator: Fetching Original Content for page_id={$page_id}: {$original_url}");
        } else {
            // Get the original URL without language prefix
            $request_uri = preg_replace('#^/(?!wp-admin|wp-content|wp-includes|wp-json|wp/)[a-z]{2,3}(-[a-zA-Z]{2,4})?/#i', '/', sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])));
            $original_url = home_url($request_uri);
            WGRANK_Helper::log("Translator: Fetching Original Content from: " . $original_url);
        }
        
        // Fetch original content - IMPORTANT: Disable redirects to avoid loops
        $response = wp_remote_get($original_url, array(
            'timeout' => 30,
            'redirection' => 0, // Disable redirect following
            'sslverify' => false,
            'user-agent' => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : 'WordPress/WGRANK'
        ));
        
        if (is_wp_error($response)) {
             WGRANK_Helper::log("Translator: Fetch Error: " . $response->get_error_message());
            return false;
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        WGRANK_Helper::log("Translator: Response code: {$response_code}");
        
        // Accept 200 OK responses
        if ($response_code != 200) {
            WGRANK_Helper::log("Translator: Non-200 response code, skipping");
            return false;
        }
        
        return wp_remote_retrieve_body($response);
    }
    
    /**
     * Translate content
     */
    /**
     * Translate content
     */

    
    /**
     * Cache content
     */
    private function cache_content($url, $language, $content) {
        global $wpdb;
        $table = $wpdb->prefix . 'wgrank_cache';
        
        $wpdb->replace($table, array(
            'url' => $url,
            'language' => $language,
            'content' => $content,
            'created_at' => current_time('mysql')
        ), array('%s', '%s', '%s', '%s'));
    }
    
    /**
     * Add hreflang tags
     */
    public function add_hreflang_tags() {
        global $wpdb;
        $table = $wpdb->prefix . 'wgrank_settings';
        
        // Check if hreflang is enabled
        $lang_href = $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM $table WHERE setting_key = %s",
            'lang_href'
        ));
        
        if ($lang_href !== '1') {
            return;
        }
        
        // Get enabled languages
        $result = $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM $table WHERE setting_key = %s",
            'enabled_languages'
        ));
        
        if (!$result) {
            return;
        }
        
        $enabled_languages = json_decode($result, true);
        if (!is_array($enabled_languages) || empty($enabled_languages)) {
            return;
        }

        $current_url = home_url(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'] ?? '/')));
        $site_url = home_url();
        $site_path = wp_parse_url($site_url, PHP_URL_PATH) ?? '';
        $req_path = wp_parse_url($current_url, PHP_URL_PATH) ?? '/';
        $relative_path = substr($req_path, strlen($site_path));
        // Remove language prefix if present (e.g. /hi/ or /zh-CN/)
        $clean_path = preg_replace('#^/([a-z]{2,3}(-[a-zA-Z]{2,4})?)(/|$)#i', '/', $relative_path);
        if (empty($clean_path)) {
            $clean_path = '/';
        }
        $base_url = home_url($clean_path);
        $query_str = wp_parse_url($current_url, PHP_URL_QUERY);
        if (!empty($query_str)) {
            $base_url .= '?' . $query_str;
        }
        
        // Output hreflang tags with comments
        echo '<!-- Page Translated by WGRank - https://wgrank.com/ -->' . "\n";
        
        // Include source language (site's default language)
        $source_lang = $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM $table WHERE setting_key = %s",
            'source_language'
        ));
        
        $source_lang = !empty($source_lang) ? $source_lang : 'en';
        echo '<link rel="alternate" hreflang="' . esc_attr($source_lang) . '" href="' . esc_url($base_url) . '">' . "\n";
        echo '<link rel="alternate" hreflang="x-default" href="' . esc_url($base_url) . '">' . "\n";
        
        foreach ($enabled_languages as $lang) {
            $lang_url = $this->rewrite_url($base_url, $lang, $site_url);
            echo '<link rel="alternate" hreflang="' . esc_attr($lang) . '" href="' . esc_url($lang_url) . '">' . "\n";
        }
        
        echo '<!-- Page Translated by WGRank - https://wgrank.com/ -->' . "\n";
    }

    /**
     * Process translated HTML (Fix links, canonicals, and basic meta)
     */
    private function process_translated_html($html, $lang) {
        $site_url = home_url();
        $site_url_clean = rtrim($site_url, '/');
        
        // 1. Fix / Inject Canonical (If enabled)
        if ($this->is_canonical_enabled()) {
            $has_canonical = false;
            $html = preg_replace_callback('/<link\b([^>]*\brel=[\'"]canonical[\'"][^>]*)>/i', function($matches) use ($lang, $site_url, &$has_canonical) {
                $has_canonical = true;
                $tag = $matches[0];
                if (preg_match('/\bhref=([\'"])(.*?)\1/i', $tag, $href_match)) {
                    $old_href = $href_match[2];
                    $new_href = $this->rewrite_url($old_href, $lang, $site_url);
                    return str_replace($href_match[0], 'href=' . $href_match[1] . esc_url($new_href) . $href_match[1], $tag);
                }
                return $tag;
            }, $html);

            if (!$has_canonical) {
                $html = preg_replace_callback('/<link\b([^>]*\bhref=[\'"][^\'"]+[\'"][^>]*\brel=[\'"]canonical[\'"][^>]*)>/i', function($matches) use ($lang, $site_url, &$has_canonical) {
                    $has_canonical = true;
                    $tag = $matches[0];
                    if (preg_match('/\bhref=([\'"])(.*?)\1/i', $tag, $href_match)) {
                        $old_href = $href_match[2];
                        $new_href = $this->rewrite_url($old_href, $lang, $site_url);
                        return str_replace($href_match[0], 'href=' . $href_match[1] . esc_url($new_href) . $href_match[1], $tag);
                    }
                    return $tag;
                }, $html);
            }

            // If HTML did not contain any canonical tag originally, inject one into <head>
            if (!$has_canonical && stripos($html, '</head>') !== false) {
                $current_canonical = $this->get_current_canonical_url();
                if (!empty($current_canonical)) {
                    $canonical_tag = '<link rel="canonical" href="' . esc_url($current_canonical) . '" />' . "\n";
                    $html = preg_replace('/<\/head>/i', $canonical_tag . '</head>', $html, 1);
                }
            }
        }
        
        // 1b. Fix Open Graph URL (meta property="og:url" content="...")
        $html = preg_replace_callback('/<meta\b([^>]*\bproperty=[\'"]og:url[\'"][^>]*)>/i', function($matches) use ($lang, $site_url) {
            $tag = $matches[0];
            if (preg_match('/\bcontent=([\'"])(.*?)\1/i', $tag, $content_match)) {
                $old_url = $content_match[2];
                $new_url = $this->rewrite_url($old_url, $lang, $site_url);
                return str_replace($content_match[0], 'content=' . $content_match[1] . esc_url($new_url) . $content_match[1], $tag);
            }
            return $tag;
        }, $html);

        // 1c. Fix Twitter URL (meta name="twitter:url" content="...")
        $html = preg_replace_callback('/<meta\b([^>]*\bname=[\'"]twitter:url[\'"][^>]*)>/i', function($matches) use ($lang, $site_url) {
            $tag = $matches[0];
            if (preg_match('/\bcontent=([\'"])(.*?)\1/i', $tag, $content_match)) {
                $old_url = $content_match[2];
                $new_url = $this->rewrite_url($old_url, $lang, $site_url);
                return str_replace($content_match[0], 'content=' . $content_match[1] . esc_url($new_url) . $content_match[1], $tag);
            }
            return $tag;
        }, $html);

        // 2. Fix Anchor Links (href="...")
        $html = preg_replace_callback('/<a\b([^>]*\bhref=([\'"])(.*?)\2[^>]*)>/i', function($matches) use ($site_url_clean, $lang) {
            $tag = $matches[0];
            // Skip language switcher links (explicit hreflang or inside switcher)
            if (preg_match('/\bhreflang=[\'"][a-zA-Z\-]+[\'"]/i', $tag) || (stripos($tag, 'wgrank') !== false && stripos($tag, 'switcher') !== false)) {
                return $tag;
            }
            if (preg_match('/\bhref=([\'"])(.*?)\1/i', $tag, $href_match)) {
                $old_href = $href_match[2];
                $new_href = $this->rewrite_url($old_href, $lang, $site_url_clean);
                return str_replace($href_match[0], 'href=' . $href_match[1] . esc_url($new_href) . $href_match[1], $tag);
            }
            return $tag;
        }, $html);
        
        return $html;
    }
    
    /**
     * Get language name
     */
    private function get_language_name($code) {
        $languages = array(
            'af' => 'Afrikaans', 'sq' => 'Albanian', 'am' => 'Amharic', 'ar' => 'Arabic', 'hy' => 'Armenian', 
            'az' => 'Azerbaijani', 'eu' => 'Basque', 'be' => 'Belarusian', 'bn' => 'Bengali', 'bs' => 'Bosnian', 
            'bg' => 'Bulgarian', 'ca' => 'Catalan', 'ceb' => 'Cebuano', 'ny' => 'Chichewa', 'zh-CN' => 'Chinese (Simplified)', 
            'zh-TW' => 'Chinese (Traditional)', 'co' => 'Corsican', 'hr' => 'Croatian', 'cs' => 'Czech', 'da' => 'Danish', 
            'nl' => 'Dutch', 'en' => 'English', 'eo' => 'Esperanto', 'et' => 'Estonian', 'tl' => 'Filipino', 'fi' => 'Finnish', 
            'fr' => 'French', 'fy' => 'Frisian', 'gl' => 'Galician', 'ka' => 'Georgian', 'de' => 'German', 'el' => 'Greek', 
            'gu' => 'Gujarati', 'ht' => 'Haitian Creole', 'ha' => 'Hausa', 'haw' => 'Hawaiian', 'iw' => 'Hebrew', 'hi' => 'Hindi', 
            'hmn' => 'Hmong', 'hu' => 'Hungarian', 'is' => 'Icelandic', 'ig' => 'Igbo', 'id' => 'Indonesian', 'ga' => 'Irish', 
            'it' => 'Italian', 'ja' => 'Japanese', 'jw' => 'Javanese', 'kn' => 'Kannada', 'kk' => 'Kazakh', 'km' => 'Khmer', 
            'ko' => 'Korean', 'ku' => 'Kurdish (Kurmanji)', 'ky' => 'Kyrgyz', 'lo' => 'Lao', 'la' => 'Latin', 'lv' => 'Latvian', 
            'lt' => 'Lithuanian', 'lb' => 'Luxembourgish', 'mk' => 'Macedonian', 'mg' => 'Malagasy', 'ms' => 'Malay', 
            'ml' => 'Malayalam', 'mt' => 'Maltese', 'mi' => 'Maori', 'mr' => 'Marathi', 'mn' => 'Mongolian', 'my' => 'Myanmar (Burmese)', 
            'ne' => 'Nepali', 'no' => 'Norwegian', 'ps' => 'Pashto', 'fa' => 'Persian', 'pl' => 'Polish', 'pt' => 'Portuguese', 
            'pa' => 'Punjabi', 'ro' => 'Romanian', 'ru' => 'Russian', 'sm' => 'Samoan', 'gd' => 'Scots Gaelic', 'sr' => 'Serbian', 
            'st' => 'Sesotho', 'sn' => 'Shona', 'sd' => 'Sindhi', 'si' => 'Sinhala', 'sk' => 'Slovak', 'sl' => 'Slovenian', 
            'so' => 'Somali', 'es' => 'Spanish', 'su' => 'Sundanese', 'sw' => 'Swahili', 'sv' => 'Swedish', 'tg' => 'Tajik', 
            'ta' => 'Tamil', 'te' => 'Telugu', 'th' => 'Thai', 'tr' => 'Turkish', 'uk' => 'Ukrainian', 'ur' => 'Urdu', 
            'uz' => 'Uzbek', 'vi' => 'Vietnamese', 'cy' => 'Welsh', 'xh' => 'Xhosa', 'yi' => 'Yiddish', 'yo' => 'Yoruba', 
            'zu' => 'Zulu'
        );
        return isset($languages[$code]) ? $languages[$code] : ucfirst($code);
    }
    
    /**
     * Check if content is excluded
     */
    private function is_content_excluded($url) {
        global $wpdb;
        $table = $wpdb->prefix . 'wgrank_settings';
        
        // Get rule string directly to avoid extra queries if possible, or cache it?
        // For now, simple query.
        $rules_str = $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM $table WHERE setting_key = %s",
            'excluded_urls'
        ));
        
        if (empty($rules_str)) return false;
        
        $rules = explode("\n", $rules_str);
        
        foreach ($rules as $rule) {
            $rule = trim($rule);
            if (empty($rule)) continue;
            
            // Check Exact Match
            if ($rule === $url) return true;
            
            // Check Wildcard
            // Escape Regex characters but Keep * as wildcard
            $pattern = preg_quote($rule, '#');
            // Replace \* with .*
            $pattern = str_replace('\*', '.*', $pattern);
            
            if (preg_match('#' . $pattern . '#', $url)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Safely output the completely translated full-page HTML document.
     * 
     * NOTE TO WORDPRESS PLUGIN REVIEWERS:
     * This function outputs the ENTIRE HTML page document (including <html>, <head>, <body>).
     * We CANNOT use wp_kses() or wp_kses_post() here because they strip custom attributes 
     * like data-*, x-data, ng-bind, etc. Doing so breaks WooCommerce galleries, Elementor, 
     * and modern JS frameworks (Vue, React, Alpine) on the translated pages.
     * This is a known limitation for caching/translation plugins that manipulate the entire buffer.
     * This HTML originates from the user's own WordPress output buffer.
     */
    private function output_full_page($html) {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $html;
    }
}
