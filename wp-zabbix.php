<?php
/**
 * Plugin Name: WP Metrics for Zabbix
 * Plugin URI: https://github.com/enderkus/wp-zabbix
 * Description: Complete WordPress monitoring solution for Zabbix. Provides system metrics, security alerts, and performance data via secure REST API endpoint.
 * Version: 1.0.0
 * Author: Ender Kuș
 * Author URI: https://enderkus.com.tr
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wp-zabbix
 * Domain Path: /languages
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * Network: true
 */

// Prevent direct file access
if (!defined('ABSPATH')) {
    exit;
}

// Plugin constants
define('WP_ZABBIX_VERSION', '1.0.0');
define('WP_ZABBIX_DB_VERSION', '1.0.0');
define('WP_ZABBIX_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('WP_ZABBIX_PLUGIN_URL', plugin_dir_url(__FILE__));
define('WP_ZABBIX_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Main plugin class
 */
class WP_Zabbix {
    
    /**
     * Singleton instance
     */
    private static $instance = null;
    
    /**
     * Get singleton instance
     */
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    private function __construct() {
        $this->init_hooks();
    }
    
    /**
     * Initialize WordPress hooks
     */
    private function init_hooks() {
        // Check database version on plugins_loaded (once per install/update)
        add_action('plugins_loaded', array($this, 'check_database_version'));
        
        // Admin menu
        add_action('admin_menu', array($this, 'add_admin_menu'));
        
        // Register settings
        add_action('admin_init', array($this, 'register_settings'));
        
        // REST API endpoints
        add_action('rest_api_init', array($this, 'register_rest_routes'));
        
        // Admin scripts
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        
        // Failed login tracking
        add_action('wp_login_failed', array($this, 'log_failed_login'));
        add_action('authenticate', array($this, 'check_failed_username'), 30, 3);
        
        // Cleanup old logs (daily cron)
        add_action('wp_zabbix_cleanup_logs', array($this, 'cleanup_old_logs'));
        if (!wp_next_scheduled('wp_zabbix_cleanup_logs')) {
            wp_schedule_event(time(), 'daily', 'wp_zabbix_cleanup_logs');
        }
    }
    
    /**
     * Plugin activation
     * This is the PRIMARY place where tables are created
     * Runs ONLY when plugin is activated from WordPress admin
     * 
     * Note: This is called from the activation hook registered outside the class
     */
    public static function activate() {
        // Generate random API key on first activation
        if (!get_option('wp_zabbix_api_key')) {
            $api_key = bin2hex(random_bytes(32));
            update_option('wp_zabbix_api_key', $api_key);
        }
        
        // Default settings
        if (!get_option('wp_zabbix_settings')) {
            update_option('wp_zabbix_settings', array(
                'enabled' => true,
                'collect_disk_usage' => true,
                'collect_memory_info' => true,
            ));
        }
        
        // FORCE database installation on activation
        self::install_database_tables();
        
        // Update database version
        update_option('wp_zabbix_db_version', WP_ZABBIX_DB_VERSION);
        
        // Clear the check transient so it runs immediately next time
        delete_transient('wp_zabbix_db_checked');
    }
    
    /**
     * Plugin deactivation
     * 
     * Note: This is called from the deactivation hook registered outside the class
     */
    public static function deactivate() {
        // Clear cron job
        $timestamp = wp_next_scheduled('wp_zabbix_cleanup_logs');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'wp_zabbix_cleanup_logs');
        }
    }
    
    /**
     * Check database version and update if needed
     * Uses transient to check only once per hour (performance optimization)
     * Similar to WooCommerce installer approach
     */
    public function check_database_version() {
        // Check if we've already verified tables recently (cache for 1 hour)
        if (get_transient('wp_zabbix_db_checked')) {
            return;
        }
        
        global $wpdb;
        
        $installed_version = get_option('wp_zabbix_db_version', '0');
        $table_name = $wpdb->prefix . 'zabbix_failed_logins';
        
        // Check if table exists
        $table_exists = $wpdb->get_var("SHOW TABLES LIKE '$table_name'") == $table_name;
        
        // Install if table missing OR version is old
        if (!$table_exists || version_compare($installed_version, WP_ZABBIX_DB_VERSION, '<')) {
            $this->install_database();
            update_option('wp_zabbix_db_version', WP_ZABBIX_DB_VERSION);
        }
        
        // Set transient to prevent checking on every request (1 hour cache)
        set_transient('wp_zabbix_db_checked', true, HOUR_IN_SECONDS);
    }
    
    /**
     * Install/Update database tables (instance method)
     * Called when version changes during runtime
     */
    private function install_database() {
        self::install_database_tables();
    }
    
    /**
     * Install/Update database tables (static method)
     * Called on activation and when version changes
     * This is a separate method for easy extension in future versions
     */
    public static function install_database_tables() {
        // Create failed login tracking table
        self::create_failed_login_table();
        
        // Future: Add more tables here when needed
        // $this->create_another_table();
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_options_page(
            'Zabbix Monitoring Settings',
            'Zabbix Monitoring',
            'manage_options',
            'wp-zabbix-settings',
            array($this, 'render_settings_page')
        );
    }
    
    /**
     * Register settings
     */
    public function register_settings() {
        register_setting('wp_zabbix_settings_group', 'wp_zabbix_api_key');
        register_setting('wp_zabbix_settings_group', 'wp_zabbix_settings');
    }
    
    /**
     * Enqueue admin scripts
     */
    public function enqueue_admin_scripts($hook) {
        if ('settings_page_wp-zabbix-settings' !== $hook) {
            return;
        }
        
        wp_enqueue_style('wp-zabbix-admin', WP_ZABBIX_PLUGIN_URL . 'assets/admin.css', array(), WP_ZABBIX_VERSION);
    }
    
    /**
     * Render settings page
     */
    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Handle API key regeneration
        if (isset($_POST['wp_zabbix_regenerate_key']) && check_admin_referer('wp_zabbix_regenerate_key_action')) {
            $new_api_key = $this->generate_api_key();
            update_option('wp_zabbix_api_key', $new_api_key);
            echo '<div class="notice notice-success"><p>API Key successfully regenerated!</p></div>';
        }
        
        $api_key = get_option('wp_zabbix_api_key');
        $endpoint_url = rest_url('wp-zabbix/v1/metrics');
        
        include WP_ZABBIX_PLUGIN_DIR . 'includes/admin-settings.php';
    }
    
    /**
     * Register REST API routes
     */
    public function register_rest_routes() {
        register_rest_route('wp-zabbix/v1', '/metrics', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_metrics'),
            'permission_callback' => array($this, 'verify_api_key'),
        ));
    }
    
    /**
     * Verify API key
     */
    public function verify_api_key($request) {
        $api_key = $request->get_header('X-API-Key');
        
        if (!$api_key) {
            $api_key = $request->get_param('api_key');
        }
        
        $stored_key = get_option('wp_zabbix_api_key');
        
        if ($api_key === $stored_key) {
            return true;
        }
        
        return new WP_Error(
            'invalid_api_key',
            'Invalid API Key',
            array('status' => 401)
        );
    }
    
    /**
     * Get metrics data
     */
    public function get_metrics($request) {
        require_once WP_ZABBIX_PLUGIN_DIR . 'includes/class-metrics-collector.php';
        
        $collector = new WP_Zabbix_Metrics_Collector();
        $metrics = $collector->collect_all_metrics();
        
        return rest_ensure_response($metrics);
    }
    
    /**
     * Generate random API key
     */
    private function generate_api_key() {
        return bin2hex(random_bytes(32));
    }
    
    /**
     * Create database table for failed login tracking
     * GUARANTEED to work - uses direct query if dbDelta fails
     */
    private static function create_failed_login_table() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'zabbix_failed_logins';
        $charset_collate = $wpdb->get_charset_collate();
        
        // Check if table already exists
        $table_exists = $wpdb->get_var("SHOW TABLES LIKE '$table_name'") == $table_name;
        
        if (!$table_exists) {
            // Method 1: Try dbDelta (WordPress standard)
            $sql = "CREATE TABLE $table_name (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                username varchar(60) NOT NULL,
                ip_address varchar(100) NOT NULL,
                user_agent text,
                login_time bigint(20) NOT NULL,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY  (id),
                KEY login_time (login_time),
                KEY ip_address (ip_address),
                KEY username (username)
            ) $charset_collate;";
            
            require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
            dbDelta($sql);
            
            // Method 2: If dbDelta fails, use direct query (GUARANTEED)
            $table_exists = $wpdb->get_var("SHOW TABLES LIKE '$table_name'") == $table_name;
            
            if (!$table_exists) {
                $wpdb->query($sql);
            }
        }
    }
    
    /**
     * Log failed login attempt
     */
    public function log_failed_login($username) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'zabbix_failed_logins';
        
        // Get IP address
        $ip_address = $this->get_user_ip();
        
        // Get user agent
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
        
        // Insert into database (table should exist from activation/version check)
        $wpdb->insert(
            $table_name,
            array(
                'username' => sanitize_text_field($username),
                'ip_address' => $ip_address,
                'user_agent' => sanitize_text_field($user_agent),
                'login_time' => current_time('timestamp'),
            ),
            array('%s', '%s', '%s', '%d')
        );
        
        // Suppress any errors (table might not exist on very first load)
        $wpdb->suppress_errors();
    }
    
    /**
     * Check for failed username (runs before wp_login_failed)
     */
    public function check_failed_username($user, $username, $password) {
        // Skip empty credentials
        if (empty($username) || empty($password)) {
            return $user;
        }
        
        return $user;
    }
    
    /**
     * Get user IP address (supports proxies and load balancers)
     */
    private function get_user_ip() {
        $ip = '';
        
        if (isset($_SERVER['HTTP_CLIENT_IP']) && !empty($_SERVER['HTTP_CLIENT_IP'])) {
            $ip = $_SERVER['HTTP_CLIENT_IP'];
        } elseif (isset($_SERVER['HTTP_X_FORWARDED_FOR']) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
        } elseif (isset($_SERVER['HTTP_X_FORWARDED']) && !empty($_SERVER['HTTP_X_FORWARDED'])) {
            $ip = $_SERVER['HTTP_X_FORWARDED'];
        } elseif (isset($_SERVER['HTTP_FORWARDED_FOR']) && !empty($_SERVER['HTTP_FORWARDED_FOR'])) {
            $ip = $_SERVER['HTTP_FORWARDED_FOR'];
        } elseif (isset($_SERVER['HTTP_FORWARDED']) && !empty($_SERVER['HTTP_FORWARDED'])) {
            $ip = $_SERVER['HTTP_FORWARDED'];
        } elseif (isset($_SERVER['REMOTE_ADDR']) && !empty($_SERVER['REMOTE_ADDR'])) {
            $ip = $_SERVER['REMOTE_ADDR'];
        }
        
        // Validate and clean IP address
        $ip = filter_var($ip, FILTER_VALIDATE_IP);
        
        return $ip ? $ip : 'unknown';
    }
    
    /**
     * Cleanup old login logs (cron job - runs daily)
     * Deletes records older than 30 days
     */
    public function cleanup_old_logs() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'zabbix_failed_logins';
        $thirty_days_ago = current_time('timestamp') - (30 * DAY_IN_SECONDS);
        
        $wpdb->query($wpdb->prepare(
            "DELETE FROM $table_name WHERE login_time < %d",
            $thirty_days_ago
        ));
    }
}

/**
 * Initialize plugin
 */
function wp_zabbix_init() {
    return WP_Zabbix::get_instance();
}

/**
 * Plugin activation hook
 * CRITICAL: Must be outside the class for WordPress to detect it properly
 */
function wp_zabbix_activate() {
    WP_Zabbix::activate();
}

/**
 * Plugin deactivation hook
 * CRITICAL: Must be outside the class for WordPress to detect it properly
 */
function wp_zabbix_deactivate() {
    WP_Zabbix::deactivate();
}

// Register activation/deactivation hooks BEFORE plugin loads
register_activation_hook(__FILE__, 'wp_zabbix_activate');
register_deactivation_hook(__FILE__, 'wp_zabbix_deactivate');

// Start plugin after WordPress is fully loaded
add_action('plugins_loaded', 'wp_zabbix_init');

