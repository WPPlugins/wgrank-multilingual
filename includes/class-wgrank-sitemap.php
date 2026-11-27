<?php
// phpcs:disable WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.AlternativeFunctions.file_system_operations_is_writable, WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.NonceVerification.Missing, Squiz.PHP.DiscouragedFunctions.Discouraged, Internal.LineEndings.Mixed, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.WP.EnqueuedResourceParameters.MissingVersion
/**
 * WGR Sitemap Class
 * Generates and displays sitemaps for enabled languages
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class WGRANK_Sitemap {
    
    /**
     * Render sitemap page
     */
    public function render() {

        // Handle sitemap generation
        if (isset($_POST['wgrank_generate_sitemap']) && check_admin_referer('wgrank_sitemap_nonce')) {
            $this->generate_sitemaps();
        }
        
        $enabled_languages = $this->get_enabled_languages();
        $sitemaps = $this->get_sitemap_urls();
        
        ?>
        <div class="wrap wgrank-sitemap">
            <?php WGRANK_Helper::render_header(__('Sitemap', 'wgrank-multilingual'), 'wgrank-sitemap'); ?>
            
            <div class="wgrank-content" style="margin-top: 20px;">
                <?php if (empty($enabled_languages)): ?>
                    <div class="notice notice-warning">
                        <p><?php 
                            /* translators: 1: opening link tag, 2: closing link tag */
                            echo sprintf(esc_html__('No languages enabled. Please enable languages in %1$sSettings%2$s.', 'wgrank-multilingual'), '<a href="' . esc_url(admin_url('admin.php?page=wgrank-settings')) . '">', '</a>'); 
                        ?></p>
                    </div>
                <?php else: ?>
                    <form method="post" action="">
                        <?php wp_nonce_field('wgrank_sitemap_nonce'); ?>
                        <p>
                            <input type="submit" name="wgrank_generate_sitemap" class="button button-primary" value="<?php esc_attr_e('Generate Sitemaps', 'wgrank-multilingual'); ?>">
                        </p>
                    </form>
                    
                    <?php if (!empty($sitemaps)): ?>
                        <h2><?php esc_html_e('Generated Sitemaps', 'wgrank-multilingual'); ?></h2>
                        
                        <?php if (isset($sitemaps['parent'])): ?>
                            <div class="wgrank-sitemap-parent">
                                <h3><?php esc_html_e('Parent Sitemap', 'wgrank-multilingual'); ?></h3>
                                <table class="wp-list-table widefat fixed striped">
                                    <thead>
                                        <tr>
                                            <th><?php esc_html_e('Sitemap', 'wgrank-multilingual'); ?></th>
                                            <th><?php esc_html_e('URL', 'wgrank-multilingual'); ?></th>
                                            <th><?php esc_html_e('Actions', 'wgrank-multilingual'); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td><strong>wgrank.xml</strong></td>
                                            <td><code><?php echo esc_html($sitemaps['parent']); ?></code></td>
                                            <td><a href="<?php echo esc_url($sitemaps['parent']); ?>" target="_blank" class="button button-small"><?php esc_html_e('View', 'wgrank-multilingual'); ?></a></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (isset($sitemaps['children']) && !empty($sitemaps['children'])): ?>
                            <h3 style="margin-top: 20px;"><?php esc_html_e('Child Sitemaps (Language-specific)', 'wgrank-multilingual'); ?></h3>
                            <table class="wp-list-table widefat fixed striped">
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e('Language', 'wgrank-multilingual'); ?></th>
                                        <th><?php esc_html_e('Sitemap URL', 'wgrank-multilingual'); ?></th>
                                        <th><?php esc_html_e('Actions', 'wgrank-multilingual'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($sitemaps['children'] as $lang => $url): ?>
                                        <tr>
                                            <td>
                                                <?php
                                                $flag_path = WGRANK_PLUGIN_DIR . 'flags/' . $lang . '.svg';
                                                if (file_exists($flag_path)):
                                                ?>
                                                    <img src="<?php echo esc_url(WGRANK_PLUGIN_URL); ?>flags/<?php echo esc_attr($lang); ?>.svg" alt="<?php echo esc_attr($lang); ?>" class="wgrank-flag-small">
                                                <?php endif; ?>
                                                <?php echo esc_html($this->get_language_name($lang)); ?>
                                            </td>
                                            <td>
                                                <code><?php echo esc_html($url); ?></code>
                                            </td>
                                            <td>
                                                <a href="<?php echo esc_url($url); ?>" target="_blank" class="button button-small"><?php esc_html_e('View', 'wgrank-multilingual'); ?></a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
    
    /**
     * Initialize automatic sitemap generation hooks
     */
    public static function init_hooks() {
        // Content change triggers
        add_action('save_post', array(__CLASS__, 'trigger_sitemap_update'), 20);
        add_action('transition_post_status', array(__CLASS__, 'trigger_sitemap_on_status_change'), 20, 3);
        add_action('deleted_post', array(__CLASS__, 'trigger_sitemap_update'), 20);
        
        // Taxonomy triggers
        add_action('created_term', array(__CLASS__, 'trigger_sitemap_update'), 20);
        add_action('edited_term', array(__CLASS__, 'trigger_sitemap_update'), 20);
        add_action('delete_term', array(__CLASS__, 'trigger_sitemap_update'), 20);
        
        // WooCommerce triggers
        add_action('woocommerce_new_product', array(__CLASS__, 'trigger_sitemap_update'), 20);
        add_action('woocommerce_update_product', array(__CLASS__, 'trigger_sitemap_update'), 20);
    }

    /**
     * Debounced trigger for sitemap regeneration on shutdown
     */
    public static function trigger_sitemap_update() {
        if (!has_action('shutdown', array(__CLASS__, 'regenerate_sitemaps_on_shutdown'))) {
            add_action('shutdown', array(__CLASS__, 'regenerate_sitemaps_on_shutdown'));
        }
    }

    /**
     * Trigger on status change (draft <-> publish)
     */
    public static function trigger_sitemap_on_status_change($new_status, $old_status, $post) {
        if ($new_status === 'publish' || $old_status === 'publish') {
            self::trigger_sitemap_update();
        }
    }

    /**
     * Shutdown callback to regenerate sitemaps
     */
    public static function regenerate_sitemaps_on_shutdown() {
        $instance = new self();
        $instance->generate_sitemaps(false);
    }

    /**
     * Generate sitemaps for all enabled languages
     * 
     * @param bool $display_notice Whether to display admin notice on completion
     */
    public function generate_sitemaps($display_notice = true) {
        WGRANK_Helper::log("Sitemap generation started.");
        
        $enabled_languages = $this->get_enabled_languages();
        if (empty($enabled_languages)) {
            return;
        }

        $source_lang = WGRANK_Helper::get_source_language();
        $all_languages = $enabled_languages;
        if (!in_array($source_lang, $all_languages, true)) {
            array_unshift($all_languages, $source_lang);
        }
        $all_languages = array_unique(array_filter($all_languages));

        $upload_dir = wp_upload_dir();
        $sitemap_dir = $upload_dir['basedir'] . '/wgrank-sitemaps/';
        
        // Create directory if it doesn't exist
        if (!file_exists($sitemap_dir)) {
            wp_mkdir_p($sitemap_dir);
        }
        
        // Generate child sitemaps for each language
        foreach ($all_languages as $lang) {
            WGRANK_Helper::log("Generating sitemap for: " . $lang);
            $this->generate_sitemap_for_language($lang, $sitemap_dir, $source_lang, $all_languages);
        }
        
        // Generate parent sitemap
        $this->generate_parent_sitemap($all_languages, $sitemap_dir);
        
        WGRANK_Helper::log("Sitemap generation completed.");
        if ($display_notice && is_admin()) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Sitemaps generated successfully with xhtml:link alternate hreflang tags!', 'wgrank-multilingual') . '</p></div>';
        }
    }
    
    /**
     * Generate parent sitemap (wgrank.xml)
     */
    private function generate_parent_sitemap($languages, $sitemap_dir) {
        $upload_dir = wp_upload_dir();
        $sitemap_url = $upload_dir['baseurl'] . '/wgrank-sitemaps/';
        
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        
        foreach ($languages as $lang) {
            $xml .= '  <sitemap>' . "\n";
            $xml .= '    <loc>' . esc_url($sitemap_url . 'wgrank_' . $lang . '.xml') . '</loc>' . "\n";
            $xml .= '    <lastmod>' . gmdate('Y-m-d\TH:i:s+00:00') . '</lastmod>' . "\n";
            $xml .= '  </sitemap>' . "\n";
        }
        
        $xml .= '</sitemapindex>';
        
        // Save parent sitemap
        file_put_contents($sitemap_dir . 'wgrank.xml', $xml);
    }
    
    /**
     * Generate sitemap for a specific language (wgrank_hi.xml, etc.) with xhtml:link tags
     */
    private function generate_sitemap_for_language($lang, $sitemap_dir, $source_lang = 'en', $all_languages = array()) {
        $site_url = home_url();
        if (empty($all_languages)) {
            $all_languages = $this->get_enabled_languages();
            if (!in_array($source_lang, $all_languages, true)) {
                array_unshift($all_languages, $source_lang);
            }
        }
        
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
        
        $added_base_urls = array();

        // 1. Language Root / Homepage
        $home_base_url = trailingslashit($site_url);
        $xml .= $this->build_url_entry($home_base_url, current_time('mysql'), $lang, $source_lang, $all_languages, $site_url);
        $added_base_urls[$home_base_url] = true;

        // Get enabled content types
        $content_types = $this->get_enabled_content_types();
        
        // Add posts
        if (in_array('post', $content_types)) {
            $posts = get_posts(array('numberposts' => -1, 'post_status' => 'publish'));
            foreach ($posts as $post) {
                $base_url = get_permalink($post->ID);
                if ($base_url && !isset($added_base_urls[$base_url])) {
                    $xml .= $this->build_url_entry($base_url, $post->post_modified, $lang, $source_lang, $all_languages, $site_url);
                    $added_base_urls[$base_url] = true;
                }
            }
        }
        
        // Add pages
        if (in_array('page', $content_types)) {
            $pages = get_pages(array('post_status' => 'publish'));
            foreach ($pages as $page) {
                $base_url = get_permalink($page->ID);
                if ($base_url && !isset($added_base_urls[$base_url])) {
                    $xml .= $this->build_url_entry($base_url, $page->post_modified, $lang, $source_lang, $all_languages, $site_url);
                    $added_base_urls[$base_url] = true;
                }
            }
        }
        
        // Add categories
        if (in_array('category', $content_types)) {
            $categories = get_categories(array('hide_empty' => false));
            foreach ($categories as $category) {
                $term_link = get_term_link($category);
                if (!is_wp_error($term_link) && !isset($added_base_urls[$term_link])) {
                    $xml .= $this->build_url_entry($term_link, current_time('mysql'), $lang, $source_lang, $all_languages, $site_url);
                    $added_base_urls[$term_link] = true;
                }
            }
        }
        
        // Add tags
        if (in_array('post_tag', $content_types)) {
            $tags = get_tags(array('hide_empty' => false));
            foreach ($tags as $tag) {
                $term_link = get_term_link($tag);
                if (!is_wp_error($term_link) && !isset($added_base_urls[$term_link])) {
                    $xml .= $this->build_url_entry($term_link, current_time('mysql'), $lang, $source_lang, $all_languages, $site_url);
                    $added_base_urls[$term_link] = true;
                }
            }
        }
        
        // Add WooCommerce products if enabled
        if (in_array('product', $content_types) && class_exists('WooCommerce')) {
            $products = get_posts(array('post_type' => 'product', 'numberposts' => -1, 'post_status' => 'publish'));
            foreach ($products as $product) {
                $base_url = get_permalink($product->ID);
                if ($base_url && !isset($added_base_urls[$base_url])) {
                    $xml .= $this->build_url_entry($base_url, $product->post_modified, $lang, $source_lang, $all_languages, $site_url);
                    $added_base_urls[$base_url] = true;
                }
            }
        }
        
        // Add product categories
        if (in_array('product_cat', $content_types) && class_exists('WooCommerce')) {
            $product_cats = get_terms(array('taxonomy' => 'product_cat', 'hide_empty' => false));
            if (!is_wp_error($product_cats)) {
                foreach ($product_cats as $cat) {
                    $term_link = get_term_link($cat);
                    if (!is_wp_error($term_link) && !isset($added_base_urls[$term_link])) {
                        $xml .= $this->build_url_entry($term_link, current_time('mysql'), $lang, $source_lang, $all_languages, $site_url);
                        $added_base_urls[$term_link] = true;
                    }
                }
            }
        }
        
        // Add product tags
        if (in_array('product_tag', $content_types) && class_exists('WooCommerce')) {
            $product_tags = get_terms(array('taxonomy' => 'product_tag', 'hide_empty' => false));
            if (!is_wp_error($product_tags)) {
                foreach ($product_tags as $tag) {
                    $term_link = get_term_link($tag);
                    if (!is_wp_error($term_link) && !isset($added_base_urls[$term_link])) {
                        $xml .= $this->build_url_entry($term_link, current_time('mysql'), $lang, $source_lang, $all_languages, $site_url);
                        $added_base_urls[$term_link] = true;
                    }
                }
            }
        }
        
        // Add cached pages from database
        $cached_pages = $this->get_cached_pages($lang);
        foreach ($cached_pages as $cached_page) {
            $cached_url = $cached_page->url;
            $clean_base_url = $this->get_localized_url($cached_url, $source_lang, $source_lang, $site_url);
            if (!isset($added_base_urls[$clean_base_url])) {
                $xml .= $this->build_url_entry($clean_base_url, $cached_page->created_at, $lang, $source_lang, $all_languages, $site_url);
                $added_base_urls[$clean_base_url] = true;
            }
        }
        
        $xml .= '</urlset>';
        
        // Save sitemap file securely
        $safe_lang = sanitize_key($lang);
        file_put_contents($sitemap_dir . 'wgrank_' . $safe_lang . '.xml', $xml);
    }
    
    /**
     * Build an XML <url> element with <loc> and <xhtml:link> alternates
     */
    private function build_url_entry($base_url, $lastmod, $current_lang, $source_lang, $all_languages, $site_url) {
        $loc = $this->get_localized_url($base_url, $current_lang, $source_lang, $site_url);
        
        $xml = '  <url>' . "\n";
        $xml .= '    <loc>' . esc_url($loc) . '</loc>' . "\n";
        $xml .= '    <lastmod>' . gmdate('Y-m-d', strtotime($lastmod)) . '</lastmod>' . "\n";
        
        // xhtml:link alternates
        // 1. Source language
        $source_url = $this->get_localized_url($base_url, $source_lang, $source_lang, $site_url);
        $xml .= '    <xhtml:link rel="alternate" hreflang="' . esc_attr($source_lang) . '" href="' . esc_url($source_url) . '"/>' . "\n";
        
        // 2. x-default (points to source/root URL)
        $xml .= '    <xhtml:link rel="alternate" hreflang="x-default" href="' . esc_url($source_url) . '"/>' . "\n";
        
        // 3. Each alternate enabled language
        foreach ($all_languages as $alt_lang) {
            if ($alt_lang !== $source_lang) {
                $alt_url = $this->get_localized_url($base_url, $alt_lang, $source_lang, $site_url);
                $xml .= '    <xhtml:link rel="alternate" hreflang="' . esc_attr($alt_lang) . '" href="' . esc_url($alt_url) . '"/>' . "\n";
            }
        }
        
        $xml .= '  </url>' . "\n";
        return $xml;
    }
    
    /**
     * Build language-specific URL from base URL
     */
    private function get_localized_url($base_url, $target_lang, $source_lang, $site_url) {
        $clean_site = rtrim($site_url, '/');
        // Extract the path relative to site_url
        $path = '';
        if (strpos($base_url, $clean_site) === 0) {
            $path = substr($base_url, strlen($clean_site));
        } else {
            $parsed = wp_parse_url($base_url, PHP_URL_PATH);
            $path = $parsed ? $parsed : '/';
        }
        $path = '/' . ltrim($path, '/');
        
        // Strip any existing language prefix (e.g. /hi/, /es/, /zh-CN/)
        $clean_path = preg_replace('#^/([a-z]{2,3}(-[a-zA-Z]{2,4})?)(/|$)#i', '/', $path);
        $clean_path = '/' . ltrim($clean_path, '/');
        
        if ($target_lang === $source_lang || $target_lang === 'x-default') {
            $final_url = $clean_site . $clean_path;
        } else {
            $final_url = $clean_site . '/' . $target_lang . $clean_path;
        }
        
        // Remove duplicate slashes (except in protocol) and ensure trailing slash
        $final_url = preg_replace('#([^:])//+#', '$1/', $final_url);
        return trailingslashit($final_url);
    }
    
    /**
     * Get cached pages for a language
     */
    private function get_cached_pages($language) {
        global $wpdb;
        $table = $wpdb->prefix . 'wgrank_cache';
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT url, created_at FROM $table WHERE language = %s",
            $language
        )); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.SchemaChange
    }
    
    /**
     * Get sitemap URLs
     */
    private function get_sitemap_urls() {
        $upload_dir = wp_upload_dir();
        $sitemap_dir = $upload_dir['basedir'] . '/wgrank-sitemaps/';
        $sitemap_url = $upload_dir['baseurl'] . '/wgrank-sitemaps/';
        
        $sitemaps = array();
        
        if (!file_exists($sitemap_dir)) {
            return $sitemaps;
        }
        
        // Check for parent sitemap
        if (file_exists($sitemap_dir . 'wgrank.xml')) {
            $sitemaps['parent'] = $sitemap_url . 'wgrank.xml';
        }
        
        // Get child sitemaps (both wgrank_*.xml and legacy wpglobalrank_*.xml)
        $files = glob($sitemap_dir . 'wgrank_*.xml');
        if ($files) {
            $sitemaps['children'] = array();
            foreach ($files as $file) {
                $filename = basename($file);
                preg_match('/wgrank_(.+)\.xml/', $filename, $matches);
                if (isset($matches[1])) {
                    $lang = $matches[1];
                    $sitemaps['children'][$lang] = $sitemap_url . $filename;
                }
            }
        }
        
        return $sitemaps;
    }
    
    /**
     * Get enabled languages
     */
    private function get_enabled_languages() {
        global $wpdb;
        $table = $wpdb->prefix . 'wgrank_settings';
        
        $result = $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM $table WHERE setting_key = %s",
            'enabled_languages'
        )); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.SchemaChange
        
        if ($result) {
            $languages = json_decode($result, true);
            return is_array($languages) ? $languages : array();
        }
        
        return array();
    }
    
    /**
     * Get enabled content types
     */
    private function get_enabled_content_types() {
        global $wpdb;
        $table = $wpdb->prefix . 'wgrank_settings';
        
        $result = $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM $table WHERE setting_key = %s",
            'content_types'
        )); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.SchemaChange
        
        if ($result) {
            $types = json_decode($result, true);
            return is_array($types) ? $types : array('post', 'page');
        }
        
        return array('post', 'page');
    }
    
    /**
     * Get language name
     */
    private function get_language_name($code) {
        $source_lang = WGRANK_Helper::get_source_language();
        $all_langs = array(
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
        
        $name = isset($all_langs[$code]) ? $all_langs[$code] : ucfirst($code);
        if ($code === $source_lang) {
            $name .= ' (' . __('Default', 'wgrank-multilingual') . ')';
        }
        return $name;
    }
}






