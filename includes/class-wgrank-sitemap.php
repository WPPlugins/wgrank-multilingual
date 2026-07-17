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
            <?php WGRANK_Helper::render_header('Sitemap', 'wgrank-sitemap'); ?>
            
            <div class="wgrank-content" style="margin-top: 20px;">
                <?php if (empty($enabled_languages)): ?>
                    <div class="notice notice-warning">
                        <p>No languages enabled. Please enable languages in <a href="<?php echo esc_url(admin_url('admin.php?page=wgrank-settings')); ?>">Settings</a>.</p>
                    </div>
                <?php else: ?>
                    <form method="post" action="">
                        <?php wp_nonce_field('wgrank_sitemap_nonce'); ?>
                        <p>
                            <input type="submit" name="wgrank_generate_sitemap" class="button button-primary" value="Generate Sitemaps">
                        </p>
                    </form>
                    
                    <?php if (!empty($sitemaps)): ?>
                        <h2>Generated Sitemaps</h2>
                        
                        <?php if (isset($sitemaps['parent'])): ?>
                            <div class="wgrank-sitemap-parent">
                                <h3>Parent Sitemap</h3>
                                <table class="wp-list-table widefat fixed striped">
                                    <thead>
                                        <tr>
                                            <th>Sitemap</th>
                                            <th>URL</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td><strong>wpglobalrank.xml</strong></td>
                                            <td><code><?php echo esc_html($sitemaps['parent']); ?></code></td>
                                            <td><a href="<?php echo esc_url($sitemaps['parent']); ?>" target="_blank" class="button button-small">View</a></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (isset($sitemaps['children']) && !empty($sitemaps['children'])): ?>
                            <h3 style="margin-top: 20px;">Child Sitemaps (Language-specific)</h3>
                            <table class="wp-list-table widefat fixed striped">
                                <thead>
                                    <tr>
                                        <th>Language</th>
                                        <th>Sitemap URL</th>
                                        <th>Actions</th>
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
                                                <a href="<?php echo esc_url($url); ?>" target="_blank" class="button button-small">View</a>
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
     * Generate sitemaps for all enabled languages
     */
    private function generate_sitemaps() {
        WGRANK_Helper::log("Sitemap generation started.");
        
        $enabled_languages = $this->get_enabled_languages();
        $upload_dir = wp_upload_dir();
        $sitemap_dir = $upload_dir['basedir'] . '/wgrank-sitemaps/';
        
        // Create directory if it doesn't exist
        if (!file_exists($sitemap_dir)) {
            wp_mkdir_p($sitemap_dir);
        }
        
        // Generate child sitemaps for each language
        foreach ($enabled_languages as $lang) {
            WGRANK_Helper::log("Generating sitemap for: " . $lang);
            $this->generate_sitemap_for_language($lang, $sitemap_dir);
        }
        
        // Generate parent sitemap
        $this->generate_parent_sitemap($enabled_languages, $sitemap_dir);
        
        WGRANK_Helper::log("Sitemap generation completed.");
        ?>
        <div class="notice notice-success"><p>Sitemaps generated successfully!</p></div>
        <?php
    }
    
    /**
     * Generate parent sitemap (wpglobalrank.xml)
     */
    private function generate_parent_sitemap($languages, $sitemap_dir) {
        $upload_dir = wp_upload_dir();
        $sitemap_url = $upload_dir['baseurl'] . '/wgrank-sitemaps/';
        
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        
        foreach ($languages as $lang) {
            $xml .= '  <sitemap>' . "\n";
            $xml .= '    <loc>' . esc_url($sitemap_url . 'wpglobalrank_' . $lang . '.xml') . '</loc>' . "\n";
            $xml .= '    <lastmod>' . gmdate('Y-m-d\TH:i:s+00:00') . '</lastmod>' . "\n";
            $xml .= '  </sitemap>' . "\n";
        }
        
        $xml .= '</sitemapindex>';
        
        // Save parent sitemap
        file_put_contents($sitemap_dir . 'wpglobalrank.xml', $xml);
    }
    
    /**
     * Generate sitemap for a specific language (wpglobalrank_hi.xml, etc.)
     */
    private function generate_sitemap_for_language($lang, $sitemap_dir) {
        $site_url = home_url();
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        
        // Get enabled content types
        $content_types = $this->get_enabled_content_types();
        
        // Add posts
        if (in_array('post', $content_types)) {
            $posts = get_posts(array('numberposts' => -1, 'post_status' => 'publish'));
            foreach ($posts as $post) {
                $url = trailingslashit($site_url) . $lang . '/' . $post->post_name . '/';
                $xml .= $this->add_url_to_sitemap($url, $post->post_modified);
            }
        }
        
        // Add pages
        if (in_array('page', $content_types)) {
            $pages = get_pages(array('post_status' => 'publish'));
            foreach ($pages as $page) {
                $url = trailingslashit($site_url) . $lang . '/' . $page->post_name . '/';
                $xml .= $this->add_url_to_sitemap($url, $page->post_modified);
            }
        }
        
        // Add categories
        if (in_array('category', $content_types)) {
            $categories = get_categories(array('hide_empty' => false));
            foreach ($categories as $category) {
                $url = trailingslashit($site_url) . $lang . '/category/' . $category->slug . '/';
                $xml .= $this->add_url_to_sitemap($url, gmdate('Y-m-d H:i:s'));
            }
        }
        
        // Add tags
        if (in_array('post_tag', $content_types)) {
            $tags = get_tags(array('hide_empty' => false));
            foreach ($tags as $tag) {
                $url = trailingslashit($site_url) . $lang . '/tag/' . $tag->slug . '/';
                $xml .= $this->add_url_to_sitemap($url, gmdate('Y-m-d H:i:s'));
            }
        }
        
        // Add WooCommerce products if enabled
        if (in_array('product', $content_types) && class_exists('WooCommerce')) {
            $products = get_posts(array('post_type' => 'product', 'numberposts' => -1, 'post_status' => 'publish'));
            foreach ($products as $product) {
                $url = trailingslashit($site_url) . $lang . '/product/' . $product->post_name . '/';
                $xml .= $this->add_url_to_sitemap($url, $product->post_modified);
            }
        }
        
        // Add product categories
        if (in_array('product_cat', $content_types) && class_exists('WooCommerce')) {
            $product_cats = get_terms(array('taxonomy' => 'product_cat', 'hide_empty' => false));
            foreach ($product_cats as $cat) {
                $url = trailingslashit($site_url) . $lang . '/product-category/' . $cat->slug . '/';
                $xml .= $this->add_url_to_sitemap($url, gmdate('Y-m-d H:i:s'));
            }
        }
        
        // Add product tags
        if (in_array('product_tag', $content_types) && class_exists('WooCommerce')) {
            $product_tags = get_terms(array('taxonomy' => 'product_tag', 'hide_empty' => false));
            foreach ($product_tags as $tag) {
                $url = trailingslashit($site_url) . $lang . '/product-tag/' . $tag->slug . '/';
                $xml .= $this->add_url_to_sitemap($url, gmdate('Y-m-d H:i:s'));
            }
        }
        
        // Add cached pages from database
        $cached_pages = $this->get_cached_pages($lang);
        foreach ($cached_pages as $cached_page) {
            $xml .= $this->add_url_to_sitemap($cached_page->url, $cached_page->created_at);
        }
        
        $xml .= '</urlset>';
        
        // Save sitemap file securely
        $safe_lang = sanitize_key($lang);
        file_put_contents($sitemap_dir . 'wpglobalrank_' . $safe_lang . '.xml', $xml);
    }
    
    /**
     * Add URL to sitemap XML
     */
    private function add_url_to_sitemap($url, $lastmod) {
        $xml = '  <url>' . "\n";
        $xml .= '    <loc>' . esc_url($url) . '</loc>' . "\n";
        $xml .= '    <lastmod>' . gmdate('Y-m-d', strtotime($lastmod)) . '</lastmod>' . "\n";
        $xml .= '  </url>' . "\n";
        return $xml;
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
        if (file_exists($sitemap_dir . 'wpglobalrank.xml')) {
            $sitemaps['parent'] = $sitemap_url . 'wpglobalrank.xml';
        }
        
        // Get child sitemaps
        $files = glob($sitemap_dir . 'wpglobalrank_*.xml');
        if ($files) {
            $sitemaps['children'] = array();
            foreach ($files as $file) {
                $filename = basename($file);
                preg_match('/wpglobalrank_(.+)\.xml/', $filename, $matches);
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
        $languages = array(
            'hi' => 'Hindi',
            'es' => 'Spanish',
            'fr' => 'French',
            'de' => 'German',
            'it' => 'Italian',
            'pt' => 'Portuguese',
            'ru' => 'Russian',
            'ja' => 'Japanese',
            'ko' => 'Korean',
            'zh-CN' => 'Chinese (Simplified)',
            'ar' => 'Arabic',
            'bn' => 'Bengali'
        );
        
        return isset($languages[$code]) ? $languages[$code] : ucfirst($code);
    }
}






