<?php
/**
 * Metrics Collector Class
 * Collects WordPress system information and returns it in JSON format
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_Zabbix_Metrics_Collector {
    
    /**
     * Collect all metrics
     */
    public function collect_all_metrics() {
        $start_time = microtime(true);
        
        $metrics = array(
            'timestamp' => current_time('timestamp'),
            'date' => current_time('Y-m-d H:i:s'),
            'status' => 'ok',
            'wordpress' => $this->get_wordpress_info(),
            'plugins' => $this->get_plugins_info(),
            'themes' => $this->get_themes_info(),
            'php' => $this->get_php_info(),
            'database' => $this->get_database_info(),
            'disk' => $this->get_disk_info(),
            'performance' => $this->get_performance_info(),
            'site' => $this->get_site_info(),
            'updates' => $this->get_updates_summary(),
            'security' => $this->get_security_info(),
            'cron' => $this->get_cron_info(),
            'errors' => $this->get_error_info(),
            'ssl' => $this->get_ssl_info(),
        );
        
        // Response time hesapla
        $metrics['response_time'] = round((microtime(true) - $start_time) * 1000, 2);
        
        return $metrics;
    }
    
    /**
     * WordPress bilgileri
     */
    private function get_wordpress_info() {
        global $wp_version;
        
        // Admin fonksiyonlarını yükle
        if (!function_exists('get_core_updates')) {
            require_once ABSPATH . 'wp-admin/includes/update.php';
        }
        
        // Core güncellemeleri kontrol et
        $core_updates = get_core_updates();
        $has_update = false;
        $latest_version = $wp_version;
        
        if (!empty($core_updates) && isset($core_updates[0]->response) && $core_updates[0]->response === 'upgrade') {
            $has_update = true;
            $latest_version = $core_updates[0]->current;
        }
        
        return array(
            'version' => $wp_version,
            'latest_version' => $latest_version,
            'has_update' => $has_update,
            'is_multisite' => is_multisite(),
            'locale' => get_locale(),
            'debug_mode' => (defined('WP_DEBUG') && WP_DEBUG),
            'memory_limit' => WP_MEMORY_LIMIT,
            'max_memory_limit' => WP_MAX_MEMORY_LIMIT,
        );
    }
    
    /**
     * Plugin bilgileri
     */
    private function get_plugins_info() {
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        
        $all_plugins = get_plugins();
        $active_plugins = get_option('active_plugins', array());
        $plugin_updates = get_site_transient('update_plugins');
        
        $total = count($all_plugins);
        $active = count($active_plugins);
        $inactive = $total - $active;
        
        // Güncelleme bekleyen pluginler
        $updates_available = 0;
        $plugins_need_update = array();
        
        if (!empty($plugin_updates->response)) {
            $updates_available = count($plugin_updates->response);
            foreach ($plugin_updates->response as $plugin_file => $plugin_data) {
                $plugins_need_update[] = array(
                    'name' => isset($all_plugins[$plugin_file]['Name']) ? $all_plugins[$plugin_file]['Name'] : $plugin_file,
                    'current_version' => isset($all_plugins[$plugin_file]['Version']) ? $all_plugins[$plugin_file]['Version'] : 'unknown',
                    'new_version' => isset($plugin_data->new_version) ? $plugin_data->new_version : 'unknown',
                );
            }
        }
        
        return array(
            'total' => $total,
            'active' => $active,
            'inactive' => $inactive,
            'updates_available' => $updates_available,
            'plugins_need_update' => $plugins_need_update,
        );
    }
    
    /**
     * Theme bilgileri
     */
    private function get_themes_info() {
        // Admin fonksiyonlarını yükle
        if (!function_exists('wp_get_themes')) {
            require_once ABSPATH . 'wp-admin/includes/theme.php';
        }
        if (!function_exists('get_site_transient')) {
            require_once ABSPATH . 'wp-includes/option.php';
        }
        
        $current_theme = wp_get_theme();
        $all_themes = wp_get_themes();
        $theme_updates = get_site_transient('update_themes');
        
        $updates_available = 0;
        $themes_need_update = array();
        
        if (!empty($theme_updates->response)) {
            $updates_available = count($theme_updates->response);
            foreach ($theme_updates->response as $theme_slug => $theme_data) {
                $theme = wp_get_theme($theme_slug);
                $themes_need_update[] = array(
                    'name' => $theme->get('Name'),
                    'current_version' => $theme->get('Version'),
                    'new_version' => isset($theme_data['new_version']) ? $theme_data['new_version'] : 'unknown',
                );
            }
        }
        
        return array(
            'active_theme' => array(
                'name' => $current_theme->get('Name'),
                'version' => $current_theme->get('Version'),
                'author' => $current_theme->get('Author'),
                'template' => $current_theme->get_template(),
            ),
            'total_themes' => count($all_themes),
            'updates_available' => $updates_available,
            'themes_need_update' => $themes_need_update,
        );
    }
    
    /**
     * PHP bilgileri
     */
    private function get_php_info() {
        return array(
            'version' => PHP_VERSION,
            'memory_limit' => ini_get('memory_limit'),
            'max_execution_time' => ini_get('max_execution_time'),
            'post_max_size' => ini_get('post_max_size'),
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'max_input_vars' => ini_get('max_input_vars'),
            'display_errors' => ini_get('display_errors'),
            'error_reporting' => error_reporting(),
            'extensions' => array(
                'curl' => extension_loaded('curl'),
                'gd' => extension_loaded('gd'),
                'imagick' => extension_loaded('imagick'),
                'mbstring' => extension_loaded('mbstring'),
                'mysqli' => extension_loaded('mysqli'),
                'openssl' => extension_loaded('openssl'),
                'zip' => extension_loaded('zip'),
                'xml' => extension_loaded('xml'),
            ),
        );
    }
    
    /**
     * Database bilgileri
     */
    private function get_database_info() {
        global $wpdb;
        
        // MySQL versiyonu
        $mysql_version = $wpdb->get_var("SELECT VERSION()");
        
        // Database boyutu
        $db_size = 0;
        $tables = $wpdb->get_results("SHOW TABLE STATUS");
        foreach ($tables as $table) {
            $db_size += $table->Data_length + $table->Index_length;
        }
        
        // Table sayısı
        $table_count = count($tables);
        
        return array(
            'version' => $mysql_version,
            'database_name' => DB_NAME,
            'database_size_bytes' => $db_size,
            'database_size_mb' => round($db_size / 1024 / 1024, 2),
            'table_count' => $table_count,
            'charset' => $wpdb->charset,
            'collate' => $wpdb->collate,
        );
    }
    
    /**
     * Disk kullanım bilgileri
     */
    private function get_disk_info() {
        $upload_dir = wp_upload_dir();
        $upload_path = $upload_dir['basedir'];
        
        $disk_info = array(
            'upload_dir_size_bytes' => 0,
            'upload_dir_size_mb' => 0,
            'disk_free_space_bytes' => 0,
            'disk_free_space_gb' => 0,
            'disk_total_space_bytes' => 0,
            'disk_total_space_gb' => 0,
        );
        
        // Upload dizini boyutu
        if (is_dir($upload_path)) {
            $upload_size = $this->get_directory_size($upload_path);
            $disk_info['upload_dir_size_bytes'] = $upload_size;
            $disk_info['upload_dir_size_mb'] = round($upload_size / 1024 / 1024, 2);
        }
        
        // Disk kullanımı
        if (function_exists('disk_free_space') && function_exists('disk_total_space')) {
            $free = @disk_free_space(ABSPATH);
            $total = @disk_total_space(ABSPATH);
            
            if ($free !== false && $total !== false) {
                $disk_info['disk_free_space_bytes'] = $free;
                $disk_info['disk_free_space_gb'] = round($free / 1024 / 1024 / 1024, 2);
                $disk_info['disk_total_space_bytes'] = $total;
                $disk_info['disk_total_space_gb'] = round($total / 1024 / 1024 / 1024, 2);
                $disk_info['disk_usage_percent'] = round((($total - $free) / $total) * 100, 2);
            }
        }
        
        return $disk_info;
    }
    
    /**
     * Performans bilgileri
     */
    private function get_performance_info() {
        return array(
            'uptime_seconds' => $this->get_server_uptime(),
            'memory_usage_bytes' => memory_get_usage(true),
            'memory_usage_mb' => round(memory_get_usage(true) / 1024 / 1024, 2),
            'memory_peak_bytes' => memory_get_peak_usage(true),
            'memory_peak_mb' => round(memory_get_peak_usage(true) / 1024 / 1024, 2),
            'load_average' => $this->get_load_average(),
        );
    }
    
    /**
     * Site bilgileri
     */
    private function get_site_info() {
        return array(
            'name' => get_bloginfo('name'),
            'url' => get_bloginfo('url'),
            'admin_email' => get_bloginfo('admin_email'),
            'language' => get_bloginfo('language'),
            'timezone' => get_option('timezone_string'),
            'date_format' => get_option('date_format'),
            'time_format' => get_option('time_format'),
            'https_enabled' => is_ssl(),
            'permalink_structure' => get_option('permalink_structure'),
        );
    }
    
    /**
     * Güncellemeler özeti
     */
    private function get_updates_summary() {
        $wordpress_info = $this->get_wordpress_info();
        $plugins_info = $this->get_plugins_info();
        $themes_info = $this->get_themes_info();
        
        $total_updates = 0;
        if ($wordpress_info['has_update']) {
            $total_updates++;
        }
        $total_updates += $plugins_info['updates_available'];
        $total_updates += $themes_info['updates_available'];
        
        return array(
            'total_updates_available' => $total_updates,
            'wordpress_update' => $wordpress_info['has_update'],
            'plugin_updates' => $plugins_info['updates_available'],
            'theme_updates' => $themes_info['updates_available'],
        );
    }
    
    /**
     * Dizin boyutunu hesapla
     */
    private function get_directory_size($directory) {
        $size = 0;
        
        try {
            if (!is_dir($directory)) {
                return 0;
            }
            
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CATCH_GET_CHILD
            );
            
            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $size += $file->getSize();
                }
            }
        } catch (Exception $e) {
            // Hata durumunda 0 döndür
            return 0;
        }
        
        return $size;
    }
    
    /**
     * Sunucu uptime'ını al
     */
    private function get_server_uptime() {
        if (function_exists('shell_exec') && !in_array('shell_exec', array_map('trim', explode(',', ini_get('disable_functions'))))) {
            $uptime = @shell_exec('uptime -s 2>/dev/null');
            if ($uptime) {
                $start_time = strtotime(trim($uptime));
                return time() - $start_time;
            }
        }
        return null;
    }
    
    /**
     * Load average'ı al
     */
    private function get_load_average() {
        if (function_exists('sys_getloadavg')) {
            $load = sys_getloadavg();
            if ($load !== false) {
                return array(
                    '1min' => round($load[0], 2),
                    '5min' => round($load[1], 2),
                    '15min' => round($load[2], 2),
                );
            }
        }
        return null;
    }
    
    /**
     * Güvenlik bilgileri - Failed Login Attempts
     */
    private function get_security_info() {
        global $wpdb;
        
        $security_info = array(
            'failed_logins_last_hour' => 0,
            'failed_logins_last_24h' => 0,
            'failed_logins_last_week' => 0,
            'last_failed_login' => null,
            'last_failed_username' => null,
            'last_failed_ip' => null,
            'unique_ips_last_24h' => 0,
            'top_attacked_username' => null,
            'xml_rpc_enabled' => $this->is_xmlrpc_enabled(),
            'file_edit_disabled' => defined('DISALLOW_FILE_EDIT') && DISALLOW_FILE_EDIT,
            'debug_log_exists' => file_exists(WP_CONTENT_DIR . '/debug.log'),
        );
        
        // Öncelik: Kendi built-in tracking sistemimiz
        $table_name = $wpdb->prefix . 'zabbix_failed_logins';
        if ($wpdb->get_var("SHOW TABLES LIKE '$table_name'") == $table_name) {
            $security_info = array_merge($security_info, $this->get_custom_failed_logins($table_name));
        }
        // Wordfence kontrolü (varsa onun verisini de ekle)
        elseif (class_exists('wordfence')) {
            $security_info = array_merge($security_info, $this->get_wordfence_failed_logins());
        }
        // iThemes Security kontrolü
        elseif (class_exists('ITSEC_Core')) {
            $security_info = array_merge($security_info, $this->get_ithemes_failed_logins());
        }
        // Limit Login Attempts kontrolü
        elseif (function_exists('limit_login_option')) {
            $security_info = array_merge($security_info, $this->get_limit_login_attempts());
        }
        
        return $security_info;
    }
    
    /**
     * XML-RPC durumu kontrol et
     */
    private function is_xmlrpc_enabled() {
        return apply_filters('xmlrpc_enabled', true);
    }
    
    /**
     * Wordfence failed login bilgileri
     */
    private function get_wordfence_failed_logins() {
        global $wpdb;
        
        $data = array();
        
        // Wordfence wfLogins tablosundan veri çek
        $table = $wpdb->prefix . 'wfLogins';
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") == $table) {
            $one_hour_ago = time() - 3600;
            $one_day_ago = time() - 86400;
            $one_week_ago = time() - 604800;
            
            $data['failed_logins_last_hour'] = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM $table WHERE action = 'loginFailValidUsername' AND ctime > %d",
                $one_hour_ago
            ));
            
            $data['failed_logins_last_24h'] = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM $table WHERE action = 'loginFailValidUsername' AND ctime > %d",
                $one_day_ago
            ));
            
            $data['failed_logins_last_week'] = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM $table WHERE action = 'loginFailValidUsername' AND ctime > %d",
                $one_week_ago
            ));
            
            // Son başarısız giriş
            $last = $wpdb->get_row($wpdb->prepare(
                "SELECT username, ctime, IP FROM $table WHERE action = 'loginFailValidUsername' ORDER BY ctime DESC LIMIT 1"
            ));
            
            if ($last) {
                $data['last_failed_login'] = date('Y-m-d H:i:s', $last->ctime);
                $data['last_failed_username'] = $last->username;
                $data['last_failed_ip'] = $last->IP;
            }
        }
        
        return $data;
    }
    
    /**
     * iThemes Security failed login bilgileri
     */
    private function get_ithemes_failed_logins() {
        global $wpdb;
        
        $data = array();
        
        $table = $wpdb->prefix . 'itsec_logs';
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") == $table) {
            $one_hour_ago = current_time('timestamp') - 3600;
            $one_day_ago = current_time('timestamp') - 86400;
            $one_week_ago = current_time('timestamp') - 604800;
            
            $data['failed_logins_last_hour'] = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM $table WHERE type = 'lockout' AND timestamp > %d",
                $one_hour_ago
            ));
            
            $data['failed_logins_last_24h'] = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM $table WHERE type = 'lockout' AND timestamp > %d",
                $one_day_ago
            ));
            
            $data['failed_logins_last_week'] = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM $table WHERE type = 'lockout' AND timestamp > %d",
                $one_week_ago
            ));
        }
        
        return $data;
    }
    
    /**
     * Limit Login Attempts plugin bilgileri
     */
    private function get_limit_login_attempts() {
        $data = array();
        
        // Limit Login Attempts Reloaded için
        if (function_exists('get_option')) {
            $lockouts = get_option('limit_login_lockouts', array());
            $data['failed_logins_last_24h'] = count($lockouts);
        }
        
        return $data;
    }
    
    /**
     * Custom failed login tracking (Built-in WP Zabbix tracking)
     */
    private function get_custom_failed_logins($table_name) {
        global $wpdb;
        
        $data = array();
        
        $one_hour_ago = current_time('timestamp') - 3600;
        $one_day_ago = current_time('timestamp') - 86400;
        $one_week_ago = current_time('timestamp') - 604800;
        
        // Zaman bazlı sayımlar
        $data['failed_logins_last_hour'] = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table_name WHERE login_time > %d",
            $one_hour_ago
        ));
        
        $data['failed_logins_last_24h'] = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table_name WHERE login_time > %d",
            $one_day_ago
        ));
        
        $data['failed_logins_last_week'] = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table_name WHERE login_time > %d",
            $one_week_ago
        ));
        
        // Benzersiz IP sayısı (son 24 saat)
        $data['unique_ips_last_24h'] = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT ip_address) FROM $table_name WHERE login_time > %d",
            $one_day_ago
        ));
        
        // En çok saldırıya uğrayan kullanıcı adı (son 24 saat)
        $top_username = $wpdb->get_row($wpdb->prepare(
            "SELECT username, COUNT(*) as count 
             FROM $table_name 
             WHERE login_time > %d 
             GROUP BY username 
             ORDER BY count DESC 
             LIMIT 1",
            $one_day_ago
        ));
        
        if ($top_username) {
            $data['top_attacked_username'] = $top_username->username;
            $data['top_attacked_count'] = (int) $top_username->count;
        }
        
        // Son başarısız giriş denemesi
        $last = $wpdb->get_row(
            "SELECT * FROM $table_name ORDER BY login_time DESC LIMIT 1"
        );
        
        if ($last) {
            $data['last_failed_login'] = date('Y-m-d H:i:s', $last->login_time);
            $data['last_failed_username'] = isset($last->username) ? $last->username : null;
            $data['last_failed_ip'] = isset($last->ip_address) ? $last->ip_address : null;
        }
        
        return $data;
    }
    
    /**
     * Cron job bilgileri
     */
    private function get_cron_info() {
        $crons = _get_cron_array();
        
        if (empty($crons)) {
            return array(
                'total_jobs' => 0,
                'next_run' => null,
                'stuck_jobs' => 0,
                'jobs' => array(),
            );
        }
        
        $total_jobs = 0;
        $next_run = null;
        $stuck_jobs = 0;
        $jobs_list = array();
        $current_time = time();
        
        foreach ($crons as $timestamp => $cron) {
            foreach ($cron as $hook => $dings) {
                foreach ($dings as $sig => $data) {
                    $total_jobs++;
                    
                    // İlk çalışacak job
                    if ($next_run === null || $timestamp < $next_run) {
                        $next_run = $timestamp;
                    }
                    
                    // Stuck job kontrolü (zamanı geçmiş ama hala bekleyen)
                    if ($timestamp < ($current_time - 3600)) { // 1 saatten eski
                        $stuck_jobs++;
                    }
                    
                    // Job detayları (ilk 10 tanesini göster)
                    if (count($jobs_list) < 10) {
                        $jobs_list[] = array(
                            'hook' => $hook,
                            'next_run' => date('Y-m-d H:i:s', $timestamp),
                            'schedule' => isset($data['schedule']) ? $data['schedule'] : 'once',
                            'is_overdue' => $timestamp < $current_time,
                        );
                    }
                }
            }
        }
        
        // Zamanlamaya göre sırala
        usort($jobs_list, function($a, $b) {
            return strtotime($a['next_run']) - strtotime($b['next_run']);
        });
        
        return array(
            'total_jobs' => $total_jobs,
            'next_run' => $next_run ? date('Y-m-d H:i:s', $next_run) : null,
            'next_run_in_seconds' => $next_run ? max(0, $next_run - $current_time) : null,
            'stuck_jobs' => $stuck_jobs,
            'cron_disabled' => defined('DISABLE_WP_CRON') && DISABLE_WP_CRON,
            'upcoming_jobs' => $jobs_list,
        );
    }
    
    /**
     * Error tracking bilgileri
     */
    private function get_error_info() {
        $error_info = array(
            'debug_log_exists' => false,
            'debug_log_size_bytes' => 0,
            'debug_log_size_mb' => 0,
            'debug_log_lines' => 0,
            'recent_errors' => array(),
            'fatal_errors_count' => 0,
            'warning_errors_count' => 0,
            'php_error_log_exists' => false,
        );
        
        // WordPress debug.log kontrolü
        $debug_log = WP_CONTENT_DIR . '/debug.log';
        if (file_exists($debug_log)) {
            $error_info['debug_log_exists'] = true;
            $size = filesize($debug_log);
            $error_info['debug_log_size_bytes'] = $size;
            $error_info['debug_log_size_mb'] = round($size / 1024 / 1024, 2);
            
            // Son 100 satırı oku
            if ($size > 0 && is_readable($debug_log)) {
                $lines = $this->read_last_lines($debug_log, 100);
                $error_info['debug_log_lines'] = count($lines);
                
                // Error tiplerini say
                foreach ($lines as $line) {
                    if (stripos($line, 'fatal error') !== false || stripos($line, 'PHP Fatal error') !== false) {
                        $error_info['fatal_errors_count']++;
                    }
                    if (stripos($line, 'warning') !== false || stripos($line, 'PHP Warning') !== false) {
                        $error_info['warning_errors_count']++;
                    }
                }
                
                // Son 5 error'u göster (sensitive data temizlenmiş)
                $recent = array_slice($lines, -5);
                foreach ($recent as $line) {
                    // Sensitive path'leri temizle
                    $line = str_replace(ABSPATH, '/wordpress/', $line);
                    $error_info['recent_errors'][] = substr($line, 0, 200); // İlk 200 karakter
                }
            }
        }
        
        // PHP error log kontrolü
        $php_error_log = ini_get('error_log');
        if ($php_error_log && file_exists($php_error_log)) {
            $error_info['php_error_log_exists'] = true;
        }
        
        return $error_info;
    }
    
    /**
     * Dosyanın son N satırını oku
     */
    private function read_last_lines($file, $lines = 100) {
        $handle = @fopen($file, "r");
        if (!$handle) {
            return array();
        }
        
        $linecounter = $lines;
        $pos = -2;
        $beginning = false;
        $text = array();
        
        while ($linecounter > 0) {
            $t = " ";
            while ($t != "\n") {
                if (fseek($handle, $pos, SEEK_END) == -1) {
                    $beginning = true;
                    break;
                }
                $t = fgetc($handle);
                $pos--;
            }
            $linecounter--;
            if ($beginning) {
                rewind($handle);
            }
            $text[$lines - $linecounter - 1] = fgets($handle);
            if ($beginning) break;
        }
        
        fclose($handle);
        return array_reverse($text);
    }
    
    /**
     * SSL sertifika bilgileri
     */
    private function get_ssl_info() {
        $ssl_info = array(
            'ssl_enabled' => is_ssl(),
            'certificate_valid' => false,
            'certificate_issuer' => null,
            'certificate_expiry_date' => null,
            'certificate_days_until_expiry' => null,
            'certificate_expired' => false,
            'https_enforced' => false,
        );
        
        // Site HTTPS kullanıyor mu?
        if (!is_ssl()) {
            return $ssl_info;
        }
        
        // HTTPS zorlanıyor mu kontrol et
        $ssl_info['https_enforced'] = (
            defined('FORCE_SSL_ADMIN') && FORCE_SSL_ADMIN
        ) || (
            strpos(get_option('home'), 'https://') === 0
        );
        
        // SSL sertifika bilgilerini al
        $parsed_url = parse_url(home_url());
        $host = isset($parsed_url['host']) ? $parsed_url['host'] : $_SERVER['HTTP_HOST'];
        
        $ssl_info = array_merge($ssl_info, $this->check_ssl_certificate($host));
        
        return $ssl_info;
    }
    
    /**
     * SSL sertifika detaylarını kontrol et
     */
    private function check_ssl_certificate($host) {
        $info = array(
            'certificate_valid' => false,
            'certificate_issuer' => null,
            'certificate_expiry_date' => null,
            'certificate_days_until_expiry' => null,
            'certificate_expired' => false,
        );
        
        $context = stream_context_create(array(
            'ssl' => array(
                'capture_peer_cert' => true,
                'verify_peer' => false,
                'verify_peer_name' => false,
            ),
        ));
        
        $stream = @stream_socket_client(
            "ssl://{$host}:443",
            $errno,
            $errstr,
            30,
            STREAM_CLIENT_CONNECT,
            $context
        );
        
        if (!$stream) {
            return $info;
        }
        
        $params = stream_context_get_params($stream);
        
        if (isset($params['options']['ssl']['peer_certificate'])) {
            $cert = openssl_x509_parse($params['options']['ssl']['peer_certificate']);
            
            if ($cert) {
                $info['certificate_valid'] = true;
                $info['certificate_issuer'] = isset($cert['issuer']['O']) ? $cert['issuer']['O'] : 'Unknown';
                
                if (isset($cert['validTo_time_t'])) {
                    $expiry_timestamp = $cert['validTo_time_t'];
                    $info['certificate_expiry_date'] = date('Y-m-d H:i:s', $expiry_timestamp);
                    
                    $days_until_expiry = floor(($expiry_timestamp - time()) / 86400);
                    $info['certificate_days_until_expiry'] = $days_until_expiry;
                    $info['certificate_expired'] = $days_until_expiry < 0;
                }
            }
        }
        
        fclose($stream);
        
        return $info;
    }
}

