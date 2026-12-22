<?php
/**
 * Plugin bootstrap: activation, requirement checks and loading.
 *
 * @package ao-bulk-uploader-for-edd
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Activation: schedule the daily cleanup of generated CSV files.
 */
function aobulk_activate() {
    if ( ! wp_next_scheduled( 'aobulk_upload_cleanup_cron' ) ) {
        wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'aobulk_upload_cleanup_cron' );
    }
}
register_activation_hook( AOBULK_PLUGIN_FILE, 'aobulk_activate' );
// Also covers sites that update without re-activating.
add_action( 'admin_init', 'aobulk_activate' );

function aobulk_deactivation_cleanup() {
    wp_clear_scheduled_hook( 'aobulk_upload_cleanup_cron' );
}
register_deactivation_hook( AOBULK_PLUGIN_FILE, 'aobulk_deactivation_cleanup' );

/**
 * Plugin file of the old free version, distributed before the WordPress.org listing.
 */
function aobulk_legacy_plugin() {
    return 'edd-bulk-uploader-importer-lite/edd-bulk-uploader-importer-lite.php';
}

/**
 * Why the plugin can't run right now, or '' if it can.
 * It never activates or deactivates any plugin; it only pauses itself.
 */
function aobulk_blocked_reason() {
    if ( ! class_exists( 'Easy_Digital_Downloads' ) && ! function_exists( 'EDD' ) ) {
        return 'missing_edd';
    }
    if ( defined( 'EDD_BULK_PLUGIN_VERSION' ) ) {
        return 'full_active';
    }
    return '';
}

/**
 * Loads the plugin once all plugins are loaded, so Easy Digital Downloads
 * (and the Full version, if present) can be detected reliably.
 */
function aobulk_load() {
    if ( aobulk_blocked_reason() !== '' ) {
        return;
    }
    require_once __DIR__ . '/helpers.php';
    require_once __DIR__ . '/admin-page.php';
    require_once __DIR__ . '/file-handler.php';
    require_once __DIR__ . '/import-items.php';
    require_once __DIR__ . '/csv-functions.php';
    require_once __DIR__ . '/amazon-s3-functions.php';
    require_once __DIR__ . '/protect-existing.php';
}
add_action( 'plugins_loaded', 'aobulk_load' );

/**
 * Admin notices for the situations above. Shown only to users who manage
 * plugins, and only on the Plugins screen and this plugin's own pages.
 */
function aobulk_requirement_notices() {
    if ( ! current_user_can( 'activate_plugins' ) ) {
        return;
    }
    $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
    $ours   = $screen && ( $screen->id === 'plugins' || in_array( $screen->id, aobulk_admin_page_hooks(), true ) );
    if ( ! $ours ) {
        return;
    }

    $reason = aobulk_blocked_reason();
    if ( $reason === 'missing_edd' ) {
        printf(
            '<div class="notice notice-error"><p>%s <a href="%s">%s</a></p></div>',
            esc_html__( 'AO Digital Bulk Uploader needs Easy Digital Downloads (or Easy Digital Downloads Pro) to be installed and active.', 'ao-bulk-uploader-for-edd' ),
            esc_url( admin_url( 'plugin-install.php?s=Easy+Digital+Downloads&tab=search&type=term' ) ),
            esc_html__( 'Install Easy Digital Downloads', 'ao-bulk-uploader-for-edd' )
        );
    } elseif ( $reason === 'full_active' ) {
        echo '<div class="notice notice-info"><p>' . esc_html__( 'The Full version of the bulk uploader is active, so this free version is paused. You can deactivate the free version.', 'ao-bulk-uploader-for-edd' ) . '</p></div>';
    }

    $legacy = aobulk_legacy_plugin();
    if ( $reason === '' && is_plugin_active( $legacy ) && current_user_can( 'deactivate_plugin', $legacy ) ) {
        printf(
            '<div class="notice notice-warning"><p>%s <a class="button" href="%s">%s</a></p></div>',
            esc_html__( 'The old "Bulk Uploader & Importer for Easy Digital Downloads - Lite" plugin is still active. Its settings and import history have been copied to AO Digital Bulk Uploader, which replaces it.', 'ao-bulk-uploader-for-edd' ),
            esc_url( wp_nonce_url( admin_url( 'plugins.php?action=deactivate&plugin=' . rawurlencode( $legacy ) ), 'deactivate-plugin_' . $legacy ) ),
            esc_html__( 'Deactivate the old plugin', 'ao-bulk-uploader-for-edd' )
        );
    }
}
add_action( 'admin_notices', 'aobulk_requirement_notices' );

/**
 * Copies settings and import batches from the old free plugin (option and
 * meta names prefixed "edd_bulk_lite_"). Runs once; never deletes old data.
 */
function aobulk_migrate_legacy_data() {
    if ( get_option( 'aobulk_legacy_migrated' ) ) {
        return;
    }
    $map = [
        'edd_bulk_lite_uploader_php_debugging'                 => 'aobulk_uploader_php_debugging',
        'edd_bulk_lite_uploader_js_debugging'                  => 'aobulk_uploader_js_debugging',
        'edd_bulk_lite_enable_s3_storage'                      => 'aobulk_enable_s3_storage',
        'edd_bulk_lite_upload_s3_remove_original_after_upload' => 'aobulk_upload_s3_remove_original_after_upload',
    ];
    foreach ( $map as $old => $new ) {
        $value = get_option( $old, null );
        if ( $value !== null && get_option( $new, null ) === null ) {
            update_option( $new, $value );
        }
    }

    $ids = get_posts(
        [
            'post_type'      => 'download',
            'post_status'    => 'any',
            'fields'         => 'ids',
            'posts_per_page' => -1,
            'meta_key'       => 'edd_bulk_lite_upload_batch', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-off migration.
        ]
    );
    foreach ( $ids as $id ) {
        if ( ! get_post_meta( $id, 'aobulk_upload_batch', true ) ) {
            update_post_meta( $id, 'aobulk_upload_batch', get_post_meta( $id, 'edd_bulk_lite_upload_batch', true ) );
        }
    }

    update_option( 'aobulk_legacy_migrated', 1, false );
}
add_action( 'admin_init', 'aobulk_migrate_legacy_data' );


/**
 * Admin page hook suffixes the plugin's assets load on.
 */
function aobulk_admin_page_hooks() {
    // Filled in as the menu pages are registered (see admin-page.php), so
    // they stay correct whatever the menu titles are.
    return array_values( (array) ( $GLOBALS['aobulk_page_hooks'] ?? [] ) );
}

function aobulk_upload_enqueue_scripts( $hook ) {
    if ( ! in_array( $hook, aobulk_admin_page_hooks(), true ) ) {
        return;
    }

    wp_enqueue_media();
    wp_enqueue_script( 'aobulk-admin-options', plugin_dir_url( AOBULK_PLUGIN_FILE ) . 'assets/js/admin-options.js', [ 'jquery' ], AOBULK_PLUGIN_VERSION, true );
    wp_enqueue_script( 'aobulk-upload', plugin_dir_url( AOBULK_PLUGIN_FILE ) . 'assets/js/edd-bulk-upload.js', [ 'jquery' ], AOBULK_PLUGIN_VERSION, true );
    wp_enqueue_style( 'aobulk-admin', plugin_dir_url( AOBULK_PLUGIN_FILE ) . 'assets/css/edd-bulk-upload.css', [], AOBULK_PLUGIN_VERSION );

    $vars = [
        'ajax_url'                                             => admin_url( 'admin-ajax.php' ),
        'nonce'                                                => wp_create_nonce( 'aobulk_upload' ),
        'js_debugging'                                         => get_option( 'aobulk_uploader_js_debugging', 'off' ),
        'aobulk_enable_s3_storage'                      => get_option( 'aobulk_enable_s3_storage', 'off' ),
        'aobulk_upload_s3_remove_original_after_upload' => get_option( 'aobulk_upload_s3_remove_original_after_upload', 'off' ),
        'pluginUrl'                                            => plugins_url( '/', AOBULK_PLUGIN_FILE ),
    ];

    wp_localize_script( 'aobulk-upload', 'aobulk_upload_vars', $vars );
    wp_localize_script( 'aobulk-admin-options', 'aobulk_admin_vars', $vars );
}
add_action( 'admin_enqueue_scripts', 'aobulk_upload_enqueue_scripts' );
