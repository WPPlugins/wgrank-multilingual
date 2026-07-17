<?php
// phpcs:disable WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.AlternativeFunctions.file_system_operations_is_writable, WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.NonceVerification.Missing, Squiz.PHP.DiscouragedFunctions.Discouraged, Internal.LineEndings.Mixed, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.WP.EnqueuedResourceParameters.MissingVersion
/**
 * WGR Debug Class
 * Provides debugging tools and log viewer
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class WGRANK_Debug {
    
    /**
     * Render debug page
     */
    public function render() {
        // Handle log clearing
        if (isset($_POST['wgrank_clear_logs']) && check_admin_referer('wgrank_debug_nonce')) {
            $this->clear_logs();
        }
        
        $log_content = $this->get_log_content();
        $query_vars = $this->get_current_query_vars();
        $settings = $this->get_debug_settings();
        
        ?>
        <div class="wrap wgrank-debug">
            <?php WGRANK_Helper::render_header('Debug', 'wgrank-debug'); ?>
            
            <div class="wgrank-content" style="margin-top: 20px;">
                
                <!-- Current State -->
                <div class="card" style="margin-bottom: 20px;">
                    <h2>Current WordPress State</h2>
                    <table class="form-table">
                        <tr>
                            <th>Show on Front</th>
                            <td><code><?php echo esc_html($settings['show_on_front']); ?></code></td>
                        </tr>
                        <tr>
                            <th>Front Page ID</th>
                            <td><code><?php echo esc_html($settings['page_on_front']); ?></code></td>
                        </tr>
                        <tr>
                            <th>Blog Page ID</th>
                            <td><code><?php echo esc_html($settings['page_for_posts']); ?></code></td>
                        </tr>
                        <tr>
                            <th>Enabled Languages</th>
                            <td><code><?php echo esc_html($settings['enabled_languages']); ?></code></td>
                        </tr>
                        <tr>
                            <th>Current URL</th>
                            <td><code><?php echo esc_html(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI']))); ?></code></td>
                        </tr>
                    </table>
                </div>
                
                <!-- Query Vars -->
                <div class="card" style="margin-bottom: 20px;">
                    <h2>Current Query Vars</h2>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th>Variable</th>
                                <th>Value</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($query_vars as $key => $value): ?>
                                <tr>
                                    <td><strong><?php echo esc_html($key); ?></strong></td>
                                    <td><code><?php echo esc_html($value ? $value : '(empty)'); ?></code></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Debug Logs -->
                <div class="card">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                        <h2 style="margin: 0;">Debug Logs</h2>
                        <form method="post" action="" style="margin: 0;">
                            <?php wp_nonce_field('wgrank_debug_nonce'); ?>
                            <input type="submit" name="wgrank_clear_logs" class="button" value="Clear Logs">
                        </form>
                    </div>
                    
                    <?php if ($log_content): ?>
                        <div style="background: #f5f5f5; padding: 15px; border-radius: 4px; max-height: 600px; overflow-y: auto; font-family: monospace; font-size: 12px; line-height: 1.6;">
                            <?php echo nl2br(esc_html($log_content)); ?>
                        </div>
                    <?php else: ?>
                        <p>No logs found. Visit <a href="<?php echo esc_url(home_url('/ar/')); ?>" target="_blank">/ar/</a> to generate logs.</p>
                    <?php endif; ?>
                </div>
                
            </div>
        </div>
        <?php
    }
    
    /**
     * Get log file content
     */
    private function get_log_content() {
        $log_file = WGRANK_Helper::get_log_file();
        
        if (!file_exists($log_file)) {
            return '';
        }
        
        // Get last 500 lines
        $lines = file($log_file);
        $lines = array_slice($lines, -500);
        return implode('', $lines);
    }
    
    /**
     * Get current query vars
     */
    private function get_current_query_vars() {
        global $wp_query;
        
        return array(
            'wgrank_lang' => get_query_var('wgrank_lang'),
            'wgrank_path' => get_query_var('wgrank_path'),
            'pagename' => get_query_var('pagename'),
            'page_id' => get_query_var('page_id'),
            'is_home' => $wp_query->is_home ? 'true' : 'false',
            'is_front_page' => $wp_query->is_front_page ? 'true' : 'false',
            'is_page' => $wp_query->is_page ? 'true' : 'false',
            'is_single' => $wp_query->is_single ? 'true' : 'false',
        );
    }
    
    /**
     * Get debug settings
     */
    private function get_debug_settings() {
        global $wpdb;
        $table = $wpdb->prefix . 'wgrank_settings';
        
        $enabled_langs = $wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM $table WHERE setting_key = %s",
            'enabled_languages'
        ));
        
        $langs = json_decode($enabled_langs, true);
        $langs_str = is_array($langs) ? implode(', ', $langs) : 'None';
        
        return array(
            'show_on_front' => get_option('show_on_front'),
            'page_on_front' => get_option('page_on_front'),
            'page_for_posts' => get_option('page_for_posts'),
            'enabled_languages' => $langs_str
        );
    }
    
    /**
     * Clear logs
     */
    private function clear_logs() {
        // Read log file if it exists
        $log_file = WGRANK_Helper::get_log_file();
        
        if (file_exists($log_file)) {
            file_put_contents($log_file, '');
            ?>
            <div class="notice notice-success"><p>Logs cleared successfully!</p></div>
            <?php
        }
    }
}
