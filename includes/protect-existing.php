<?php
/**
 * One-off tool: protect downloads created before 1.0.2.
 *
 * Older versions left the paid original publicly reachable in the normal
 * uploads folder, and for photos over 2560px the product actually delivered
 * a 1920px copy instead of the real original. For each download this plugin
 * created, this tool:
 *
 * - finds the true full-resolution original (WordPress's "original_image"
 *   when the attachment was swapped for a "-scaled" copy),
 * - moves it into EDD's protected folder and points the product's download
 *   file at it (existing purchase links keep working: EDD links by product
 *   and file index, not by URL),
 * - deletes the public un-watermarked copies the old version left behind
 *   (the "-scaled" file and WordPress's resized copies of the original),
 *   but never a file another attachment uses,
 * - for videos, needs ffmpeg so it can build a preview clip to replace the
 *   original in the product's embed; otherwise the video is skipped.
 *
 * Every move is recorded in the `edd_bulk_lite_protect_log` option.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Missing -- every AJAX handler in this file calls edd_bulk_lite_verify_ajax_request() (capability + nonce) before reading $_POST.

/**
 * IDs of downloads created by this plugin (any version).
 */
function edd_bulk_lite_protect_candidate_ids() {
    return get_posts(
        [
            'post_type'      => 'download',
            'post_status'    => [ 'publish', 'draft', 'pending', 'private', 'future' ],
            'meta_key'       => 'edd_bulk_lite_upload_batch',
            'fields'         => 'ids',
            'posts_per_page' => -1,
            'orderby'        => 'ID',
            'order'          => 'ASC',
        ]
    );
}

/**
 * Whether a path is already inside EDD's protected folder.
 */
function edd_bulk_lite_is_in_protected_dir( $path ) {
    $protected = realpath( edd_get_upload_dir() );
    return $protected && strpos( $path, trailingslashit( $protected ) ) === 0;
}

/**
 * Works out what needs doing for one download, without changing anything.
 *
 * @return array List of [ 'index', 'path', 'attachment_id', 'original', 'is_video', 'skip' ].
 */
function edd_bulk_lite_protect_plan_download( $download_id ) {
    $plan  = [];
    $files = edd_get_download_files( $download_id );
    foreach ( (array) $files as $index => $file ) {
        $path = edd_bulk_lite_upload_resolve_safe_upload_file( $file['file'] ?? '' );
        if ( ! $path || edd_bulk_lite_is_in_protected_dir( $path ) ) {
            continue; // Remote (e.g. S3), missing, or already protected.
        }

        $attachment_id = ! empty( $file['attachment_id'] ) ? (int) $file['attachment_id'] : attachment_url_to_postid( $file['file'] );
        $original      = $path;
        if ( $attachment_id && wp_get_original_image_path( $attachment_id ) && file_exists( wp_get_original_image_path( $attachment_id ) ) ) {
            $original = wp_get_original_image_path( $attachment_id );
        }

        $is_video = strpos( (string) wp_check_filetype( $path )['type'], 'video/' ) === 0;
        $plan[]   = [
            'index'         => $index,
            'path'          => $path,
            'attachment_id' => $attachment_id,
            'original'      => $original,
            'is_video'      => $is_video,
            // Moving a video would break the preview embed that plays it, and
            // Lite can't build a replacement clip.
            'skip'          => $is_video ? 'Video left in place: it is also the public preview on the product page. Protecting it needs a separate preview clip.' : '',
        ];
    }
    return $plan;
}

/**
 * Moves a file, falling back to copy + verify + delete across filesystems.
 */
function edd_bulk_lite_move_file( $from, $to ) {
    global $wp_filesystem;
    if ( empty( $wp_filesystem ) ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        WP_Filesystem();
    }
    wp_mkdir_p( dirname( $to ) );
    if ( $wp_filesystem->move( $from, $to ) && file_exists( $to ) ) {
        return true;
    }
    if ( $wp_filesystem->copy( $from, $to ) && filesize( $to ) === filesize( $from ) ) {
        wp_delete_file( $from );
        return true;
    }
    wp_delete_file( $to );
    return false;
}

/**
 * Deletes a public file unless some attachment still uses it.
 */
function edd_bulk_lite_delete_if_unused( $path, $owner_attachment_id ) {
    if ( ! $path || ! file_exists( $path ) || edd_bulk_lite_is_in_protected_dir( $path ) ) {
        return false;
    }
    $user = attachment_url_to_postid( edd_bulk_lite_path_to_url( $path ) );
    if ( $user && $user !== (int) $owner_attachment_id ) {
        return false;
    }
    wp_delete_file( $path );
    return ! file_exists( $path );
}

/**
 * Protects every local download file of one download.
 *
 * @return array [ 'moved' => int, 'skipped' => string[], 'errors' => string[] ]
 */
function edd_bulk_lite_protect_download( $download_id ) {
    $result = [ 'moved' => 0, 'deleted' => 0, 'skipped' => [], 'errors' => [] ];
    $plan   = edd_bulk_lite_protect_plan_download( $download_id );
    if ( ! $plan ) {
        return $result;
    }

    require_once ABSPATH . 'wp-admin/includes/image.php';
    if ( function_exists( 'edd_create_protection_files' ) ) {
        edd_create_protection_files();
    }

    $title   = get_the_title( $download_id );
    $files   = edd_get_download_files( $download_id );
    $content = get_post_field( 'post_content', $download_id );
    $uploads = wp_upload_dir( null, false );
    $log     = get_option( 'edd_bulk_lite_protect_log', [] );
    $log     = is_array( $log ) ? $log : [];

    foreach ( $plan as $item ) {
        if ( $item['skip'] ) {
            $result['skipped'][] = $title . ': ' . $item['skip'];
            continue;
        }

        // Same YYYY/MM sub-folder, inside the protected folder.
        $relative_dir = trim( str_replace( wp_normalize_path( $uploads['basedir'] ), '', wp_normalize_path( dirname( $item['original'] ) ) ), '/' );
        $target_dir   = trailingslashit( edd_get_upload_dir() ) . ( $relative_dir ? $relative_dir . '/' : '' );
        wp_mkdir_p( $target_dir );
        $target = $target_dir . wp_unique_filename( $target_dir, basename( $item['original'] ) );

        $old_meta = $item['attachment_id'] ? wp_get_attachment_metadata( $item['attachment_id'] ) : [];

        if ( ! edd_bulk_lite_move_file( $item['original'], $target ) ) {
            $result['errors'][] = $title . ': could not move ' . basename( $item['original'] );
            continue;
        }

        $old_url = $files[ $item['index'] ]['file'];
        $new_url = edd_bulk_lite_path_to_url( $target );
        $log[]   = [ 'time' => time(), 'download' => $download_id, 'from' => $item['original'], 'to' => $target ];

        if ( $item['attachment_id'] ) {
            // Clean up the public copies of the old attachment: the "-scaled"
            // file (often an un-watermarked 1920px copy) and WP's sub-sizes.
            $old_dir = trailingslashit( dirname( $item['path'] ) );
            foreach ( (array) ( $old_meta['sizes'] ?? [] ) as $size ) {
                if ( ! empty( $size['file'] ) && edd_bulk_lite_delete_if_unused( $old_dir . $size['file'], $item['attachment_id'] ) ) {
                    $result['deleted']++;
                }
            }
            if ( $item['path'] !== $item['original'] && edd_bulk_lite_delete_if_unused( $item['path'], $item['attachment_id'] ) ) {
                $result['deleted']++;
            }

            update_attached_file( $item['attachment_id'], $target );
            add_filter( 'big_image_size_threshold', '__return_false' );
            add_filter( 'intermediate_image_sizes_advanced', '__return_empty_array' );
            $meta = wp_generate_attachment_metadata( $item['attachment_id'], $target );
            remove_filter( 'big_image_size_threshold', '__return_false' );
            remove_filter( 'intermediate_image_sizes_advanced', '__return_empty_array' );
            wp_update_attachment_metadata( $item['attachment_id'], $meta );
            update_post_meta( $item['attachment_id'], '_edd_bulk_file_hash', md5_file( $target ) );
        }

        if ( $item['is_video'] ) {
            $previews = edd_bulk_lite_upload_generate_video_previews( $target );
            if ( ! empty( $previews['preview'] ) ) {
                $content = str_replace( $old_url, edd_bulk_lite_path_to_url( $previews['preview'] ), $content );
            } else {
                // No clip could be made: don't leave the embed pointing at a
                // file that is now protected.
                $content = preg_replace( '/\[stockvideoembed[^\]]*' . preg_quote( $old_url, '/' ) . '[^\]]*\]/', '', $content );
            }
            if ( ! empty( $previews['poster'] ) && ! has_post_thumbnail( $download_id ) ) {
                $poster_id = edd_bulk_lite_attach_local_file( $previews['poster'], $download_id );
                if ( ! is_wp_error( $poster_id ) ) {
                    set_post_thumbnail( $download_id, $poster_id );
                }
            }
        }

        $files[ $item['index'] ]['file']          = $new_url;
        $files[ $item['index'] ]['attachment_id'] = $item['attachment_id'];
        $result['moved']++;
    }

    update_post_meta( $download_id, 'edd_download_files', $files );
    if ( $content !== get_post_field( 'post_content', $download_id ) ) {
        wp_update_post( wp_slash( [ 'ID' => $download_id, 'post_content' => $content ] ) );
    }
    update_option( 'edd_bulk_lite_protect_log', array_slice( $log, -2000 ), false );

    return $result;
}

/**
 * AJAX: scan (dry run). Lists downloads that still have public originals.
 */
function edd_bulk_lite_protect_scan_callback() {
    edd_bulk_lite_verify_ajax_request();
    if ( ! function_exists( 'edd_get_upload_dir' ) ) {
        wp_send_json_error( [ 'message' => 'Easy Digital Downloads is not active.' ] );
    }

    $todo    = [];
    $files   = 0;
    $videos  = 0;
    foreach ( edd_bulk_lite_protect_candidate_ids() as $id ) {
        $plan = edd_bulk_lite_protect_plan_download( $id );
        if ( $plan ) {
            $todo[] = $id;
            $files += count( $plan );
            $videos += count( array_filter( $plan, static fn( $p ) => $p['skip'] !== '' ) );
        }
    }

    wp_send_json_success(
        [
            'download_ids'   => $todo,
            'file_count'     => $files,
            'skipped_videos' => $videos,
        ]
    );
}
add_action( 'wp_ajax_edd_bulk_lite_upload_protect_scan', 'edd_bulk_lite_protect_scan_callback' );

/**
 * AJAX: protect a small batch of downloads.
 */
function edd_bulk_lite_protect_run_callback() {
    edd_bulk_lite_verify_ajax_request();

    $ids = isset( $_POST['download_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['download_ids'] ) ) : [];
    $ids = array_slice( array_filter( $ids ), 0, 5 );

    $total = [ 'moved' => 0, 'deleted' => 0, 'skipped' => [], 'errors' => [] ];
    foreach ( $ids as $id ) {
        // Only downloads this plugin created.
        if ( get_post_type( $id ) !== 'download' || ! get_post_meta( $id, 'edd_bulk_lite_upload_batch', true ) ) {
            continue;
        }
        $r                = edd_bulk_lite_protect_download( $id );
        $total['moved']   += $r['moved'];
        $total['deleted'] += $r['deleted'];
        $total['skipped']  = array_merge( $total['skipped'], $r['skipped'] );
        $total['errors']   = array_merge( $total['errors'], $r['errors'] );
    }
    wp_send_json_success( $total );
}
add_action( 'wp_ajax_edd_bulk_lite_upload_protect_run', 'edd_bulk_lite_protect_run_callback' );
