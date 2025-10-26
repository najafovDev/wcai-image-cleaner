<?php
namespace WCAI_ImageCleaner;

if (!defined('ABSPATH')) exit;

class Install {
    public static function activate(){
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();

        $jobs    = $wpdb->prefix . 'wcai_scan_jobs';
        $logs    = $wpdb->prefix . 'wcai_scan_logs';
        $results = $wpdb->prefix . 'wcai_scan_results';

        $sql_jobs = "CREATE TABLE {$jobs} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            scope VARCHAR(40) NOT NULL DEFAULT 'all_products',
            filters_json LONGTEXT NULL,
            dry_run TINYINT(1) NOT NULL DEFAULT 0,
            total BIGINT UNSIGNED NOT NULL DEFAULT 0,
            processed BIGINT UNSIGNED NOT NULL DEFAULT 0,
            flagged BIGINT UNSIGNED NOT NULL DEFAULT 0,
            error_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            started_at DATETIME NULL,
            finished_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY status (status),
            KEY created_at (created_at),
            KEY finished_at (finished_at)
        ) {$charset};";

        $sql_logs = "CREATE TABLE {$logs} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            job_id BIGINT UNSIGNED NOT NULL,
            level VARCHAR(10) NOT NULL DEFAULT 'info',
            message TEXT NOT NULL,
            context_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY job_id (job_id),
            KEY created_at (created_at),
            KEY level (level)
        ) {$charset};";

        $sql_results = "CREATE TABLE {$results} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            job_id BIGINT UNSIGNED NOT NULL,
            product_id BIGINT UNSIGNED NOT NULL,
            attachment_id BIGINT UNSIGNED NOT NULL,
            image_url TEXT NULL,
            type VARCHAR(50) NULL DEFAULT 'watermark',
            confidence FLOAT NULL DEFAULT 0,
            flagged TINYINT(1) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'flagged',
            action_by BIGINT UNSIGNED NULL,
            action_at DATETIME NULL,
            action_note TEXT NULL,
            updated_at DATETIME NULL,
            deleted_at DATETIME NULL,
            attachment_hash VARCHAR(64) NULL,
            usage_snapshot_json LONGTEXT NULL,
            detected_text LONGTEXT NULL,
            meta_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY job_attach (job_id, attachment_id),
            KEY job_id (job_id),
            KEY flagged (flagged),
            KEY status (status),
            KEY product (product_id),
            KEY confidence (confidence),
            KEY created_at (created_at),
            KEY prod_att (product_id, attachment_id),
            KEY job_created (job_id, id),
            KEY attach_hash (attachment_hash),
            KEY deleted_at (deleted_at)
        ) {$charset};";

        dbDelta($sql_jobs);
        dbDelta($sql_logs);
        dbDelta($sql_results);
    }

    public static function deactivate(){
        if (function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions('', null, 'wcai-ic');
        }
        global $wpdb;
        $jobs    = $wpdb->prefix . 'wcai_scan_jobs';
        $logs    = $wpdb->prefix . 'wcai_scan_logs';
        $results = $wpdb->prefix . 'wcai_scan_results';
        $wpdb->query("DROP TABLE IF EXISTS {$jobs}");
        $wpdb->query("DROP TABLE IF EXISTS {$logs}");
        $wpdb->query("DROP TABLE IF EXISTS {$results}");
    }
}
