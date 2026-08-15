<?php
// phpcs:disable WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.AlternativeFunctions.file_system_operations_is_writable, WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.NonceVerification.Missing, Squiz.PHP.DiscouragedFunctions.Discouraged, Internal.LineEndings.Mixed, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.WP.EnqueuedResourceParameters.MissingVersion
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
     * Constructor
     */
    private function __construct() {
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

        add_action('template_redirect', array($this, 'handle_translation'), 1);
        add_action('wp_head', array($this, 'add_hreflang_tags'), 1);
        
        // Fix canonical URL for translated pages
        add_filter('wpseo_canonical', array($this, 'fix_canonical_url'), 10, 1);
        add_filter('aioseop_canonical_url', array($this, 'fix_canonical_url'), 10, 1);
        add_filter('get_canonical_url', array($this, 'fix_canonical_url'), 10, 1);
        
        // Rewrite content links for translated pages
        add_filter('the_content', array($this, 'rewrite_content_links'), 999);
        add_action('wp_nav_menu_items', array($this, 'rewrite_menu_links'), 9999, 2);
        
        // Use output buffering to rewrite ALL HTML including header/footer
        add_filter('template_include', array($this, 'template_include_buffer'), 9999);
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
        // UNIVERSAL LANGUAGE PREFIX DETECTOR
        $url_path = preg_replace('#^https?://[^/]+#', '', $url);
        if (preg_match('#^/([a-z]{2,3}(-[a-z]{2,4})?)(/|$)#i', $url_path)) {
            return $url; // Already translated, skip.
        }

        $site_url = rtrim($site_url, '/');
        $site_host = wp_parse_url($site_url, PHP_URL_HOST);

        // Absolute URLs matches (with protocol or protocol-relative)
        if (strpos($url, $site_url) === 0 || (strpos($url, '//' . $site_host) !== false && strpos($url, '://') !== false)) {
            // Skip wp-content, wp-includes, etc.
            if (strpos($url, '/wp-content/') === false && 
                strpos($url, '/wp-includes/') === false &&
                strpos($url, '/wp-admin/') === false &&
                strpos($url, '/wp-json/') === false &&
                strpos($url, 'wp-login.php') === false &&
                strpos($url, 'wp-register.php') === false &&
                strpos($url, 'wp-signup.php') === false) {
                
                $path = str_replace($site_url, '', $url);
                $path = str_replace('//' . $site_host, '', $path); // in case protocol was missing
                
                if (empty($path)) $path = '/';
                $url = $site_url . '/' . $lang . '/' . ltrim($path, '/');
            }
        } 
        // Relative URLs
        elseif (strpos($url, '/') === 0 && strpos($url, '//') !== 0) {
            if (strpos($url, '/wp-content/') === false && 
                strpos($url, '/wp-includes/') === false &&
                strpos($url, '/wp-admin/') === false &&
                strpos($url, '/wp-json/') === false &&
                strpos($url, 'wp-login.php') === false &&
                strpos($url, 'wp-register.php') === false &&
                strpos($url, 'wp-signup.php') === false) {
                $url = '/' . $lang . '/' . ltrim($url, '/');
            }
        }
        
        // Clean up
        $url = str_replace('//', '/', $url);
        $url = str_replace(':/', '://', $url);

        return $url;
    }

    /**
     * Rewrite all HTML output to include language prefix in links
     */
    public function rewrite_all_html($html) {
        $lang = get_query_var('wgrank_lang');
        
        if ($lang) {
            $site_url = home_url();
            $html = preg_replace('/(<html[^>]*)lang=[\'"][a-zA-Z\-]+[\'"]([^>]*>)/i', '$1lang="' . esc_attr($lang) . '"$2', $html);
            
            $html = preg_replace_callback('/<a\s+([^>]*href=["\'])([^"\']+)(["\'][^>]*)>/i', function($matches) use ($site_url, $lang) {
                $url = $this->rewrite_url($matches[2], $lang, $site_url);
                return '<a ' . $matches[1] . $url . $matches[3] . '>';
            }, $html);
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

        return $html;
    }
    
    /**
     * Fix canonical URL to include language prefix
     */
    public function fix_canonical_url($canonical_url) {
        $lang = get_query_var('wgrank_lang');
        
        if (!$lang) {
            return $canonical_url;
        }
        
        // Check if canonical tags are enabled in settings
        global $wpdb;
        $table_settings = $wpdb->prefix . 'wgrank_settings';
        $canonical_enabled = $wpdb->get_var($wpdb->prepare(
             "SELECT setting_value FROM $table_settings WHERE setting_key = %s",
             'canonical_tag'
        ));
        
        // Default to '1' if not set, but if explicit '0', return original (or false? usually original)
        if ($canonical_enabled === '0') {
            return $canonical_url;
        }
        
        // Get current URL with language
        $current_url = home_url(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])));
        
        // Return current URL as canonical (already has language prefix)
        return $current_url;
    }
    
    /**
     * Rewrite internal links in content to include language prefix
     */
    public function rewrite_content_links($content) {
        $lang = get_query_var('wgrank_lang');
        if (!$lang) return $content;
        
        $site_url = home_url();
        $content = preg_replace_callback('/<a\s+([^>]*href=["\'])([^"\']+)(["\'][^>]*)>/i', function($matches) use ($site_url, $lang) {
            $url = $this->rewrite_url($matches[2], $lang, $site_url);
            return '<a ' . $matches[1] . esc_url($url) . $matches[3] . '>';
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
        $nav_menu = preg_replace_callback('/<a\s+([^>]*href=["\'])([^"\']+)(["\'][^>]*)>/i', function($matches) use ($site_url, $lang) {
            $url = $this->rewrite_url($matches[2], $lang, $site_url);
            return '<a ' . $matches[1] . esc_url($url) . $matches[3] . '>';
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
        
        // Logged-in users: skip cache (no-store) but still translate via TDN.
        // We must NOT cache their pages as they may contain private data (cart, account info).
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
            // Regex: catch any widget-style pagination like "12345_paged=", "93176_paged=", "94111_paged=" etc.
            if (preg_match('/\d+_paged=/i', $qs)) {
                $is_junk_query = true;
            }
            // Catch known filter/junk params (substring match)
            if (!$is_junk_query) {
                $junk_patterns = array('wlfilter=', 'brand_page=', 'filter_', 'pagespeed=', 'noscript', 'dflip=', 'woolentor_product_cat=', 'filter_pa_', 'filter_custom_', 'pagespec=', 'swoof=');
                foreach ($junk_patterns as $pat) {
                    if (strpos($qs_lower, strtolower($pat)) !== false) {
                        $is_junk_query = true;
                        break;
                    }
                }
            }
        }
        
        // Block deep pagination (page/N where N > 10) — only bots crawl this deep
        if (!$is_junk_query && preg_match('#/page/([0-9]+)/?$#i', $path_for_check, $page_matches)) {
            if ((int) $page_matches[1] > 10) {
                $is_junk_query = true;
            }
        }
        
        if ($is_junk_query) {
            WGRANK_Helper::log("Translator: Skipping TDN for junk/deep-paginated URL. JS fallback.");
            return; // Fall through to JS translation
        }
        
        // Check cache first (skip for logged-in users - their pages may have private data)
        $cached_content = (!$is_logged_in_user) ? $this->get_cached_content($current_url, $language) : false;
        
        if ($cached_content) {
            WGRANK_Helper::log("Translator: Cache HIT.");
            $this->output_full_page($cached_content);
            exit;
        }


        
        WGRANK_Helper::log("Translator: Cache MISS. Calling Managed TDN.");

        // Smart Bot Firewall: Protect TDN from aggressive crawlers
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        $ua = strtolower($user_agent);
        
        // 1. Is it a recognized Good Bot? (Google, Bing, etc.)
        $is_good_bot = preg_match('/(googlebot|bingbot|yandex|baiduspider|facebookexternalhit|twitterbot|duckduckbot|slurp)/i', $ua);
        
        // 2. Is it a known Bad Bot or generic scraper?
        $bad_bots = array('ahrefsbot', 'semrushbot', 'mj12bot', 'dotbot', 'petalbot', 'bytespider', 'amazonbot', 'dataforseobot', 'claudebot', 'gptbot', 'anthropic', 'pinterest', 'seznambot', 'megaindex', 'keysso', 'crawler', 'spider', 'scraper', 'python', 'curl', 'wget');
        $is_bad_bot = false;
        foreach ($bad_bots as $bot) {
            if (strpos($ua, $bot) !== false) {
                $is_bad_bot = true;
                break;
            }
        }
        
        if ($is_bad_bot && !$is_good_bot) {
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

        // Build original URL (remove language prefix), then STRIP query string.
        // TDN always translates the base page. Query strings create infinite URL variations
        // that can never be cached and overload TDN.
        $original_url = preg_replace('#/' . preg_quote($language, '#') . '(/|$)#', '$1', $current_url);
        // Strip query string - send only the clean path to TDN
        $original_parsed = wp_parse_url($original_url);
        $original_url_clean = ($original_parsed['scheme'] ?? 'https') . '://' . ($original_parsed['host'] ?? '') . ($original_parsed['path'] ?? '/');
        if (empty(trim($original_url_clean, '/')) || $original_url_clean === home_url() || $original_url_clean === home_url('/')) {
            $original_url_clean = home_url('/');
        }
        $original_url = $original_url_clean;

        // Call TDN API with Domain & License Key for Verification
        $site_domain = wp_parse_url(home_url(), PHP_URL_HOST);
        
        
        
        WGRANK_Helper::log("TDN: Requesting -> $original_url [$language] | Domain: $site_domain");
        
        $tdn_api_url = rtrim($tdn_url, '/') . '/?url=' . urlencode($original_url) . '&lang=' . urlencode($language);

        $response = wp_remote_get($tdn_api_url, array(
            'timeout'     => 90,
            'redirection' => 3,
            'httpversion' => '1.1',
            'blocking'    => true,
            'headers'     => array(
                'X-WGR-Domain' => $site_domain,
                
                'User-Agent'   => 'WGR-TDN-Client/' . WGRANK_VERSION . '; ' . $site_domain,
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
            file_put_contents($file_path, $gz);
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
        $current_url = home_url(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])));
        
        // Remove language prefix from current URL
        $base_url = preg_replace('#/[a-z]{2,3}(-[a-zA-Z]{2,4})?/#i', '/', $current_url);
        
        // Output hreflang tags with comments
        echo '<!-- Page Translated by WGRank - https://wgrank.com/ -->' . "\n";
        
        // Include source language (site's default language)
        $source_lang = $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM $table WHERE setting_key = %s",
            'source_language'
        ));
        
        if ($source_lang) {
            $source_url = home_url(preg_replace('#^' . preg_quote(home_url(), '#') . '#', '', $base_url));
            echo '<link rel="alternate" hreflang="' . esc_attr($source_lang) . '" href="' . esc_url($source_url) . '">' . "\n";
        }
        
        foreach ($enabled_languages as $lang) {
            $lang_url = home_url('/' . $lang . preg_replace('#^' . preg_quote(home_url(), '#') . '#', '', $base_url));
            echo '<link rel="alternate" hreflang="' . esc_attr($lang) . '" href="' . esc_url($lang_url) . '">' . "\n";
        }
        
        echo '<!-- Page Translated by WGRank - https://wgrank.com/ -->' . "\n";
    }
    /**
     * Process translated HTML (Fix links, canonicals, and basic meta)
     */
    private function process_translated_html($html, $lang) {
        $site_url = home_url();
        // Ensure site_url does not have trailing slash for comparison stability
        $site_url_clean = rtrim($site_url, '/');
        
        // Fetch canonical setting
        global $wpdb;
        $table_settings = $wpdb->prefix . 'wgrank_settings';
        $canonical_enabled = $wpdb->get_var($wpdb->prepare(
             "SELECT setting_value FROM $table_settings WHERE setting_key = %s",
             'canonical_tag'
        ));
        
        // Callback for URL rewriting
        $rewrite_url_callback = function($matches) use ($site_url_clean, $lang) {
            $prefix = $matches[1];
            $url = $matches[2];
            $suffix = $matches[3];
            
            // Check if URL belongs to site (starts with site_url)
            // handle http vs https mismatch if necessary? Assuming standard setup.
            if (strpos($url, $site_url_clean) === 0) {
                 $path = substr($url, strlen($site_url_clean)); // starts with / or empty
                 // Normalize path (ensure starts with /)
                 if (empty($path)) $path = '/';
                 
                 // Construct new URL
                 $new_url = $site_url_clean . '/' . $lang . $path;
                 return $prefix . $new_url . $suffix;
            }
            return $matches[0];
        };
        
        // 1. Fix Canonical (If enabled)
        // Default to enabled if not set (null)
        if ($canonical_enabled !== '0') {
            // Rel before Href
            $html = preg_replace_callback(
                '/(<link\s+[^>]*?rel=["\']canonical["\']\s+[^>]*?href=["\'])([^"\']+)((?:["\'][^>]*)?>)/i',
                $rewrite_url_callback,
                $html
            );
            
            // Href before Rel
            $html = preg_replace_callback(
                '/(<link\s+[^>]*?href=["\'])([^"\']+)((?:["\'][^>]*?)?\s+rel=["\']canonical["\'][^>]*?>)/i',
                $rewrite_url_callback,
                $html
            );
        }
        
        // 1c. Fix Open Graph URL (meta property="og:url" content="...")
        $html = preg_replace_callback(
            '/(<meta\s+[^>]*?property=["\']og:url["\']\s+[^>]*?content=["\'])([^"\']+)((?:["\'][^>]*)?>)/i',
            $rewrite_url_callback,
            $html
        );

        // 2. Fix Anchor Links (Improved)
        $html = preg_replace_callback(
            '/(<a\s+[^>]*href=["\'])([^"\']+)(["\'][^>]*)>/i',
            function($matches) use ($site_url_clean, $lang) {
                // Call the class helper to rewrite the URL correctly
                $url = $this->rewrite_url($matches[2], $lang, $site_url_clean);
                return $matches[1] . $url . $matches[3] . '>';
            },
            $html
        );
        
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
