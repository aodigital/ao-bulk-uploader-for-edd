<?php
/**
 * Plugin bootstrap. Loaded by the main plugin file only after the hand-over
 * check, because PHP declares a file's functions before running it.
 *
 * @package ao-bulk-uploader-for-edd
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Easy Digital Downloads plugin files we can depend on.
 */
function edd_bulk_lite_edd_plugin_files() {
    return [
        'easy-digital-downloads/easy-digital-downloads.php',
        'easy-digital-downloads-pro/easy-digital-downloads-pro.php',
        'easy-digital-downloads-pro/easy-digital-downloads.php',
    ];
}

/**
 * Activation: dependency checks, prepare folders, schedule jobs.
 */
function edd_bulk_lite_upload_activation_check_combined() {
    if ( ! function_exists( 'is_plugin_active' ) ) {
        include_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    $is_edd_active = false;
    foreach ( edd_bulk_lite_edd_plugin_files() as $edd_plugin ) {
        if ( is_plugin_active( $edd_plugin ) ) {
            $is_edd_active = true;
            break;
        }
    }
    if ( ! $is_edd_active ) {
        deactivate_plugins( plugin_basename( EDD_BULK_LITE_PLUGIN_FILE ) );
        wp_die(
            'This plugin requires Easy Digital Downloads or Easy Digital Downloads Pro to be installed and active. <a href="' . esc_url( admin_url( 'plugin-install.php?s=Easy+Digital+Downloads&tab=search&type=term' ) ) . '">Click here to install Easy Digital Downloads</a>'
        );
    }

    if ( is_plugin_active( 'edd-bulk-uploader-importer-full/edd-bulk-uploader-importer-full.php' ) ) {
        deactivate_plugins( plugin_basename( EDD_BULK_LITE_PLUGIN_FILE ) );
        wp_die(
            'The Full version of this plugin is already active. The Lite version has not been enabled. <a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">Return to the Plugins page</a>'
        );
    }

    edd_bulk_lite_get_work_dir();
    edd_bulk_lite_schedule_events();
}
register_activation_hook( EDD_BULK_LITE_PLUGIN_FILE, 'edd_bulk_lite_upload_activation_check_combined' );

function edd_bulk_lite_schedule_events() {
    if ( ! wp_next_scheduled( 'edd_bulk_lite_upload_cleanup_cron' ) ) {
        wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'edd_bulk_lite_upload_cleanup_cron' );
    }
}
add_action( 'admin_init', 'edd_bulk_lite_schedule_events' );

function edd_bulk_lite_deactivation_cleanup() {
    wp_clear_scheduled_hook( 'edd_bulk_lite_upload_cleanup_cron' );
}
register_deactivation_hook( EDD_BULK_LITE_PLUGIN_FILE, 'edd_bulk_lite_deactivation_cleanup' );

/**
 * If EDD itself is deactivated, deactivate this plugin too.
 */
function edd_bulk_lite_dependency_check_on_deactivation( $plugin ) {
    if ( ! in_array( $plugin, edd_bulk_lite_edd_plugin_files(), true ) ) {
        return;
    }
    add_action(
        'shutdown',
        function () {
            deactivate_plugins( plugin_basename( EDD_BULK_LITE_PLUGIN_FILE ) );
        }
    );
    add_action(
        'admin_notices',
        function () {
            echo '<div class="notice notice-error is-dismissible"><p><strong>EDD Bulk Uploader &amp; Importer</strong> has been deactivated because Easy Digital Downloads or Easy Digital Downloads Pro is no longer active.</p></div>';
        }
    );
}
add_action( 'deactivated_plugin', 'edd_bulk_lite_dependency_check_on_deactivation' );

add_action(
    'admin_notices',
    function () {
        if ( ! get_option( 'edd_bulk_lite_legacy_replaced' ) || ! current_user_can( 'activate_plugins' ) ) {
            return;
        }
        delete_option( 'edd_bulk_lite_legacy_replaced' );
        echo '<div class="notice notice-success is-dismissible"><p><strong>AO Digital Bulk Uploader</strong> has replaced the older "Bulk Uploader &amp; Importer for Easy Digital Downloads - Lite" plugin and kept all of its settings. You can delete the old plugin from the Plugins page.</p></div>';
    }
);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/admin-page.php';
require_once __DIR__ . '/file-handler.php';
require_once __DIR__ . '/import-items.php';
require_once __DIR__ . '/csv-functions.php';
require_once __DIR__ . '/amazon-s3-functions.php';
require_once __DIR__ . '/protect-existing.php';

/**
 * Admin page hook suffixes the plugin's assets load on.
 */
function edd_bulk_lite_admin_page_hooks() {
    // Filled in as the menu pages are registered (see admin-page.php), so
    // they stay correct whatever the menu titles are.
    return array_values( (array) ( $GLOBALS['edd_bulk_lite_page_hooks'] ?? [] ) );
}

function edd_bulk_lite_upload_enqueue_scripts( $hook ) {
    if ( ! in_array( $hook, edd_bulk_lite_admin_page_hooks(), true ) ) {
        return;
    }

    wp_enqueue_media();
    wp_enqueue_script( 'edd-admin-options-js', plugin_dir_url( EDD_BULK_LITE_PLUGIN_FILE ) . 'assets/js/admin-options.js', [ 'jquery' ], EDD_BULK_LITE_PLUGIN_VERSION, true );
    wp_enqueue_script( 'edd-bulk-upload-js', plugin_dir_url( EDD_BULK_LITE_PLUGIN_FILE ) . 'assets/js/edd-bulk-upload.js', [ 'jquery' ], EDD_BULK_LITE_PLUGIN_VERSION, true );
    wp_enqueue_style( 'edd-bulk-upload-css', plugin_dir_url( EDD_BULK_LITE_PLUGIN_FILE ) . 'assets/css/edd-bulk-upload.css', [], EDD_BULK_LITE_PLUGIN_VERSION );

    $vars = [
        'ajax_url'                                             => admin_url( 'admin-ajax.php' ),
        'nonce'                                                => wp_create_nonce( 'edd_bulk_lite_upload' ),
        'js_debugging'                                         => get_option( 'edd_bulk_lite_uploader_js_debugging', 'off' ),
        'edd_bulk_lite_enable_s3_storage'                      => get_option( 'edd_bulk_lite_enable_s3_storage', 'off' ),
        'edd_bulk_lite_upload_s3_remove_original_after_upload' => get_option( 'edd_bulk_lite_upload_s3_remove_original_after_upload', 'off' ),
        'pluginUrl'                                            => plugins_url( '/', EDD_BULK_LITE_PLUGIN_FILE ),
    ];

    wp_localize_script( 'edd-bulk-upload-js', 'edd_bulk_lite_upload_vars', $vars );
    wp_localize_script( 'edd-admin-options-js', 'edd_bulk_lite_admin_vars', $vars );
}
add_action( 'admin_enqueue_scripts', 'edd_bulk_lite_upload_enqueue_scripts' );
