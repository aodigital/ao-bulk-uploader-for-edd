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


/**
 * Simple on/off toggles. Each action maps a POST field to an option.
 */
function aobulk_toggle_definitions() {
    return [
        'aobulk_upload_save_s3_storage_toggle'      => [ 'enable_s3_storage', 'aobulk_enable_s3_storage', 'S3 Storage' ],
        'aobulk_upload_save_remove_original_toggle' => [ 'remove_original_after_upload', 'aobulk_upload_s3_remove_original_after_upload', 'Remove Original File' ],
        'aobulk_upload_update_php_debugging_toggle' => [ 'php_debugging', 'aobulk_uploader_php_debugging', 'PHP Debugging' ],
        'aobulk_upload_update_js_debugging_toggle'  => [ 'js_debugging', 'aobulk_uploader_js_debugging', 'JS Debugging' ],
    ];
}

function aobulk_handle_toggle() {
    if ( ! isset( $_POST['aobulk_upload_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['aobulk_upload_nonce'] ) ), 'aobulk_upload' ) ) {
        wp_send_json_error( [ 'message' => 'Invalid nonce. Please reload the page and try again.' ], 403 );
    }
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [ 'message' => 'You are not authorized to perform this action.' ], 403 );
    }

    $action      = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';
    $definitions = aobulk_toggle_definitions();
    if ( ! isset( $definitions[ $action ] ) ) {
        wp_send_json_error( [ 'message' => 'Unknown setting.' ] );
    }
    [ $field, $option, $label ] = $definitions[ $action ];

    $value = isset( $_POST[ $field ] ) && sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) === 'on' ? 'on' : 'off';
    update_option( $option, $value );

    if ( $option === 'aobulk_enable_s3_storage' && $value === 'off' ) {
        update_option( 'aobulk_upload_s3_remove_original_after_upload', 'off' );
    }

    wp_send_json_success( [ 'message' => $label . ' updated to ' . $value . '.' ] );
}
foreach ( array_keys( aobulk_toggle_definitions() ) as $aobulk_toggle_action ) {
    add_action( 'wp_ajax_' . $aobulk_toggle_action, 'aobulk_handle_toggle' );
}
unset( $aobulk_toggle_action );

/**
 * Generic setting save. Each key has its own validator.
 */
function aobulk_setting_definitions() {
    return [
        'protect_originals' => [ 'aobulk_upload_protect_originals', static fn( $v ) => $v === 'on' ? 'on' : 'off' ],
        'import_status'     => [ 'aobulk_upload_import_status', static fn( $v ) => $v === 'publish' ? 'publish' : 'draft' ],
        'skip_duplicates'   => [ 'aobulk_upload_skip_duplicates', static fn( $v ) => $v === 'on' ? 'on' : 'off' ],
    ];
}

function aobulk_upload_save_setting_callback() {
    if ( ! isset( $_POST['aobulk_upload_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['aobulk_upload_nonce'] ) ), 'aobulk_upload' ) ) {
        wp_send_json_error( [ 'message' => 'Invalid nonce. Please reload the page and try again.' ], 403 );
    }
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [ 'message' => 'You are not authorized to perform this action.' ], 403 );
    }

    $key         = isset( $_POST['setting'] ) ? sanitize_key( wp_unslash( $_POST['setting'] ) ) : '';
    $definitions = aobulk_setting_definitions();
    if ( ! isset( $definitions[ $key ] ) ) {
        wp_send_json_error( [ 'message' => 'Unknown setting.' ] );
    }
    [ $option, $validate ] = $definitions[ $key ];
    $value                 = $validate( isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '' );
    update_option( $option, $value );

    wp_send_json_success( [ 'setting' => $key, 'value' => $value ] );
}
add_action( 'wp_ajax_aobulk_upload_save_setting', 'aobulk_upload_save_setting_callback' );
