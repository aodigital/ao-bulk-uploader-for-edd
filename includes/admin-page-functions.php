<?php
/**
 * AJAX endpoints behind the options page.
 *
 * Shared helpers (safe path resolution, debug log, request verification)
 * live in includes/helpers.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Missing -- every AJAX handler in this file calls edd_bulk_lite_verify_ajax_request() (capability + nonce) before reading $_POST.

/**
 * Simple on/off toggles. Each action maps a POST field to an option.
 */
function edd_bulk_lite_toggle_definitions() {
    return [
        'edd_bulk_lite_upload_save_s3_storage_toggle'      => [ 'enable_s3_storage', 'edd_bulk_lite_enable_s3_storage', 'S3 Storage' ],
        'edd_bulk_lite_upload_save_remove_original_toggle' => [ 'remove_original_after_upload', 'edd_bulk_lite_upload_s3_remove_original_after_upload', 'Remove Original File' ],
        'edd_bulk_lite_upload_update_php_debugging_toggle' => [ 'php_debugging', 'edd_bulk_lite_uploader_php_debugging', 'PHP Debugging' ],
        'edd_bulk_lite_upload_update_js_debugging_toggle'  => [ 'js_debugging', 'edd_bulk_lite_uploader_js_debugging', 'JS Debugging' ],
    ];
}

function edd_bulk_lite_handle_toggle() {
    edd_bulk_lite_verify_ajax_request();

    $action      = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';
    $definitions = edd_bulk_lite_toggle_definitions();
    if ( ! isset( $definitions[ $action ] ) ) {
        wp_send_json_error( [ 'message' => 'Unknown setting.' ] );
    }
    [ $field, $option, $label ] = $definitions[ $action ];

    $value = isset( $_POST[ $field ] ) && sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) === 'on' ? 'on' : 'off';
    update_option( $option, $value );

    if ( $option === 'edd_bulk_lite_enable_s3_storage' && $value === 'off' ) {
        update_option( 'edd_bulk_lite_upload_s3_remove_original_after_upload', 'off' );
    }

    wp_send_json_success( [ 'message' => $label . ' updated to ' . $value . '.' ] );
}
foreach ( array_keys( edd_bulk_lite_toggle_definitions() ) as $edd_bulk_lite_toggle_action ) {
    add_action( 'wp_ajax_' . $edd_bulk_lite_toggle_action, 'edd_bulk_lite_handle_toggle' );
}
unset( $edd_bulk_lite_toggle_action );

/**
 * Generic setting save. Each key has its own validator.
 */
function edd_bulk_lite_setting_definitions() {
    return [
        'protect_originals' => [ 'edd_bulk_lite_upload_protect_originals', static fn( $v ) => $v === 'on' ? 'on' : 'off' ],
        'import_status'     => [ 'edd_bulk_lite_upload_import_status', static fn( $v ) => $v === 'publish' ? 'publish' : 'draft' ],
        'skip_duplicates'   => [ 'edd_bulk_lite_upload_skip_duplicates', static fn( $v ) => $v === 'on' ? 'on' : 'off' ],
    ];
}

function edd_bulk_lite_upload_save_setting_callback() {
    edd_bulk_lite_verify_ajax_request();

    $key         = isset( $_POST['setting'] ) ? sanitize_key( wp_unslash( $_POST['setting'] ) ) : '';
    $definitions = edd_bulk_lite_setting_definitions();
    if ( ! isset( $definitions[ $key ] ) ) {
        wp_send_json_error( [ 'message' => 'Unknown setting.' ] );
    }
    [ $option, $validate ] = $definitions[ $key ];
    $value                 = $validate( isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '' );
    update_option( $option, $value );

    wp_send_json_success( [ 'setting' => $key, 'value' => $value ] );
}
add_action( 'wp_ajax_edd_bulk_lite_upload_save_setting', 'edd_bulk_lite_upload_save_setting_callback' );
