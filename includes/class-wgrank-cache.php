<?php
// phpcs:disable WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.AlternativeFunctions.file_system_operations_is_writable, WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.NonceVerification.Missing, Squiz.PHP.DiscouragedFunctions.Discouraged, Internal.LineEndings.Mixed, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.WP.EnqueuedResourceParameters.MissingVersion
/**
 * WGR Cache Class
 * Manages cached translations
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class WGRANK_Cache {
    
    /**
     * Render cache page
     */
    public function render() {
        // Handle manual URL purge
        if (isset($_POST['wgrank_purge_single_url']) && check_admin_referer('wgrank_purge_url_nonce')) {
            $raw_url = isset($_POST['wgrank_purge_url']) ? sanitize_text_field(wp_unslash($_POST['wgrank_purge_url'])) : '';
            $target_lang = isset($_POST['wgrank_purge_lang']) ? sanitize_text_field(wp_unslash($_POST['wgrank_purge_lang'])) : '';
            
            if (!empty($raw_url)) {
                $result = $this->purge_url_cache($raw_url, $target_lang);
                if ($result['success']) {
                    echo '<div class="notice notice-success is-dismissible"><p><strong>' . esc_html__('Cache successfully purged.', 'wgrank-multilingual') . '</strong> ' . 
                        sprintf(
                            /* translators: 1: URL, 2: language info, 3: number of files deleted */
                            esc_html__('Cleared for "%1$s" in %2$s (%3$d cache file(s) removed).', 'wgrank-multilingual'),
                            '<code>' . esc_html($result['url']) . '</code>',
                            '<strong>' . esc_html($result['lang_label']) . '</strong>',
                            intval($result['deleted_files'])
                        ) . 
                        '</p></div>';

                    // Toast notification container
                    $toast_desc = sprintf(
                        /* translators: 1: URL, 2: number of files deleted */
                        esc_html__('Cleared for "%1$s" (%2$d file(s) removed)', 'wgrank-multilingual'),
                        esc_html($result['url']),
                        intval($result['deleted_files'])
                    );

                    echo '<div class="wgrank-toast-container">' .
                         '<div class="wgrank-toast wgrank-toast--success" id="wgrank-cache-toast">' .
                         '<span class="wgrank-toast__icon">✓</span>' .
                         '<div class="wgrank-toast__content">' .
                         '<div class="wgrank-toast__title">' . esc_html__('Cache successfully purged', 'wgrank-multilingual') . '</div>' .
                         '<div class="wgrank-toast__desc">' . esc_html($toast_desc) . '</div>' .
                         '</div>' .
                         '<button type="button" class="wgrank-toast__close" aria-label="Close">&times;</button>' .
                         '</div>' .
                         '</div>';
                } else {
                    echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('Could not clear cache for the specified URL.', 'wgrank-multilingual') . '</p></div>';
                }
            } else {
                echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__('Please enter a valid URL or path to clear cache.', 'wgrank-multilingual') . '</p></div>';
            }
        }

        // Handle full cache clearing
        if (isset($_POST['wgrank_clear_cache']) && check_admin_referer('wgrank_cache_nonce')) {
            $this->clear_all_cache();
        }
        
        if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
            if (isset($_GET['_wpnonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'wgrank_delete_cache')) {
                $this->delete_cache_entry(absint($_GET['id']));
            } else {
                wp_die(esc_html__('Security check failed.', 'wgrank-multilingual'));
            }
        }
        
        $cache_entries = $this->get_cache_entries();
        $stats = $this->get_cache_stats();
        $enabled_languages = $this->get_enabled_languages_list();
        
        ?>
        <div class="wrap wgrank-cache">
            <?php WGRANK_Helper::render_header(__('Translations', 'wgrank-multilingual'), 'wgrank-cache'); ?>
            
            <div class="wgrank-content" style="margin-top: 20px;">
                <div class="wgrank-cache-stats">
                    <div class="wgrank-stat-card">
                        <h3><?php esc_html_e('Total Translated Pages', 'wgrank-multilingual'); ?></h3>
                        <p class="wgrank-stat-number"><?php echo esc_html($stats['total'] ? $stats['total'] : 0); ?></p>
                    </div>
                    <div class="wgrank-stat-card">
                        <h3><?php esc_html_e('Storage Size', 'wgrank-multilingual'); ?></h3>
                        <p class="wgrank-stat-number"><?php echo esc_html($stats['size']); ?></p>
                    </div>
                </div>

                <!-- Manual URL Cache Purge Section -->
                <div class="wgrank-option-card" style="background: #fff; padding: 20px; border: 1px solid #ccd0d4; box-shadow: 0 1px 1px rgba(0,0,0,.04); margin-bottom: 25px; border-radius: 4px;">
                    <h2 style="margin-top: 0; font-size: 1.3em;"><?php esc_html_e('Purge Cache for Specific URL', 'wgrank-multilingual'); ?></h2>
                    <p style="color: #64748b; font-size: 13px; margin-bottom: 15px;">
                        <?php esc_html_e('Enter any URL or relative page path to instantly delete its cached translation files and database entries.', 'wgrank-multilingual'); ?>
                    </p>
                    <form method="post" id="wgrank-purge-url-form" action="" style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center;">
                        <?php wp_nonce_field('wgrank_purge_url_nonce'); ?>
                        <input type="text" id="wgrank-purge-url-input" name="wgrank_purge_url" placeholder="<?php echo esc_attr(home_url('/sample-page/')); ?> or /sample-page/" class="regular-text" style="flex: 1; min-width: 280px; height: 38px;" required>
                        <select id="wgrank-purge-lang-select" name="wgrank_purge_lang" style="height: 38px; min-width: 160px;">
                            <option value=""><?php esc_html_e('All Languages', 'wgrank-multilingual'); ?></option>
                            <?php foreach ($enabled_languages as $code => $name): ?>
                                <option value="<?php echo esc_attr($code); ?>"><?php echo esc_html($name . ' (' . $code . ')'); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="submit" id="wgrank-purge-url-btn" name="wgrank_purge_single_url" class="button button-primary" style="height: 38px; padding: 0 18px;" value="<?php esc_attr_e('Purge URL Cache', 'wgrank-multilingual'); ?>">
                    </form>
                </div>
                
                <form method="post" action="" onsubmit="return confirm('<?php esc_attr_e('Are you sure you want to clear all translated pages?', 'wgrank-multilingual'); ?>');" style="margin-bottom: 25px;">
                    <?php wp_nonce_field('wgrank_cache_nonce'); ?>
                    <p>
                        <input type="submit" name="wgrank_clear_cache" class="button button-secondary" value="<?php esc_attr_e('Clear All Translated Pages', 'wgrank-multilingual'); ?>">
                    </p>
                </form>
                
                <?php if (!empty($cache_entries)): ?>
                    <h2><?php esc_html_e('Translated Pages', 'wgrank-multilingual'); ?></h2>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('URL', 'wgrank-multilingual'); ?></th>
                                <th><?php esc_html_e('Language', 'wgrank-multilingual'); ?></th>
                                <th><?php esc_html_e('Created', 'wgrank-multilingual'); ?></th>
                                <th><?php esc_html_e('Actions', 'wgrank-multilingual'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cache_entries as $entry): ?>
                                <tr>
                                    <td><code><?php echo esc_html($entry->url); ?></code></td>
                                    <td>
                                        <?php
                                        $flag_path = WGRANK_PLUGIN_DIR . 'flags/' . $entry->language . '.svg';
                                        if (file_exists($flag_path)):
                                        ?>
                                            <img src="<?php echo esc_url(WGRANK_PLUGIN_URL); ?>flags/<?php echo esc_attr($entry->language); ?>.svg" alt="<?php echo esc_attr($entry->language); ?>" class="wgrank-flag-small">
                                        <?php endif; ?>
                                        <?php echo esc_html($entry->language); ?>
                                    </td>
                                    <td><?php echo esc_html(gmdate('Y-m-d H:i:s', strtotime($entry->created_at))); ?></td>
                                    <td>
                                        <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=wgrank-cache&action=delete&id=' . $entry->id), 'wgrank_delete_cache')); ?>" class="button button-small" onclick="return confirm('<?php esc_attr_e('Delete this cache entry?', 'wgrank-multilingual'); ?>');"><?php esc_html_e('Delete', 'wgrank-multilingual'); ?></a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p><?php esc_html_e('No cached pages found.', 'wgrank-multilingual'); ?></p>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
    
    /**
     * Clear all cache
     */
    private function clear_all_cache() {
        global $wpdb;
        $table = $wpdb->prefix . 'wgrank_cache';
        
        // 1. Clear Database
        $wpdb->query("TRUNCATE TABLE $table");
        
        // Clear files but keep the root cache directory intact to prevent Windows locking issues
        $cache_dir = WGRANK_Helper::get_cache_dir();
        if (file_exists($cache_dir)) {
            $objects = scandir($cache_dir);
            foreach ($objects as $object) {
                if ($object != "." && $object != "..") {
                    $path = $cache_dir . $object;
                    if (is_dir($path) && !is_link($path)) {
                        $this->rrmdir($path);
                    } else {
                        @unlink($path);
                    }
                }
            }
        } else {
            @mkdir($cache_dir, 0755, true);
        }
        
        WGRANK_Helper::log("Cache: All entries cleared (DB and Files).");
        echo '<div class="notice notice-success"><p>All cache cleared successfully!</p></div>';
    }
    
    /**
     * Recursively remove directory
     */
    private function rrmdir($dir) {
        if (is_dir($dir)) {
            $objects = scandir($dir);
            foreach ($objects as $object) {
                if ($object != "." && $object != "..") {
                    if (is_dir($dir . "/" . $object) && !is_link($dir . "/" . $object))
                        $this->rrmdir($dir . "/" . $object);
                    else
                        unlink($dir . "/" . $object);
                }
            }
            rmdir($dir);
        }
    }
    
    /**
     * Delete single cache entry
     */
    private function delete_cache_entry($id) {
        global $wpdb;
        $table = $wpdb->prefix . 'wgrank_cache';
        
        $wpdb->delete($table, array('id' => intval($id)), array('%d'));
        
        WGRANK_Helper::log("Cache: Deleted entry ID " . $id);
        echo '<div class="notice notice-success"><p>Cache entry deleted successfully!</p></div>';
    }
    
    /**
     * Get cache entries
     */
    private function get_cache_entries() {
        global $wpdb;
        $table = $wpdb->prefix . 'wgrank_cache';
        
        return $wpdb->get_results("SELECT * FROM $table ORDER BY created_at DESC LIMIT 100");
    }
    
    private function get_cache_stats() {
        global $wpdb;
        $table = $wpdb->prefix . 'wgrank_cache';
        
        $total = $wpdb->get_var("SELECT COUNT(*) FROM $table");
        
        // Calculate true size from disk (GZ files)
        $size_bytes = $this->get_dir_size(WGRANK_Helper::get_cache_dir());
        $size = $this->format_bytes($size_bytes);
        
        return array(
            'total' => $total,
            'size' => $size
        );
    }
    
    /**
     * Get directory size
     */
    private function get_dir_size($dir) {
        $size = 0;
        if (is_dir($dir)) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $size += $file->getSize();
                }
            }
        }
        return $size;
    }
    
    /**
     * Format bytes to human readable
     */
    private function format_bytes($bytes) {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2) . ' GB';
        } elseif ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        } elseif ($bytes >= 1024) {
            return number_format($bytes / 1024, 2) . ' KB';
        } else {
            return $bytes . ' bytes';
        }
    }
    
    /**
     * Get enabled languages list with full names
     */
    public function get_enabled_languages_list() {
        global $wpdb;
        $table = $wpdb->prefix . 'wgrank_settings';
        $result = $wpdb->get_var($wpdb->prepare("SELECT setting_value FROM $table WHERE setting_key = %s", 'enabled_languages'));
        
        $all_langs = array(
            'af' => 'Afrikaans', 'sq' => 'Albanian', 'am' => 'Amharic', 'ar' => 'Arabic', 'hy' => 'Armenian', 
            'az' => 'Azerbaijani', 'eu' => 'Basque', 'be' => 'Belarusian', 'bn' => 'Bengali', 'bs' => 'Bosnian', 
            'bg' => 'Bulgarian', 'ca' => 'Catalan', 'ceb' => 'Cebuano', 'ny' => 'Chichewa', 'zh-CN' => 'Chinese (Simplified)', 
            'zh-TW' => 'Chinese (Traditional)', 'co' => 'Corsican', 'hr' => 'Croatian', 'cs' => 'Czech', 'da' => 'Danish', 
            'nl' => 'Dutch', 'en' => 'English', 'eo' => 'Esperanto', 'et' => 'Estonian', 'tl' => 'Filipino', 'fi' => 'Finnish', 
            'fr' => 'French', 'fy' => 'Frisian', 'gl' => 'Galician', 'ka' => 'Georgian', 'de' => 'German', 'el' => 'Greek', 
            'gu' => 'Gujarati', 'ht' => 'Haitian Creole', 'ha' => 'Hausa', 'haw' => 'Hawaiian', 'iw' => 'Hebrew', 'hi' => 'Hindi', 
            'hmn' => 'Hmong', 'hu' => 'Hungarian', 'is' => 'Icelandic', 'ig' => 'Igbo', 'id' => 'Indonesian', 'ga' => 'Irish', 
            'it' => 'Italian', 'ja' => 'Japanese', 'jw' => 'Javanese', 'kn' => 'Kannada', 'kk' => 'Kazakh', 'km' => 'Khmer', 
            'ko' => 'Korean', 'ku' => 'Kurdish', 'ky' => 'Kyrgyz', 'lo' => 'Lao', 'la' => 'Latin', 'lv' => 'Latvian', 
            'lt' => 'Lithuanian', 'lb' => 'Luxembourgish', 'mk' => 'Macedonian', 'mg' => 'Malagasy', 'ms' => 'Malay', 
            'ml' => 'Malayalam', 'mt' => 'Maltese', 'mi' => 'Maori', 'mr' => 'Marathi', 'mn' => 'Mongolian', 'my' => 'Myanmar', 
            'ne' => 'Nepali', 'no' => 'Norwegian', 'ps' => 'Pashto', 'fa' => 'Persian', 'pl' => 'Polish', 'pt' => 'Portuguese', 
            'pa' => 'Punjabi', 'ro' => 'Romanian', 'ru' => 'Russian', 'sm' => 'Samoan', 'gd' => 'Scots Gaelic', 'sr' => 'Serbian', 
            'st' => 'Sesotho', 'sn' => 'Shona', 'sd' => 'Sindhi', 'si' => 'Sinhala', 'sk' => 'Slovak', 'sl' => 'Slovenian', 
            'so' => 'Somali', 'es' => 'Spanish', 'su' => 'Sundanese', 'sw' => 'Swahili', 'sv' => 'Swedish', 'tg' => 'Tajik', 
            'ta' => 'Tamil', 'te' => 'Telugu', 'th' => 'Thai', 'tr' => 'Turkish', 'uk' => 'Ukrainian', 'ur' => 'Urdu', 
            'uz' => 'Uzbek', 'vi' => 'Vietnamese', 'cy' => 'Welsh', 'xh' => 'Xhosa', 'yi' => 'Yiddish', 'yo' => 'Yoruba', 'zu' => 'Zulu'
        );

        $out = array();
        if ($result) {
            $enabled = json_decode($result, true);
            if (is_array($enabled)) {
                foreach ($enabled as $code) {
                    $out[$code] = isset($all_langs[$code]) ? $all_langs[$code] : strtoupper($code);
                }
            }
        }
        return $out;
    }

    /**
     * Initialize caching & invalidation hooks
     */
    public static function init_js_caching() {
        $instance = new self();

        // 1. Post / Page / Custom Post Type / WooCommerce Product Lifecycle Hooks
        add_action('save_post', array($instance, 'clear_specific_cache_on_update'), 10, 3);
        add_action('post_updated', array($instance, 'clear_specific_cache_on_update'), 10, 3);
        add_action('transition_post_status', array($instance, 'clear_post_status_transition'), 10, 3);
        add_action('wp_trash_post', array($instance, 'clear_post_id_cache'), 10, 1);
        add_action('untrash_post', array($instance, 'clear_post_id_cache'), 10, 1);
        add_action('before_delete_post', array($instance, 'clear_post_id_cache'), 10, 1);
        add_action('clean_post_cache', array($instance, 'clear_post_id_cache'), 10, 1);

        // WooCommerce product hooks
        add_action('woocommerce_update_product', array($instance, 'clear_post_id_cache'), 10, 1);
        add_action('woocommerce_new_product', array($instance, 'clear_post_id_cache'), 10, 1);
        add_action('woocommerce_duplicate_product', array($instance, 'clear_post_id_cache'), 10, 1);

        // Elementor Save Hook
        add_action('elementor/editor/after_save', array($instance, 'clear_post_id_cache'), 10, 1);

        // 2. Taxonomy Term Hooks (Category, Post Tag, Product Cat, Product Tag)
        add_action('edited_term', array($instance, 'clear_term_cache_on_update'), 10, 3);
        add_action('created_term', array($instance, 'clear_term_cache_on_update'), 10, 3);
        add_action('delete_term', array($instance, 'clear_term_cache_on_update'), 10, 3);
        add_action('clean_term_cache', array($instance, 'clear_term_cache_on_clean'), 10, 2);
    }
    
    /**
     * Clear specific cache when a post, page, or product is saved/updated
     */
    public function clear_specific_cache_on_update($post_id, $post = null, $update = null) {
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
            return;
        }

        $permalink = get_permalink($post_id);
        if (!$permalink) return;
        
        $this->delete_url_from_cache($permalink);

        // Also invalidate front page cache to refresh any product/post query grids
        $this->delete_url_from_cache(home_url('/'));
    }

    /**
     * Clear cache on post status transitions (e.g. publish -> draft, draft -> publish)
     */
    public function clear_post_status_transition($new_status, $old_status, $post) {
        if ($new_status === 'publish' || $old_status === 'publish') {
            if ($post && !empty($post->ID)) {
                $this->clear_post_id_cache($post->ID);
            }
        }
    }

    /**
     * Clear cache directly by Post ID
     */
    public function clear_post_id_cache($post_id) {
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
            return;
        }

        $permalink = get_permalink($post_id);
        if ($permalink) {
            $this->delete_url_from_cache($permalink);
        }

        // Also refresh front page
        $this->delete_url_from_cache(home_url('/'));
    }
    
    /**
     * Clear specific cache when a taxonomy term is updated or created
     */
    public function clear_term_cache_on_update($term_id, $tt_id = 0, $taxonomy = '') {
        if (empty($taxonomy) && !empty($tt_id)) {
            $term = get_term($term_id);
            if ($term && !is_wp_error($term)) {
                $taxonomy = $term->taxonomy;
            }
        }
        if (!empty($taxonomy)) {
            $term_link = get_term_link($term_id, $taxonomy);
            if (!is_wp_error($term_link)) {
                $this->delete_url_from_cache($term_link);
            }
        }
        // Invalidate home page on term changes
        $this->delete_url_from_cache(home_url('/'));
    }

    /**
     * Clean term cache hook handler
     */
    public function clear_term_cache_on_clean($ids, $taxonomy) {
        if (is_array($ids)) {
            foreach ($ids as $term_id) {
                $this->clear_term_cache_on_update($term_id, 0, $taxonomy);
            }
        } elseif (is_numeric($ids)) {
            $this->clear_term_cache_on_update($ids, 0, $taxonomy);
        }
    }

    /**
     * Manual purge method for a single URL or path
     * 
     * @param string $raw_url URL, path, or slug
     * @param string $target_lang Specific language or empty for all
     * @return array
     */
    public function purge_url_cache($raw_url, $target_lang = '') {
        $raw_url = trim($raw_url);
        if (empty($raw_url)) {
            return array('success' => false, 'deleted_files' => 0, 'url' => '', 'lang_label' => '');
        }

        $site_url = rtrim(home_url(), '/');
        
        // Normalize: if path only like /about-us or about-us, convert to absolute
        if (strpos($raw_url, 'http') !== 0) {
            $clean_path = '/' . ltrim($raw_url, '/');
            $full_url = $site_url . $clean_path;
        } else {
            $full_url = $raw_url;
        }

        // Strip language prefix if user pasted a translated URL (e.g., https://site.com/es/about-us/)
        $parsed = wp_parse_url($full_url);
        $path = isset($parsed['path']) ? $parsed['path'] : '/';
        
        if (preg_match('#^/([a-z]{2,3}(-[a-zA-Z]{2,4})?)(/|$)#i', $path, $matches)) {
            $detected_prefix = $matches[1];
            $path = preg_replace('#^/' . preg_quote($detected_prefix, '#') . '(/|$)#i', '/', $path);
            if (empty($target_lang)) {
                $target_lang = $detected_prefix;
            }
        }

        $base_clean_url = $site_url . $path;
        $deleted_count = $this->delete_url_from_cache($base_clean_url, $target_lang);

        $lang_label = empty($target_lang) ? __('All Languages', 'wgrank-multilingual') : strtoupper($target_lang);

        return array(
            'success'       => true,
            'deleted_files' => $deleted_count,
            'url'           => $base_clean_url,
            'lang_label'    => $lang_label,
        );
    }
    
    /**
     * Helper to delete all (or specific) language cache entries for a specific base URL
     * 
     * @param string $base_url Clean base URL (without language prefix)
     * @param string $target_lang Specific language or empty for all
     * @return int Number of deleted cache files
     */
    public function delete_url_from_cache($base_url, $target_lang = '') {
        global $wpdb;
        $table = $wpdb->prefix . 'wgrank_cache';
        
        $base_url_clean = rtrim($base_url, '/');
        $site_url = rtrim(home_url(), '/');
        $path = str_replace($site_url, '', $base_url_clean); // e.g., /about-us
        
        if (empty($path)) $path = '/';

        // Determine which languages to delete
        if (!empty($target_lang)) {
            $languages = array(strtolower($target_lang));
        } else {
            $settings_table = $wpdb->prefix . 'wgrank_settings';
            $langs_json = $wpdb->get_var($wpdb->prepare(
                "SELECT setting_value FROM $settings_table WHERE setting_key = %s",
                'enabled_languages'
            ));
            $languages = $langs_json ? json_decode($langs_json, true) : array();
            if (!is_array($languages) || empty($languages)) {
                $languages = array('hi', 'es', 'fr', 'de', 'ar', 'pt', 'it', 'ru', 'zh-CN', 'ja', 'ko', 'bn', 'kn', 'pa');
            }
        }

        $deleted_files_count = 0;
        $cache_dir = WGRANK_Helper::get_cache_dir();
        
        foreach ($languages as $lang) {
            $translated_url_no_slash = $site_url . '/' . $lang . ($path === '/' ? '' : $path);
            $translated_url_slash = $translated_url_no_slash . '/';
            
            // Delete from Database
            $wpdb->query($wpdb->prepare(
                "DELETE FROM $table WHERE url = %s OR url = %s",
                $translated_url_no_slash,
                $translated_url_slash
            ));
            
            // Delete from Filesystem
            $lang_dir = $cache_dir . $lang . '/';
            $rel_path = trim($path, '/');
            
            if (empty($rel_path)) {
                // Root / Homepage
                $home_files = array(
                    $lang_dir . 'index.html.gz',
                    $lang_dir . 'index.html',
                );
                foreach ($home_files as $hf) {
                    if (file_exists($hf)) {
                        @unlink($hf);
                        $deleted_files_count++;
                    }
                }
            } else {
                $files_to_delete = array(
                    $lang_dir . $rel_path . '/index.html.gz',
                    $lang_dir . $rel_path . '.html.gz',
                    $lang_dir . $rel_path . '/index.html',
                    $lang_dir . $rel_path . '.html',
                );
                
                foreach ($files_to_delete as $file) {
                    if (file_exists($file)) {
                        @unlink($file);
                        $deleted_files_count++;
                    }
                }
                
                // Attempt to clean up empty directory
                $sub_dir = $lang_dir . $rel_path;
                if (is_dir($sub_dir)) {
                    @rmdir($sub_dir);
                }
            }
        }
        
        WGRANK_Helper::log("Cache: Automatically invalidated cache for: " . $base_url . " (" . $deleted_files_count . " files removed)");
        return $deleted_files_count;
    }

    /**
     * Initialize AJAX hooks for cache management
     */
    public static function init_hooks() {
        add_action('wp_ajax_wgrank_purge_url_cache', array(__CLASS__, 'ajax_purge_url_cache'));
    }

    /**
     * Handle AJAX manual URL purge request
     */
    public static function ajax_purge_url_cache() {
        check_ajax_referer('wgrank-admin-nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'wgrank-multilingual')));
        }

        $raw_url = isset($_POST['url']) ? sanitize_text_field(wp_unslash($_POST['url'])) : '';
        $target_lang = isset($_POST['lang']) ? sanitize_text_field(wp_unslash($_POST['lang'])) : '';

        if (empty($raw_url)) {
            wp_send_json_error(array('message' => __('Please enter a valid URL or path to clear cache.', 'wgrank-multilingual')));
        }

        $instance = new self();
        $result = $instance->purge_url_cache($raw_url, $target_lang);

        if ($result['success']) {
            $purge_msg = sprintf(
                /* translators: 1: URL, 2: language label, 3: deleted files */
                __('Cleared cache for "%1$s" in %2$s (%3$d file(s) removed).', 'wgrank-multilingual'),
                $result['url'],
                $result['lang_label'],
                intval($result['deleted_files'])
            );

            wp_send_json_success(array(
                'title'         => __('Cache successfully purged', 'wgrank-multilingual'),
                'message'       => $purge_msg,
                'url'           => $result['url'],
                'lang_label'    => $result['lang_label'],
                'deleted_files' => intval($result['deleted_files']),
            ));
        } else {
            wp_send_json_error(array('message' => __('Could not clear cache for the specified URL.', 'wgrank-multilingual')));
        }
    }
}
