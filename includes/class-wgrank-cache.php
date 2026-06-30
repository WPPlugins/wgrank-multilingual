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
        // Handle cache clearing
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
        
        ?>
        <div class="wrap wgrank-cache">
            <?php WGRANK_Helper::render_header('Translations', 'wgrank-cache'); ?>
            
            <div class="wgrank-content" style="margin-top: 20px;">
                <div class="wgrank-cache-stats">
                    <div class="wgrank-stat-card">
                        <h3>Total Translated Pages</h3>
                        <p class="wgrank-stat-number"><?php echo esc_html($stats['total'] ? $stats['total'] : 0); ?></p>
                    </div>
                    <div class="wgrank-stat-card">
                        <h3>Storage Size</h3>
                        <p class="wgrank-stat-number"><?php echo esc_html($stats['size']); ?></p>
                    </div>
                </div>
                
                <form method="post" action="" onsubmit="return confirm('Are you sure you want to clear all translated pages?');">
                    <?php wp_nonce_field('wgrank_cache_nonce'); ?>
                    <p>
                        <input type="submit" name="wgrank_clear_cache" class="button button-secondary" value="Clear Translated Pages">
                    </p>
                </form>
                
                <?php if (!empty($cache_entries)): ?>
                    <h2>Translated Pages</h2>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th>URL</th>
                                <th>Language</th>
                                <th>Created</th>
                                <th>Actions</th>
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
                                        <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=wgrank-cache&action=delete&id=' . $entry->id), 'wgrank_delete_cache')); ?>" class="button button-small" onclick="return confirm('Delete this cache entry?');">Delete</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p>No cached pages found.</p>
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
     * Initialize JavaScript caching hooks
     */
    public static function init_js_caching() {
        $instance = new self();

        
        // Hooks for Cache Invalidation on Post/Term Update
        add_action('save_post', array($instance, 'clear_specific_cache_on_update'), 10, 3);
        add_action('edited_term', array($instance, 'clear_term_cache_on_update'), 10, 3);
    }
    

    
    /**
     * Clear specific cache when a post, page, or product is updated
     */
    public function clear_specific_cache_on_update($post_id, $post, $update) {
        // Only clear on update, and ignore auto-drafts or revisions
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id) || $post->post_status !== 'publish') {
            return;
        }
        
        $permalink = get_permalink($post_id);
        if (!$permalink) return;
        
        $this->delete_url_from_cache($permalink);
    }
    
    /**
     * Clear specific cache when a term (category, tag) is updated
     */
    public function clear_term_cache_on_update($term_id, $tt_id, $taxonomy) {
        $term_link = get_term_link($term_id, $taxonomy);
        if (!is_wp_error($term_link)) {
            $this->delete_url_from_cache($term_link);
        }
    }
    
    /**
     * Helper to delete all language cache entries for a specific base URL
     */
    private function delete_url_from_cache($base_url) {
        global $wpdb;
        $table = $wpdb->prefix . 'wgrank_cache';
        
        // Remove trailing slash for consistent matching
        $base_url_clean = rtrim($base_url, '/');
        
        // Get all enabled languages to construct the possible URLs
        $settings_table = $wpdb->prefix . 'wgrank_settings';
        $langs_json = $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM $settings_table WHERE setting_key = %s",
            'enabled_languages'
        ));
        
        if (!$langs_json) return;
        $enabled_languages = json_decode($langs_json, true);
        if (!is_array($enabled_languages)) return;
        
        $site_url = rtrim(home_url(), '/');
        $path = str_replace($site_url, '', $base_url_clean); // e.g., /about-us
        
        if (empty($path)) $path = '/';
        
        foreach ($enabled_languages as $lang) {
            // Construct translated URL format (e.g., https://site.com/es/about-us or https://site.com/es/about-us/)
            $translated_url_no_slash = $site_url . '/' . $lang . ($path === '/' ? '' : $path);
            $translated_url_slash = $translated_url_no_slash . '/';
            
            // Delete from Database
            $wpdb->query($wpdb->prepare(
                "DELETE FROM $table WHERE url = %s OR url = %s",
                $translated_url_no_slash,
                $translated_url_slash
            ));
            
            // Delete from Filesystem
            $cache_dir = WGRANK_Helper::get_cache_dir();
            $lang_dir = $cache_dir . $lang . '/';
            
            $rel_path = ltrim($path, '/');
            if (empty($rel_path)) {
                $file_path = $lang_dir . 'index.html.gz';
                if (file_exists($file_path)) unlink($file_path);
            } else {
                $file_path1 = $lang_dir . $rel_path . 'index.html.gz';
                $file_path2 = $lang_dir . rtrim($rel_path, '/') . '/index.html.gz';
                $file_path3 = $lang_dir . $rel_path . '.html.gz';
                $file_path4 = $lang_dir . rtrim($rel_path, '/') . '.html.gz';
                
                // Attempt to delete all possible variations
                if (file_exists($file_path1)) unlink($file_path1);
                if (file_exists($file_path2)) unlink($file_path2);
                if (file_exists($file_path3)) unlink($file_path3);
                if (file_exists($file_path4)) unlink($file_path4);
                
                // Avoid logging all deletions for performance unless debugging
            }
        }
        
        WGRANK_Helper::log("Cache: Automatically invalidated cache for updated content: " . $base_url);
    }
}
