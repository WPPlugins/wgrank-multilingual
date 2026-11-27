<?php
// phpcs:disable WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.AlternativeFunctions.file_system_operations_is_writable, WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.NonceVerification.Missing, Squiz.PHP.DiscouragedFunctions.Discouraged, Internal.LineEndings.Mixed, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.WP.EnqueuedResourceParameters.MissingVersion
/**
 * WGR Settings Class
 * Handles language settings and configuration
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class WGRANK_Settings {
    
    /**
     * Render settings page
     */
    public function google_services_callback() {
        $val = get_option('wgrank_enable_google_services', 0);
        ?>
        <input type="checkbox" name="wgrank_enable_google_services" value="1" <?php checked(1, $val); ?>> 
        <p class="description"><?php esc_html_e('Enable Google Fonts and Google Translate widgets on frontend (Required for visual translation but sends external requests to Google. Disabled by default for privacy compliance).', 'wgrank-multilingual'); ?></p>
        <?php
    }

    public function render() {
        // DEBUG .htaccess
        $htaccess_path = ABSPATH . '.htaccess';
        // $is_writable = is_writable($htaccess_path) ? 'YES' : 'NO';
        // echo '<div class="notice notice-info"><p>DEBUG HTACCESS: Path: ' . esc_html($htaccess_path) . ' | Writable: ' . $is_writable . '</p></div>';

        // Handle form submission
        if (isset($_POST['wgrank_save_settings']) && check_admin_referer('wgrank_settings_nonce')) {
            $this->save_settings();
        }
        
        $settings = $this->get_settings();
        $all_languages = $this->get_all_languages();
        
        ?>
        <div class="wrap wgrank-settings">
            <?php WGRANK_Helper::render_header(__('Settings', 'wgrank-multilingual'), 'wgrank-settings'); ?>
            
            <div class="wgrank-content" style="margin-top: 20px;">
                <form method="post" action="" id="wgrank-settings-form">
                    <?php wp_nonce_field('wgrank_settings_nonce'); ?>
                    
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('Source Language', 'wgrank-multilingual'); ?></th>
                            <td>
                                <select name="source_language" class="regular-text">
                                    <?php foreach ($all_languages as $code => $name): ?>
                                        <option value="<?php echo esc_attr($code); ?>" <?php selected($settings['source_language'], $code); ?>>
                                            <?php echo esc_html($name); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description"><?php esc_html_e('Select the original language of your website content.', 'wgrank-multilingual'); ?></p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row"><?php esc_html_e('Lang Href', 'wgrank-multilingual'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="lang_href" value="1" <?php checked($settings['lang_href'], '1'); ?>>
                                    <?php esc_html_e('Enable hreflang tags', 'wgrank-multilingual'); ?>
                                </label>
                                <p class="description"><?php esc_html_e('Add hreflang tags to help search engines understand language versions.', 'wgrank-multilingual'); ?></p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row"><?php esc_html_e('Canonical Tag', 'wgrank-multilingual'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="canonical_tag" value="1" <?php checked($settings['canonical_tag'], '1'); ?>>
                                    <?php esc_html_e('Enable canonical tags', 'wgrank-multilingual'); ?>
                                </label>
                                <p class="description"><?php esc_html_e('Add canonical tags for translated pages.', 'wgrank-multilingual'); ?></p>
                            </td>
                        </tr>
                    </table>

                    </table>

                    <h2><?php esc_html_e('Language Switcher Settings', 'wgrank-multilingual'); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('Enable Switcher', 'wgrank-multilingual'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="switcher_enabled" value="1" <?php checked($settings['switcher_enabled'], '1'); ?>>
                                    <?php esc_html_e('Enable worldwide language switcher', 'wgrank-multilingual'); ?>
                                </label>
                                <p class="description"><?php esc_html_e('Globally enable/disable the language switcher features.', 'wgrank-multilingual'); ?></p>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><?php esc_html_e('Display Style', 'wgrank-multilingual'); ?></th>
                            <td>
                                <select name="switcher_style" class="regular-text">
                                    <option value="flag_text" <?php selected($settings['switcher_style'], 'flag_text'); ?>><?php esc_html_e('Flag + Language Name', 'wgrank-multilingual'); ?></option>
                                    <option value="flag_only" <?php selected($settings['switcher_style'], 'flag_only'); ?>><?php esc_html_e('Flag Only', 'wgrank-multilingual'); ?></option>
                                    <option value="text_only" <?php selected($settings['switcher_style'], 'text_only'); ?>><?php esc_html_e('Language Name Only', 'wgrank-multilingual'); ?></option>
                                </select>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><?php esc_html_e('Floating Button', 'wgrank-multilingual'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="switcher_floating" value="1" <?php checked($settings['switcher_floating'], '1'); ?>>
                                    <?php esc_html_e('Show floating button in corner', 'wgrank-multilingual'); ?>
                                </label>
                                <p class="description"><?php esc_html_e('Displays a fixed-position switcher that stays visible while scrolling.', 'wgrank-multilingual'); ?></p>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><?php esc_html_e('Floating Position', 'wgrank-multilingual'); ?></th>
                            <td>
                                <select name="switcher_floating_position" class="regular-text">
                                    <option value="bottom-right" <?php selected($settings['switcher_floating_position'], 'bottom-right'); ?>><?php esc_html_e('Bottom Right', 'wgrank-multilingual'); ?></option>
                                    <option value="bottom-left" <?php selected($settings['switcher_floating_position'], 'bottom-left'); ?>><?php esc_html_e('Bottom Left', 'wgrank-multilingual'); ?></option>
                                    <option value="top-right" <?php selected($settings['switcher_floating_position'], 'top-right'); ?>><?php esc_html_e('Top Right', 'wgrank-multilingual'); ?></option>
                                    <option value="top-left" <?php selected($settings['switcher_floating_position'], 'top-left'); ?>><?php esc_html_e('Top Left', 'wgrank-multilingual'); ?></option>
                                </select>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><?php esc_html_e('Menu Integration', 'wgrank-multilingual'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="switcher_menu" value="1" <?php checked($settings['switcher_menu'], '1'); ?>>
                                    <?php esc_html_e('Add to primary navigation menu', 'wgrank-multilingual'); ?>
                                </label>
                                <p class="description"><?php esc_html_e("Automatically append the switcher to your site's main navigation menus.", 'wgrank-multilingual'); ?></p>
                            </td>
                        </tr>
                    </table>
                    
                    <h2><?php esc_html_e('Exclusion Settings', 'wgrank-multilingual'); ?></h2>
                    <table class="form-table wgrank-form-table">
                        <tr>
                            <th scope="row"><label><?php esc_html_e('Excluded Words', 'wgrank-multilingual'); ?></label></th>
                            <td>
                                <?php $excluded_words = isset($settings['excluded_words']) ? $settings['excluded_words'] : ''; ?>
                                <textarea name="excluded_words" class="large-text" rows="3" placeholder="<?php esc_attr_e('BrandName, John Doe, New York', 'wgrank-multilingual'); ?>"><?php echo esc_textarea($excluded_words); ?></textarea>
                                <p class="description"><?php esc_html_e('Enter a comma-separated list of exact words or phrases you do not want to be translated.', 'wgrank-multilingual'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label><?php esc_html_e('Excluded HTML Tags / CSS Classes', 'wgrank-multilingual'); ?></label></th>
                            <td>
                                <?php $excluded_selectors = isset($settings['excluded_selectors']) ? $settings['excluded_selectors'] : ''; ?>
                                <textarea name="excluded_selectors" class="large-text" rows="3" placeholder="<?php esc_attr_e('span.username, .location, strong, #user-profile', 'wgrank-multilingual'); ?>"><?php echo esc_textarea($excluded_selectors); ?></textarea>
                                <p class="description"><?php esc_html_e('Enter a comma-separated list of HTML tags (e.g. strong), CSS classes (e.g. .username), or IDs (e.g. #profile) to exclude them from translation.', 'wgrank-multilingual'); ?></p>
                            </td>
                        </tr>
                    </table>

                    <h2><?php esc_html_e('Enable/Disable Languages', 'wgrank-multilingual'); ?></h2>
                    
                    <div class="wgrank-language-controls">
                        <div class="wgrank-language-search">
                            <span class="dashicons dashicons-search"></span>
                            <input type="text" id="wgrank-lang-search" placeholder="<?php esc_attr_e('Search languages...', 'wgrank-multilingual'); ?>">
                        </div>
                        <div class="wgrank-language-actions">
                            <button type="button" class="button button-secondary" id="wgrank-select-all"><?php esc_html_e('Select All', 'wgrank-multilingual'); ?></button>
                            <button type="button" class="button button-secondary" id="wgrank-deselect-all"><?php esc_html_e('Deselect All', 'wgrank-multilingual'); ?></button>
                        </div>
                    </div>

                    <div class="wgrank-language-selector">
                        <?php foreach ($all_languages as $code => $name): ?>
                            <?php
                            // Skip if this is the source language
                            if ($code === $settings['source_language']) {
                                continue;
                            }
                            
                            $flag_path = WGRANK_PLUGIN_DIR . 'flags/' . $code . '.svg';
                            $is_enabled = is_array($settings['enabled_languages']) && in_array($code, $settings['enabled_languages']);
                            ?>
                            <div class="wgrank-language-option" data-name="<?php echo esc_attr(strtolower($name)); ?>" data-code="<?php echo esc_attr($code); ?>">
                                <label>
                                    <input type="checkbox" name="enabled_languages[]" value="<?php echo esc_attr($code); ?>" <?php checked($is_enabled); ?>>
                                    <?php if (file_exists($flag_path)): ?>
                                        <img src="<?php echo esc_url(WGRANK_PLUGIN_URL); ?>flags/<?php echo esc_attr($code); ?>.svg" alt="<?php echo esc_attr($name); ?>" class="wgrank-flag-small">
                                    <?php endif; ?>
                                    <span><?php echo esc_html($name); ?></span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <p class="submit">
                        <!-- Hidden input to force save trigger even if button disabled by JS -->
                        <input type="hidden" name="wgrank_save_settings" value="1">
                        <input type="submit" class="button button-primary" value="<?php esc_attr_e('Save Settings', 'wgrank-multilingual'); ?>">
                    </p>
                </form>
            </div>
        </div>
        <?php
    }
    
    /**
     * Save settings
     */
    private function save_settings() {
        global $wpdb;
        $table = $wpdb->prefix . 'wgrank_settings';
        
        // Auto-fix table schema if needed
        $col_check = $wpdb->get_results("SHOW COLUMNS FROM $table LIKE 'setting_key'"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.SchemaChange
        if (empty($col_check)) {
            $wpdb->query("DROP TABLE IF EXISTS $table"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.SchemaChange
            $charset_collate = $wpdb->get_charset_collate();
            $sql = "CREATE TABLE $table (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                setting_key varchar(255) NOT NULL,
                setting_value longtext,
                PRIMARY KEY (id),
                UNIQUE KEY setting_key (setting_key)
            ) $charset_collate;";
            require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
            dbDelta($sql);
        }

        // Save source language
        $source_language = sanitize_text_field(wp_unslash($_POST['source_language'])); // phpcs:ignore WordPress.Security
        $wpdb->replace($table, array(
            'setting_key' => 'source_language',
            'setting_value' => $source_language
        ), array('%s', '%s'));
        
        // Save lang href
        $lang_href = isset($_POST['lang_href']) ? '1' : '0'; // phpcs:ignore WordPress.Security
        $wpdb->replace($table, array(
            'setting_key' => 'lang_href',
            'setting_value' => $lang_href
        ), array('%s', '%s'));
        
        // Save canonical tag
        $canonical_tag = isset($_POST['canonical_tag']) ? '1' : '0'; // phpcs:ignore WordPress.Security
        $wpdb->replace($table, array(
            'setting_key' => 'canonical_tag',
            'setting_value' => $canonical_tag
        ), array('%s', '%s'));

        // Save Switcher Settings
        $switcher_enabled = isset($_POST['switcher_enabled']) ? '1' : '0'; // phpcs:ignore WordPress.Security
        $wpdb->replace($table, array('setting_key' => 'switcher_enabled', 'setting_value' => $switcher_enabled), array('%s', '%s'));

        $switcher_style = sanitize_text_field(wp_unslash($_POST['switcher_style'])); // phpcs:ignore WordPress.Security
        $wpdb->replace($table, array('setting_key' => 'switcher_style', 'setting_value' => $switcher_style), array('%s', '%s'));

        $switcher_floating = isset($_POST['switcher_floating']) ? '1' : '0'; // phpcs:ignore WordPress.Security
        $wpdb->replace($table, array('setting_key' => 'switcher_floating', 'setting_value' => $switcher_floating), array('%s', '%s'));

        $switcher_floating_position = sanitize_text_field(wp_unslash($_POST['switcher_floating_position'])); // phpcs:ignore WordPress.Security
        $switcher_floating_position = sanitize_text_field(wp_unslash($_POST['switcher_floating_position']));
        $wpdb->replace($table, array('setting_key' => 'switcher_floating_position', 'setting_value' => $switcher_floating_position), array('%s', '%s'));

        $switcher_menu = isset($_POST['switcher_menu']) ? '1' : '0';
        $wpdb->replace($table, array('setting_key' => 'switcher_menu', 'setting_value' => $switcher_menu), array('%s', '%s'));

        // Save Excluded Words
        $excluded_words = isset($_POST['excluded_words']) ? sanitize_textarea_field(wp_unslash($_POST['excluded_words'])) : ''; // phpcs:ignore WordPress.Security
        $wpdb->replace($table, array('setting_key' => 'excluded_words', 'setting_value' => $excluded_words), array('%s', '%s'));

        // Save Excluded Selectors
        $excluded_selectors = isset($_POST['excluded_selectors']) ? sanitize_textarea_field(wp_unslash($_POST['excluded_selectors'])) : ''; // phpcs:ignore WordPress.Security
        $wpdb->replace($table, array('setting_key' => 'excluded_selectors', 'setting_value' => $excluded_selectors), array('%s', '%s'));

        // Save Enabled Languages
        $enabled_languages = isset($_POST['enabled_languages']) ? array_map('sanitize_text_field', wp_unslash($_POST['enabled_languages'])) : array();
        
        // Remove source language from enabled languages if present (prevent loop)
        if (($key = array_search($source_language, $enabled_languages)) !== false) {
            unset($enabled_languages[$key]);
            $enabled_languages = array_values($enabled_languages);
        }


        $json_langs = json_encode($enabled_languages);
        
        $res_lang = $wpdb->replace($table, array(
            'setting_key' => 'enabled_languages',
            'setting_value' => $json_langs
        ), array('%s', '%s'));
        
        if ($res_lang === false) {
            ?>
            <div class="notice notice-error"><p>Database Error: <?php echo esc_html($wpdb->last_error); ?></p></div>
            <?php
            WGRANK_Helper::log("Settings Save Error: " . $wpdb->last_error);
        } else {
             // Update .htaccess and flush rules
             if (class_exists('WGRANK_Rewrite')) {
                 WGRANK_Rewrite::get_instance()->update_htaccess();
             }
             
             WGRANK_Helper::log("Settings Saved. Languages: " . count($enabled_languages));
             ?>
             <div class="notice notice-success"><p>Settings saved successfully!</p></div>
             <?php
        }
    }
    
    /**
     * Get settings
     */
    private function get_settings() {
        global $wpdb;
        $table = $wpdb->prefix . 'wgrank_settings';
        
        // Get site locale language code (e.g. 'en-US' -> 'en')
        $locale = get_locale();
        $default_lang = substr($locale, 0, 2);
        
        $settings = array(
            'source_language' => $default_lang,
            'lang_href' => '1',
            'canonical_tag' => '1',
            'enabled_languages' => array(),
            'switcher_enabled' => '1',
            'switcher_style' => 'flag_text',
            'switcher_floating' => '1',
            'switcher_floating_position' => 'bottom-right',
            'switcher_menu' => '1',
            'tdn_enabled' => '0',
            'tdn_url' => ''
        );
        
        $results = $wpdb->get_results("SELECT setting_key, setting_value FROM $table"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.SchemaChange
        
        if ($results) {
            foreach ($results as $row) {
                if ($row->setting_key === 'enabled_languages') {
                    $decoded = json_decode($row->setting_value, true);
                    $settings[$row->setting_key] = is_array($decoded) ? $decoded : array();
                } else {
                    $settings[$row->setting_key] = $row->setting_value;
                }
            }
        }
        
        return $settings;
    }
    
    /**
     * Get all available languages
     */
    private function get_all_languages() {
        return array(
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
    }
}






