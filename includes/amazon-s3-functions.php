<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


/**
 * Sends an uploaded original to S3 via the EDD Amazon S3 extension, and
 * optionally removes the local original afterwards. Public preview files
 * are never touched.
 */
function aobulk_upload_send_file_to_amazon_s3_callback() {
    if ( ! isset( $_POST['aobulk_upload_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['aobulk_upload_nonce'] ) ), 'aobulk_upload' ) ) {
        wp_send_json_error( [ 'message' => 'Invalid nonce. Please reload the page and try again.' ], 403 );
    }
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [ 'message' => 'You are not authorized to perform this action.' ], 403 );
    }

    $download_url = isset( $_POST['download_url'] ) ? esc_url_raw( wp_unslash( $_POST['download_url'] ) ) : '';
    $file_name    = isset( $_POST['file_name'] ) ? sanitize_file_name( wp_unslash( $_POST['file_name'] ) ) : '';

    if ( empty( $download_url ) || empty( $file_name ) ) {
        aobulk_log( 'S3: missing download_url or file_name.' );
        wp_send_json_error( [ 'message' => 'Missing required file information.' ] );
    }

    $original_path = aobulk_upload_resolve_safe_upload_file( $download_url );
    $attachment_id = $original_path ? attachment_url_to_postid( $download_url ) : 0;

    // Only files this plugin uploaded (they carry its fingerprint) can be
    // sent to S3 and removed afterwards.
    $file_hash = $attachment_id ? (string) get_post_meta( $attachment_id, '_aobulk_file_hash', true ) : '';
    if ( ! $original_path || ! $file_hash ) {
        wp_send_json_error( [ 'message' => 'That file was not uploaded by the bulk uploader.' ] );
    }

    // Use the local file name: WordPress has already made it unique, so two
    // uploads both called IMG_0001.jpg can't overwrite each other in the bucket.
    $file_name = basename( $original_path );

    if ( ! function_exists( 'edd_amazon_s3' ) || ! edd_amazon_s3()->has_api_keys() ) {
        wp_send_json_error( [ 'message' => 'Failed to load EDD Amazon S3 instance or API keys are missing.' ] );
    }

    $bucket_name = edd_get_option( 'edd_amazon_s3_bucket', '' );
    if ( empty( $bucket_name ) ) {
        wp_send_json_error( [ 'message' => 'Amazon S3 bucket is not configured.' ] );
    }

    // Work on a temporary copy read straight from disk (no HTTP loopback).
    if ( ! function_exists( 'wp_tempnam' ) ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }
    $temp_file = wp_tempnam( $file_name );
    if ( ! $temp_file || ! copy( $original_path, $temp_file ) ) {
        wp_send_json_error( [ 'message' => 'Failed to prepare the file for upload.' ] );
    }

    try {
        edd_amazon_s3()->upload_file(
            [
                'file' => $temp_file,
                'name' => $file_name,
                'type' => wp_check_filetype( $file_name )['type'],
            ]
        );
        $s3_url = edd_amazon_s3()->get_s3_url( $bucket_name . '/' . $file_name );
        aobulk_remember_remote_hash( strtok( $s3_url, '?' ), $file_hash );
    } catch ( Exception $e ) {
        wp_delete_file( $temp_file );
        aobulk_log( 'Error uploading to S3: ' . $e->getMessage() );
        wp_send_json_error( [ 'message' => 'Failed to upload the file.', 'error' => $e->getMessage() ] );
    }
    wp_delete_file( $temp_file );

    if ( get_option( 'aobulk_upload_s3_remove_original_after_upload' ) === 'on' ) {
        // Delete exactly the original attachment (and any WP sub-sizes it
        // has). Previews are separate files and are kept.
        wp_delete_attachment( $attachment_id, true );
        aobulk_log( 'Original removed after S3 upload: ' . $original_path );
    }

    wp_send_json_success( [ 'message' => 'File uploaded successfully.', 's3_url' => $s3_url ] );
}
add_action( 'wp_ajax_aobulk_upload_send_file_to_amazon_s3', 'aobulk_upload_send_file_to_amazon_s3_callback' );

/**
 * Remembers the fingerprint of a file sent to S3 (keyed by its URL without
 * the signature), so duplicate detection still works once the local
 * original is removed. Keeps the most recent 5,000 entries.
 */
function aobulk_remember_remote_hash( $url, $hash ) {
    $map         = get_option( 'aobulk_remote_file_hashes', [] );
    $map         = is_array( $map ) ? $map : [];
    $map[ $url ] = $hash;
    if ( count( $map ) > 5000 ) {
        $map = array_slice( $map, -5000, null, true );
    }
    update_option( 'aobulk_remote_file_hashes', $map, false );
}
