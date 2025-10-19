<?php
/**
 * Plugin uninstall handler
 * WordPress plugin silindiğinde çalışır
 */

// WordPress'in uninstall mekanizmasıyla çağrıldığından emin ol
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Plugin ayarlarını sil
delete_option('wp_zabbix_api_key');
delete_option('wp_zabbix_settings');
delete_option('wp_zabbix_db_version');

// Multisite desteği
if (is_multisite()) {
    global $wpdb;
    
    $blog_ids = $wpdb->get_col("SELECT blog_id FROM $wpdb->blogs");
    
    foreach ($blog_ids as $blog_id) {
        switch_to_blog($blog_id);
        delete_option('wp_zabbix_api_key');
        delete_option('wp_zabbix_settings');
        delete_option('wp_zabbix_db_version');
        restore_current_blog();
    }
}

// Transient'ları temizle (varsa)
delete_transient('wp_zabbix_metrics_cache');
delete_site_transient('wp_zabbix_metrics_cache');

// User meta verilerini temizle (varsa)
// delete_metadata('user', 0, 'wp_zabbix_preference', '', true);

