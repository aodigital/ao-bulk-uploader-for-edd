<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


/**
 * Handles one or more uploaded images/videos.
 *
 * - The original (the paid download) is stored in EDD's protected folder
 *   when "Protect original files" is on, so it can't be fetched directly.
 * - WordPress's big-image downscaling is disabled for the original, so the
 *   customer receives the full-resolution file, not a 2560px copy.
 * - Public previews (thumbnail + 1920px preview, or a short video clip and
 *   poster frame) are written to the normal public uploads folder.
 */
function aobulk_upload_handle_file_uploads_callback() {
    if ( ! isset( $_POST['aobulk_upload_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['aobulk_upload_nonce'] ) ), 'aobulk_upload' ) ) {
        wp_send_json_error( [ 'message' => 'Invalid nonce. Please reload the page and try again.' ], 403 );
    }
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [ 'message' => 'You are not authorized to perform this action.' ], 403 );
    }

    if ( empty( $_FILES['edd_files'] ) || ! is_array( $_FILES['edd_files']['name'] ?? null ) ) {
        wp_send_json_error( [ 'message' => 'No files received.' ] );
    }

    if ( ! function_exists( 'wp_handle_upload' ) ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }
    if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
        require_once ABSPATH . 'wp-admin/includes/image.php';
    }

    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- handed to wp_handle_upload() which validates it.
    $uploaded_files = $_FILES['edd_files'];
    $protect        = aobulk_protect_originals_enabled();
    $file_urls      = [];
    $errors         = [];

    if ( $protect && function_exists( 'edd_create_protection_files' ) ) {
        edd_create_protection_files();
    }

    foreach ( array_keys( $uploaded_files['name'] ) as $key ) {
        $file = [
            'name'     => sanitize_file_name( wp_unslash( $uploaded_files['name'][ $key ] ) ),
            'type'     => $uploaded_files['type'][ $key ],
            'tmp_name' => $uploaded_files['tmp_name'][ $key ],
            'error'    => $uploaded_files['error'][ $key ],
            'size'     => $uploaded_files['size'][ $key ],
        ];

        // Only images and videos are accepted, checked on the real file contents.
        $check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'] );
        $mime  = $check['type'] ?: '';
        if ( strpos( $mime, 'image/' ) !== 0 && strpos( $mime, 'video/' ) !== 0 ) {
            $errors[] = $file['name'] . ': only image and video files are allowed.';
            continue;
        }

        if ( $protect ) {
            add_filter( 'upload_dir', 'edd_set_upload_dir' );
        }
        $upload = wp_handle_upload( $file, [ 'test_form' => false ] );
        if ( $protect ) {
            remove_filter( 'upload_dir', 'edd_set_upload_dir' );
        }

        if ( empty( $upload['file'] ) || isset( $upload['error'] ) ) {
            $errors[] = $file['name'] . ': ' . ( $upload['error'] ?? 'upload failed.' );
            aobulk_log( 'File upload failed: ' . ( $upload['error'] ?? 'unknown' ) );
            continue;
        }

        $file_path     = $upload['file'];
        $is_video      = strpos( $upload['type'], 'video/' ) === 0;
        $title         = preg_replace( '/\.[^.]+$/', '', basename( $file_path ) );
        $attachment_id = wp_insert_attachment(
            [
                'guid'           => $upload['url'],
                'post_mime_type' => $upload['type'],
                'post_title'     => $title,
                'post_content'   => '',
                'post_status'    => 'inherit',
            ],
            $file_path,
            0,
            true
        );

        if ( is_wp_error( $attachment_id ) ) {
            wp_delete_file( $file_path );
            $errors[] = $file['name'] . ': failed to add file to the Media Library.';
            continue;
        }

        // Keep the original untouched: no "-scaled" swap, and no sub-sizes
        // inside the protected folder (they'd be unreachable anyway).
        $no_threshold = '__return_false';
        $no_subsizes  = '__return_empty_array';
        add_filter( 'big_image_size_threshold', $no_threshold );
        if ( $protect ) {
            add_filter( 'intermediate_image_sizes_advanced', $no_subsizes );
        }
        $metadata = wp_generate_attachment_metadata( $attachment_id, $file_path );
        remove_filter( 'big_image_size_threshold', $no_threshold );
        remove_filter( 'intermediate_image_sizes_advanced', $no_subsizes );
        wp_update_attachment_metadata( $attachment_id, $metadata );

        $original_url  = $upload['url'];
        $thumbnail_url = '';
        $preview_url   = '';
        $content       = '';
        $previews      = [];

        if ( $is_video ) {
            $previews    = aobulk_upload_generate_video_previews( $file_path );
            $preview_url = isset( $previews['preview'] ) ? aobulk_path_to_url( $previews['preview'] ) : '';
            $poster_url  = isset( $previews['poster'] ) ? aobulk_path_to_url( $previews['poster'] ) : '';
            // Poster frame doubles as thumbnail + featured image.
            $thumbnail_url = $poster_url;

            // Without protection the original itself is the (public) preview,
            // which matches the plugin's previous behaviour.
            if ( ! $preview_url && ! $protect ) {
                $preview_url = $original_url;
            }

            if ( $preview_url ) {
                $length  = $metadata['length_formatted'] ?? '';
                $res     = ( ! empty( $metadata['width'] ) && ! empty( $metadata['height'] ) ) ? $metadata['width'] . 'x' . $metadata['height'] : '';
                $size_mb = round( filesize( $file_path ) / MB_IN_BYTES, 2 );
                $content = sprintf(
                    "[stockvideoembed src='%s' length='%s' size='%s' res='%s']",
                    esc_url_raw( $preview_url ),
                    esc_attr( $length ),
                    esc_attr( $size_mb ),
                    esc_attr( $res )
                );
            }
        } else {
            $previews = aobulk_upload_generate_resized_images( $file_path ) ?: [];
            if ( isset( $previews['thumbnail'] ) ) {
                $thumbnail_url = aobulk_path_to_url( $previews['thumbnail'] );
            }
            if ( isset( $previews['preview'] ) ) {
                $preview_url = aobulk_path_to_url( $previews['preview'] );
            } elseif ( ! $protect ) {
                $preview_url = $original_url;
            }
        }

        // Track the public preview files against the original so they can be
        // found again later (S3 cleanup, batch rollback).
        update_post_meta( $attachment_id, '_aobulk_previews', $previews );
        // Fingerprint used for duplicate detection at import time.
        update_post_meta( $attachment_id, '_aobulk_file_hash', md5_file( $file_path ) );

        $file_urls[] = [
            'attachment_id' => $attachment_id,
            'original'      => $original_url,
            'thumbnail'     => $thumbnail_url,
            'preview'       => $preview_url,
            'protected'     => $protect,
            'type'          => $is_video ? 'video' : 'image',
            'title'         => sanitize_text_field( $title ),
            'content'       => $content,
        ];
    }

    if ( empty( $file_urls ) ) {
        wp_send_json_error( [ 'message' => implode( ' ', $errors ) ?: 'Upload failed.' ] );
    }

    wp_send_json_success( [ 'files' => $file_urls, 'errors' => $errors ] );
}
add_action( 'wp_ajax_aobulk_upload_handle_file_uploads', 'aobulk_upload_handle_file_uploads_callback' );
