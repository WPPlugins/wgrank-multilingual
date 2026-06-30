<?php
// phpcs:disable WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.AlternativeFunctions.file_system_operations_is_writable, WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.NonceVerification.Missing, Squiz.PHP.DiscouragedFunctions.Discouraged, Internal.LineEndings.Mixed, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.WP.EnqueuedResourceParameters.MissingVersion
/**
 * WGR Dashboard Class
 * Displays enabled languages with flags and links
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class WGRANK_Dashboard {
    
    /**
     * Render dashboard page
     */
    public function render() {
        $enabled_languages = $this->get_enabled_languages();
        $site_url = home_url();
        
        // Get statistics
        global $wpdb;
        $cache_count = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}wgrank_cache"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.SchemaChange
        $total_languages = count($enabled_languages);
        
        ?>
        <div class="wrap wgrank-dashboard">
            <?php WGRANK_Helper::render_header('WGRank', 'wgrank-multilingual'); ?>
            
            <div class="wgrank-content">
                <!-- Statistics Cards -->
                <div class="wgrank-stats-grid">
                    <div class="wgrank-stat-box wgrank-stat-primary">
                        <div class="wgrank-stat-icon">
                            <span class="dashicons dashicons-translation"></span>
                        </div>
                        <div class="wgrank-stat-details">
                            <h3><?php echo esc_html($total_languages); ?></h3>
                            <p>Active Languages</p>
                        </div>
                    </div>
                    
                    <div class="wgrank-stat-box wgrank-stat-success">
                        <div class="wgrank-stat-icon">
                            <span class="dashicons dashicons-database"></span>
                        </div>
                        <div class="wgrank-stat-details">
                            <h3><?php echo esc_html($cache_count); ?></h3>
                            <p>Cached Pages</p>
                        </div>
                    </div>
                    
                    <div class="wgrank-stat-box wgrank-stat-warning">
                        <div class="wgrank-stat-icon">
                            <span class="dashicons dashicons-chart-line"></span>
                        </div>
                        <div class="wgrank-stat-details">
                            <h3>v<?php echo esc_attr(WGRANK_VERSION); ?></h3>
                            <p>Plugin Version</p>
                        </div>
                    </div>
                </div>
                
                <?php if (empty($enabled_languages)): ?>
                    <div class="wgrank-empty-state">
                        <div class="wgrank-empty-icon">
                            <span class="dashicons dashicons-admin-settings"></span>
                        </div>
                        <h2>No Languages Enabled Yet</h2>
                        <p>Get started by enabling languages for your website translation.</p>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=wgrank-settings')); ?>" class="button button-primary button-hero">
                            <span class="dashicons dashicons-admin-settings"></span> Go to Settings
                        </a>
                    </div>
                <?php else: ?>
                    <div class="wgrank-section">
                        <div class="wgrank-section-header">
                            <h2>
                                <span class="dashicons dashicons-translation"></span>
                                Enabled Languages
                            </h2>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=wgrank-settings')); ?>" class="button">
                                <span class="dashicons dashicons-admin-generic"></span> Manage Languages
                            </a>
                        </div>
                        
                        <div class="wgrank-language-grid">
                            <?php foreach ($enabled_languages as $lang_code): ?>
                                <?php
                                $lang_name = $this->get_language_name($lang_code);
                                $lang_url = trailingslashit($site_url) . $lang_code . '/';
                                $flag_path = WGRANK_PLUGIN_DIR . 'flags/' . $lang_code . '.svg';
                                ?>
                                <div class="wgrank-language-card">
                                    <div class="wgrank-card-header">
                                        <div class="wgrank-flag">
                                            <?php if (file_exists($flag_path)): ?>
                                                <img src="<?php echo esc_url(WGRANK_PLUGIN_URL); ?>flags/<?php echo esc_attr($lang_code); ?>.svg" alt="<?php echo esc_attr($lang_name); ?>">
                                            <?php endif; ?>
                                        </div>
                                        <h3><?php echo esc_html($lang_name); ?></h3>
                                    </div>
                                    <div class="wgrank-card-body">
                                        <div class="wgrank-url-display">
                                            <span class="dashicons dashicons-admin-links"></span>
                                            <code><?php echo esc_url($lang_url); ?></code>
                                        </div>
                                    </div>
                                    <div class="wgrank-card-footer">
                                        <a href="<?php echo esc_url($lang_url); ?>" target="_blank" class="wgrank-btn-visit">
                                            <span class="dashicons dashicons-external"></span> Visit Site
                                        </a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
    
    /**
     * Get enabled languages from settings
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
     * Get language name from code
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
}






