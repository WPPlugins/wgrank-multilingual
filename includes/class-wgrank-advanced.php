<?php
// phpcs:disable WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.AlternativeFunctions.file_system_operations_is_writable, WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.NonceVerification.Missing, Squiz.PHP.DiscouragedFunctions.Discouraged, Internal.LineEndings.Mixed, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.WP.EnqueuedResourceParameters.MissingVersion
/**
 * WGR Advanced Class
 * Handles advanced cleanup operations
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class WGRANK_Advanced {
    
    /**
     * Render advanced page
     */
    /**
     * Render advanced page
     */
    public function render() {
        // Handle cleanup actions
        if (isset($_POST['wgrank_clear_cache']) && check_admin_referer('wgrank_advanced_nonce')) {
            $this->clear_cache();
        }
        
        if (isset($_POST['wgrank_remove_sitemap']) && check_admin_referer('wgrank_advanced_nonce')) {
            $this->remove_sitemaps();
        }
        
        if (isset($_POST['wgrank_remove_htaccess']) && check_admin_referer('wgrank_advanced_nonce')) {
            $this->remove_htaccess_rules();
        }
        
        // Handle debug settings
        if (isset($_POST['wgrank_save_debug']) && check_admin_referer('wgrank_advanced_nonce')) {
            update_option('wgrank_debug_mode', isset($_POST['wgrank_debug_mode']) ? '1' : '0'); // phpcs:ignore WordPress.Security
            echo '<div class="notice notice-success"><p>' . esc_html__('Debug settings saved!', 'wgrank-multilingual') . '</p></div>';
        }

        // Handle clear log
        if (isset($_POST['wgrank_clear_log']) && check_admin_referer('wgrank_advanced_nonce')) {
            $log_file = WGRANK_Helper::get_log_file();
            if (file_exists($log_file)) {
                file_put_contents($log_file, '');
                echo '<div class="notice notice-success"><p>' . esc_html__('Debug log cleared!', 'wgrank-multilingual') . '</p></div>';
            }
        }
        
        ?>
        <div class="wrap wgrank-advanced">
            <?php WGRANK_Helper::render_header(__('Advanced', 'wgrank-multilingual'), 'wgrank-advanced'); ?>
            
            <div class="wgrank-content" style="margin-top: 20px;">
                <div class="wgrank-debug-section wgrank-option-card" style="margin-bottom: 20px; padding: 20px; background: #fff; border: 1px solid #ccd0d4; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
                    <h2><?php esc_html_e('Debug Logging', 'wgrank-multilingual'); ?></h2>
                    <form method="post" action="">
                        <?php wp_nonce_field('wgrank_advanced_nonce'); ?>
                        <p>
                            <label>
                                <input type="checkbox" name="wgrank_debug_mode" value="1" <?php checked(get_option('wgrank_debug_mode'), '1'); ?>>
                                <?php 
                                /* translators: 1: opening strong tag, 2: closing strong tag */
                                echo sprintf(esc_html__('%1$sEnable Debug Logging%2$s - Writes activity logs to a text file for troubleshooting.', 'wgrank-multilingual'), '<strong>', '</strong>'); ?>
                            </label>
                        </p>
                        <p><input type="submit" name="wgrank_save_debug" class="button button-primary" value="<?php esc_attr_e('Save Debug Settings', 'wgrank-multilingual'); ?>"></p>
                    </form>
                    
                    <?php if (get_option('wgrank_debug_mode') === '1'): ?>
                        <hr style="margin: 20px 0;">
                        <h3><?php esc_html_e('Debug Log Viewer', 'wgrank-multilingual'); ?></h3>
                        <textarea style="width:100%; height:300px; font-family:monospace; background:#f0f0f1; padding:10px;" readonly><?php 
                            $log_file = WGRANK_Helper::get_log_file();
                            if (file_exists($log_file)) {
                                echo esc_textarea(file_get_contents($log_file));
                            } else {
                                esc_html_e('Log file is empty or does not exist.', 'wgrank-multilingual');
                            }
                        ?></textarea>
                        <form method="post" action="" style="margin-top:10px;">
                             <?php wp_nonce_field('wgrank_advanced_nonce'); ?>
                             <p class="description"><?php esc_html_e('Writes activity logs to a text file for troubleshooting.', 'wgrank-multilingual'); ?></p>
                             <a href="<?php echo esc_url(WGRANK_Helper::get_log_url()); ?>" target="_blank" class="button button-secondary"><?php esc_html_e('Open Raw File', 'wgrank-multilingual'); ?></a>
                             <input type="submit" name="wgrank_clear_log" class="button button-secondary" value="<?php esc_attr_e('Clear Log File', 'wgrank-multilingual'); ?>">
                        </form>
                    <?php endif; ?>
                </div>

                <p><?php 
                    /* translators: 1: opening strong tag, 2: closing strong tag */
                    echo sprintf(esc_html__('Use these options to clean up plugin data. %1$sWarning:%2$s These actions cannot be undone.', 'wgrank-multilingual'), '<strong>', '</strong>'); 
                ?></p>
                
                <div class="wgrank-advanced-options">
                    <div class="wgrank-option-card">
                        <h2><?php esc_html_e('Clear Cache', 'wgrank-multilingual'); ?></h2>
                        <p><?php esc_html_e('Remove all cached translated pages from the database.', 'wgrank-multilingual'); ?></p>
                        <form method="post" action="" onsubmit="return confirm('<?php esc_attr_e('Are you sure you want to clear all cache?', 'wgrank-multilingual'); ?>');">
                            <?php wp_nonce_field('wgrank_advanced_nonce'); ?>
                            <input type="submit" name="wgrank_clear_cache" class="button button-secondary" value="<?php esc_attr_e('Clear Cache', 'wgrank-multilingual'); ?>">
                        </form>
                    </div>
                    
                    <div class="wgrank-option-card">
                        <h2><?php esc_html_e('Remove Sitemaps', 'wgrank-multilingual'); ?></h2>
                        <p><?php esc_html_e('Delete all generated sitemap files.', 'wgrank-multilingual'); ?></p>
                        <form method="post" action="" onsubmit="return confirm('<?php esc_attr_e('Are you sure you want to remove all sitemaps?', 'wgrank-multilingual'); ?>');">
                            <?php wp_nonce_field('wgrank_advanced_nonce'); ?>
                            <input type="submit" name="wgrank_remove_sitemap" class="button button-secondary" value="<?php esc_attr_e('Remove Sitemaps', 'wgrank-multilingual'); ?>">
                        </form>
                    </div>
                    
                    <div class="wgrank-option-card">
                        <h2><?php esc_html_e('Remove .htaccess Rules', 'wgrank-multilingual'); ?></h2>
                        <p><?php esc_html_e('Remove WGRank rewrite rules from .htaccess file.', 'wgrank-multilingual'); ?></p>
                        <form method="post" action="" onsubmit="return confirm('<?php esc_attr_e('Are you sure you want to remove .htaccess rules?', 'wgrank-multilingual'); ?>');">
                            <?php wp_nonce_field('wgrank_advanced_nonce'); ?>
                            <input type="submit" name="wgrank_remove_htaccess" class="button button-secondary" value="<?php esc_attr_e('Remove .htaccess Rules', 'wgrank-multilingual'); ?>">
                        </form>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Clear cache
     */
    private function clear_cache() {
        global $wpdb;
        $table = $wpdb->prefix . 'wgrank_cache';
        
        $wpdb->query("TRUNCATE TABLE $table"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.SchemaChange
        
        echo '<div class="notice notice-success"><p>' . esc_html__('Cache cleared successfully!', 'wgrank-multilingual') . '</p></div>';
    }
    
    /**
     * Remove sitemaps
     */
    private function remove_sitemaps() {
        $upload_dir = wp_upload_dir();
        $sitemap_dir = $upload_dir['basedir'] . '/wgrank-sitemaps/';
        
        if (file_exists($sitemap_dir)) {
            $files = glob($sitemap_dir . '*.xml');
            foreach ($files as $file) {
                wp_delete_file($file);
            }
        }
        
        echo '<div class="notice notice-success"><p>' . esc_html__('Sitemaps removed successfully!', 'wgrank-multilingual') . '</p></div>';
    }
    
    /**
     * Remove .htaccess rules
     */
    private function remove_htaccess_rules() {
        $htaccess_file = ABSPATH . '.htaccess';
        
        if (file_exists($htaccess_file)) {
            $htaccess_content = file_get_contents($htaccess_file);
            
            // Remove WGR rules
            $htaccess_content = preg_replace(
                '/# BEGIN WGRank.*?# END WGRank\n?/s',
                '',
                $htaccess_content
            );
            
            file_put_contents($htaccess_file, $htaccess_content); // phpcs:ignore PluginCheck.CodeAnalysis.WriteFile.ABSPATHDetected
        }
        
        flush_rewrite_rules();
        
        echo '<div class="notice notice-success"><p>' . esc_html__('.htaccess rules removed successfully!', 'wgrank-multilingual') . '</p></div>';
    }
}






