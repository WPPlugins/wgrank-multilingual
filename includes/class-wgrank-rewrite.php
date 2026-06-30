<?php
// phpcs:disable WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.AlternativeFunctions.file_system_operations_is_writable, WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.NonceVerification.Missing, Squiz.PHP.DiscouragedFunctions.Discouraged, Internal.LineEndings.Mixed, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.WP.EnqueuedResourceParameters.MissingVersion
/**
 * WGR Rewrite Class
 * Handles URL rewriting for language paths
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class WGRANK_Rewrite {
    
    /**
     * Instance of this class
     */
    private static $instance = null;
    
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
        add_action('init', array($this, 'add_rewrite_rules'));
        add_filter('query_vars', array($this, 'add_query_vars'));
        add_filter('request', array($this, 'parse_translated_request'));
        add_action('pre_get_posts', array($this, 'force_front_page_on_lang_root'));
        
        // Update htaccess when permalinks are changed
        add_action('update_option_permalink_structure', array($this, 'update_htaccess'));
        add_action('update_option_category_base', array($this, 'update_htaccess'));
        add_action('update_option_tag_base', array($this, 'update_htaccess'));
        
        // Disable canonical redirects for translated URLs
        add_filter('redirect_canonical', array($this, 'disable_canonical_redirect'), 10, 2);
    }
    
    /**
     * Disable canonical redirect for translated URLs
     */
    public function disable_canonical_redirect($redirect_url, $requested_url) {
        // If we have a language in the URL, don't redirect
        if (get_query_var('wgrank_lang')) {
            WGRANK_Helper::log("Canonical redirect disabled for translated URL");
            return false;
        }
        return $redirect_url;
    }
    
    /**
     * Add rewrite rules
     */
    public function add_rewrite_rules() {
        // Get enabled languages
        $enabled_languages = $this->get_enabled_languages();
        
        if (empty($enabled_languages)) {
            return;
        }
        
        // Escape hyphens in language codes for use in regex (e.g. zh-CN → zh\-CN)
        $escaped_languages = array_map(function($lang) {
            return preg_quote($lang, '#');
        }, $enabled_languages);
        
        // Create regex pattern for languages
        $lang_pattern = implode('|', $escaped_languages);
        
        // Add rewrite rules for language paths
        add_rewrite_rule(
            '^(' . $lang_pattern . ')/?$',
            'index.php?wgrank_lang=$matches[1]',
            'top'
        );
        
        add_rewrite_rule(
            '^(' . $lang_pattern . ')/(.+)/?$',
            'index.php?wgrank_lang=$matches[1]&wgrank_path=$matches[2]',
            'top'
        );
    }
    
    /**
     * Add query vars
     */
    public function add_query_vars($vars) {
        $vars[] = 'wgrank_lang';
        $vars[] = 'wgrank_path';
        return $vars;
    }
    
    /**
     * Get enabled languages
     */
    private function get_enabled_languages() {
        global $wpdb;
        $table = $wpdb->prefix . 'wgrank_settings';
        
        // Ensure table exists before querying
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") != $table) {
            return array(); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.SchemaChange
        }
        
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
     * Update .htaccess file
     */
    public function update_htaccess() {
        $htaccess_file = ABSPATH . '.htaccess';
        
        WGRANK_Helper::log("Update Htaccess triggered.");
        
        if (!file_exists($htaccess_file) || !is_writable($htaccess_file)) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
            WGRANK_Helper::log("Error: htaccess not found or not writable.");
            return;
        }
        
        $htaccess_content = file_get_contents($htaccess_file);
        
        // Robustly remove old WGR rules (even if closing tag is missing)
        $htaccess_content = preg_replace(
            '/# BEGIN WGRank.*?(?=# BEGIN WordPress|# BEGIN WGRANK_CACHE|$)/is',
            '',
            $htaccess_content
        );
        $htaccess_content = preg_replace('/# END WGRank\s*/i', '', $htaccess_content);
        
        // Remove the old conflicting WP_Translation_Cacher rules if they exist
        $htaccess_content = preg_replace(
            '/# BEGIN WP_Translation_Cacher.*?# END WP_Translation_Cacher\s*/is',
            '',
            $htaccess_content
        );
        // Get enabled languages
        $enabled_languages = $this->get_enabled_languages();
        WGRANK_Helper::log("Enabled Languages Count: " . count($enabled_languages));
        
        if (empty($enabled_languages)) {
            file_put_contents($htaccess_file, trim($htaccess_content)); // phpcs:ignore PluginCheck.CodeAnalysis.WriteFile.ABSPATHDetected
            WGRANK_Helper::log("No languages, cleared rules.");
            return;
        }
        
        // For htaccess RewriteRule, hyphens in group alternation need NOT to be escaped
        $lang_pattern = implode('|', $enabled_languages);
        
        $upload_dir = wp_upload_dir();
        $cache_uri = str_replace(rtrim(site_url(), '/'), '', rtrim($upload_dir['baseurl'], '/')) . '/wgrank-cache/';
        
        // Write cache-config.json for serve-cache.php to use
        $config_data = array(
            'WGRANK_CACHE_DIR' => WGRANK_Helper::get_cache_dir()
        );
        file_put_contents($upload_dir['basedir'] . '/wgrank-cache-config.json', wp_json_encode($config_data));

        $wgrank_rules = "# BEGIN WGRank\n";
        // Cache files are .html.gz, served via serve-cache.php (lightweight PHP, no WP bootstrap)
        $plugin_uri = str_replace(rtrim(site_url(), '/'), '', rtrim(WGRANK_PLUGIN_URL, '/'));
        $serve_script = $plugin_uri . '/serve-cache.php';

        $wgrank_rules .= "<IfModule mod_rewrite.c>\n";
        $wgrank_rules .= "RewriteEngine On\n";
        $wgrank_rules .= "RewriteBase /\n\n";

        // 0. Force trailing slash on language root (e.g. /es -> /es/)
        $wgrank_rules .= "RewriteRule ^(" . $lang_pattern . ")$ /$1/ [R=301,L]\n\n";

        // CACHE SERVING RULES (Via lightweight serve-cache.php to ensure correct headers)
        // Bypass cache for logged-in users to prevent admin bar leakage
        $wgrank_rules .= "RewriteCond %{REQUEST_METHOD} GET\n";
        $wgrank_rules .= "RewriteCond %{HTTP_COOKIE} !wordpress_logged_in_\n";
        $wgrank_rules .= "RewriteCond \"%{DOCUMENT_ROOT}{$cache_uri}$1/index.html.gz\" -f\n";
        $wgrank_rules .= "RewriteRule ^(" . $lang_pattern . ")/?$ {$serve_script}?wgrank_cache_file=$1/index.html.gz [L]\n\n";
        
        $wgrank_rules .= "RewriteCond %{REQUEST_METHOD} GET\n";
        $wgrank_rules .= "RewriteCond %{HTTP_COOKIE} !wordpress_logged_in_\n";
        $wgrank_rules .= "RewriteCond \"%{DOCUMENT_ROOT}{$cache_uri}$1/$2/index.html.gz\" -f\n";
        $wgrank_rules .= "RewriteRule ^(" . $lang_pattern . ")/(.+?)/$ {$serve_script}?wgrank_cache_file=$1/$2/index.html.gz [L]\n\n";
        
        $wgrank_rules .= "RewriteCond %{REQUEST_METHOD} GET\n";
        $wgrank_rules .= "RewriteCond %{HTTP_COOKIE} !wordpress_logged_in_\n";
        $wgrank_rules .= "RewriteCond \"%{DOCUMENT_ROOT}{$cache_uri}$1/$2.html.gz\" -f\n";
        $wgrank_rules .= "RewriteRule ^(" . $lang_pattern . ")/(.+?)/?$ {$serve_script}?wgrank_cache_file=$1/$2.html.gz [L]\n\n";

        // --- WordPress PHP Fallback ---
        $wgrank_rules .= "RewriteRule ^(" . $lang_pattern . ")/?$ index.php?wgrank_lang=$1 [QSA,L]\n";
        $wgrank_rules .= "RewriteRule ^(" . $lang_pattern . ")/(.+)$ index.php?wgrank_lang=$1&wgrank_path=$2 [QSA,L]\n";
        $wgrank_rules .= "</IfModule>\n";
        $wgrank_rules .= "# END WGRank\n";
        
        // Add WGR rules before WordPress rules
        if (strpos($htaccess_content, '# BEGIN WordPress') !== false) {
             $htaccess_content = str_replace(
                '# BEGIN WordPress',
                $wgrank_rules . "\n# BEGIN WordPress",
                $htaccess_content
            );
            WGRANK_Helper::log("Inserted before WordPress block.");
        } else {
            // Prepend if no WordPress rules found
            $htaccess_content = $wgrank_rules . "\n\n" . $htaccess_content; 
            WGRANK_Helper::log("Prepended to file (No WP block found).");
        }
        
        file_put_contents($htaccess_file, $htaccess_content); // phpcs:ignore PluginCheck.CodeAnalysis.WriteFile.ABSPATHDetected
        
        // Also flush WP rewrite rules
        global $wp_rewrite;
        if (isset($wp_rewrite)) {
            $this->add_rewrite_rules();
            flush_rewrite_rules();
            WGRANK_Helper::log("Rewrite rules flushed with new settings.");
        }
    }
    
    /**
     * Parse translated request and map to WordPress rewrite rules
     */
    public function parse_translated_request($vars) {
        if (!isset($vars['wgrank_lang']) || !isset($vars['wgrank_path']) || empty($vars['wgrank_path'])) {
            return $vars;
        }

        $path = $vars['wgrank_path'];
        WGRANK_Helper::log("Parsing translated path: " . $path);

        global $wp_rewrite;
        $rewrite_rules = $wp_rewrite->wp_rewrite_rules();

        if (empty($rewrite_rules)) {
            return $vars;
        }

        foreach ($rewrite_rules as $rule => $query) {
            if (strpos($query, 'wgrank_lang=') !== false) {
                continue;
            }

            $trimmed_path = rtrim($path, '/');
            $anchored_rule = (strpos($rule, '^') === 0) ? $rule : '^' . $rule;
            if (substr($anchored_rule, -1) !== '$') {
                $anchored_rule .= '$';
            }

            if (preg_match("#$anchored_rule#", $path, $matches) || preg_match("#$anchored_rule#", $trimmed_path, $matches)) {
                WGRANK_Helper::log("Match found! Rule: $rule -> Query: $query");

                $query = preg_replace_callback('/(?:\$matches\[(\d+)\]|\$(\d+))/', function($m) use ($matches) {
                    $index = !empty($m[1]) ? $m[1] : $m[2];
                    return isset($matches[$index]) ? $matches[$index] : '';
                }, $query);

                if (strpos($query, 'index.php?') === 0) {
                    $query = substr($query, 10);
                }

                parse_str($query, $query_vars);
                $vars = array_merge($vars, $query_vars);

                // WooCommerce Special Handling
                if (!empty($vars['product'])) {
                    $found = get_posts(array(
                        'name'           => $vars['product'],
                        'post_type'      => 'product',
                        'post_status'    => 'publish',
                        'posts_per_page' => 1,
                        'no_found_rows'  => true,
                    ));
                    if (!empty($found)) {
                        $vars['p']         = $found[0]->ID;
                        $vars['name']      = $vars['product'];
                        $vars['post_type'] = 'product';
                        unset($vars['product_cat']);
                    }
                }

                WGRANK_Helper::log("Resolved vars: " . print_r($vars, true)); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r
                unset($vars['wgrank_path']);
                return $vars;
            }
        }
        
        // NO RULE MATCHED - RUN DIRECT LOOKUP
        WGRANK_Helper::log("No rewrite rule matched for: $path. Running direct slug lookup.");
        $parts = explode('/', rtrim($path, '/'));
        $final_slug = urldecode(end($parts));

        // 1. Try WooCommerce product
        if (!empty($final_slug) && post_type_exists('product')) {
            $found = get_posts(array('name' => $final_slug, 'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 1));
            if (!empty($found)) {
                $vars['product'] = $final_slug; $vars['post_type'] = 'product'; $vars['p'] = $found[0]->ID;
                unset($vars['wgrank_path']); return $vars;
            }
        }

        // 2. Try Generic Taxonomy (Handles project categories etc)
        $taxonomies = get_taxonomies(array('public' => true), 'names');
        foreach ($taxonomies as $tax) {
            $term = get_term_by('slug', $final_slug, $tax);
            if ($term) {
                WGRANK_Helper::log("Direct lookup: Found term in '$tax': $final_slug");
                $vars[$tax] = $final_slug;
                unset($vars['wgrank_path']); return $vars;
            }
        }

        // 3. Try Post Type Archives & Pages
        if (!empty($path)) {
            // Archives
            $post_types = get_post_types(array('has_archive' => true), 'objects');
            foreach ($post_types as $pt_name => $pt_obj) {
                $archive_slug = (isset($pt_obj->rewrite['slug'])) ? $pt_obj->rewrite['slug'] : $pt_obj->name;
                if ($final_slug === $archive_slug || rtrim($path, '/') === $archive_slug) {
                    $vars['post_type'] = $pt_name;
                    unset($vars['name'], $vars['pagename'], $vars['wgrank_path']);
                    return $vars;
                }
            }

            // Pages/Posts
            $post = get_page_by_path($path, OBJECT, array('page', 'post', 'product'));
            if (!$post && !empty($final_slug)) $post = get_page_by_path($final_slug, OBJECT, array('page', 'post', 'product'));
            if ($post) {
                if ($post->post_type === 'product') $vars['product'] = $post->post_name;
                elseif ($post->post_type === 'page') $vars['pagename'] = $post->post_name;
                else $vars['name'] = $post->post_name;
                $vars['post_type'] = $post->post_type; $vars['p'] = $post->ID;
                unset($vars['wgrank_path']); return $vars;
            }
        }

        // 4. Fallback pagename
        if (strpos($path, '/') === false) { $vars['pagename'] = $path; unset($vars['wgrank_path']); }
        return $vars;
    }
    
    /**
     * Force correct page/post loading for language paths
     */
    public function force_front_page_on_lang_root($query) {
        if (is_admin() || !$query->is_main_query()) return;

        $lang = $query->get('wgrank_lang');
        $path = $query->get('wgrank_path');
        if (!$lang) return;

        // CASE 1: Language Root
        if (empty($path)) {
            $resolved = ($query->get('product') || $query->get('product_cat') || $query->get('pagename') || $query->get('name') || $query->get('p') || $query->get('page_id') || $query->get('category_name') || $query->get('tag') || $query->get('post_type') || $query->get('taxonomy') || $query->get('term'));
            if ($resolved) return;

            $page_on_front = get_option('page_on_front');
            if (get_option('show_on_front') == 'page' && !empty($page_on_front)) {
                $query->set('page_id', $page_on_front); $query->set('post_type', 'page');
                $query->is_page = true; $query->is_home = false; $query->is_front_page = true; $query->is_singular = true;
                $query->set('pagename', ''); $query->set('name', '');
            } else {
                $query->is_home = true; $query->is_front_page = true;
            }
            return;
        }

        // CASE 2: Internal Fallback
        if (!empty($path) && ($query->is_home || $query->is_404 || empty($query->get('post_type')) || (empty($query->get('name')) && empty($query->get('pagename'))))) {
            $parts = explode('/', rtrim($path, '/'));
            $final_slug = urldecode(end($parts));
            
            // Check for CPT Archives
            $post_types = get_post_types(array('has_archive' => true), 'objects');
            foreach ($post_types as $pt_name => $pt_obj) {
                $archive_slug = (isset($pt_obj->rewrite['slug'])) ? $pt_obj->rewrite['slug'] : $pt_obj->name;
                if ($final_slug === $archive_slug) {
                    $query->set('post_type', $pt_name);
                    $query->set('name', '');
                    $query->set('pagename', '');
                    $query->is_archive = true;
                    $query->is_post_type_archive = true;
                    $query->is_singular = false;
                    $query->is_single = false;
                    $query->is_page = false;
                    $query->is_404 = false;
                    return;
                }
            }

            // Pages/Posts
            $page = get_page_by_path($path, OBJECT, array('page', 'post'));
            if ($page) {
                 $query->set('page_id', $page->ID); $query->set('post_type', $page->post_type); $query->set('p', $page->ID);
                 $query->is_singular = true; $query->is_404 = false; return;
            }
            
            // Taxonomy Terms
            $taxonomies = get_taxonomies(array('public' => true), 'names');
            foreach ($taxonomies as $tax) {
                if (get_term_by('slug', $final_slug, $tax)) {
                    $query->set($tax, $final_slug); $query->is_archive = true; $query->is_tax = true; $query->is_404 = false; return;
                }
            }
        }
    }
}






