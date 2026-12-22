<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


/**
 * Reverses the spreadsheet-formula escaping applied when the CSV was written.
 */
function aobulk_csv_unescape_cell( $value ) {
    if ( is_string( $value ) && strlen( $value ) > 1 && $value[0] === "'" && in_array( $value[1], [ '=', '+', '-', '@', "\t", "\r" ], true ) ) {
        return substr( $value, 1 );
    }
    return $value;
}

/**
 * Imports one chunk of rows from a generated CSV.
 *
 * The client passes back the byte position returned by the previous chunk,
 * so each request reads only its own rows instead of re-parsing the file.
 */
function aobulk_upload_confirm_import_callback() {
    if ( ! isset( $_POST['aobulk_upload_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['aobulk_upload_nonce'] ) ), 'aobulk_upload' ) ) {
        wp_send_json_error( [ 'message' => 'Invalid nonce. Please reload the page and try again.' ], 403 );
    }
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [ 'message' => 'You are not authorized to perform this action.' ], 403 );
    }

    $csv_name   = isset( $_POST['csv_file'] ) ? sanitize_file_name( wp_unslash( $_POST['csv_file'] ) ) : '';
    $file_pos   = isset( $_POST['file_pos'] ) ? max( 0, (int) $_POST['file_pos'] ) : 0;
    $chunk_size = isset( $_POST['chunk_size'] ) ? (int) $_POST['chunk_size'] : 5;
    $chunk_size = min( 20, max( 1, $chunk_size ) );
    $batch_id   = isset( $_POST['batch_id'] ) ? sanitize_key( wp_unslash( $_POST['batch_id'] ) ) : '';

    $csv_path = aobulk_csv_path_from_name( $csv_name );
    if ( ! $csv_path ) {
        wp_send_json_error( [ 'message' => 'CSV file is missing or invalid.' ] );
    }

    if ( ! preg_match( '/^aobulk_[a-z0-9_]+$/', $batch_id ) ) {
        $batch_id = 'aobulk_' . gmdate( 'YmdHis' ) . '_' . strtolower( wp_generate_password( 6, false, false ) );
    }

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
    $handle = fopen( $csv_path, 'r' );
    if ( ! $handle ) {
        wp_send_json_error( [ 'message' => 'Failed to open the CSV file.' ] );
    }

    $headers = fgetcsv( $handle, 0, ',', '"', '' );
    if ( ! $headers ) {
        fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streamed CSV (fgetcsv/fputcsv with byte offsets); WP_Filesystem has no streaming API.
        wp_send_json_error( [ 'message' => 'The CSV file has no header row.' ] );
    }
    $headers = array_map( 'trim', $headers );

    if ( $file_pos > 0 ) {
        fseek( $handle, $file_pos );
    }

    $rows = [];
    while ( count( $rows ) < $chunk_size && ( $data = fgetcsv( $handle, 0, ',', '"', '' ) ) !== false ) {
        if ( count( array_filter( $data, 'aobulk_cell_has_value' ) ) === 0 ) {
            continue; // Blank line.
        }
        if ( count( $data ) !== count( $headers ) ) {
            aobulk_log( 'Skipped malformed CSV row (column count mismatch).' );
            continue;
        }
        $rows[] = array_combine( $headers, array_map( 'aobulk_csv_unescape_cell', $data ) );
    }
    $next_pos  = ftell( $handle );
    $completed = feof( $handle ) || fgetcsv( $handle, 0, ',', '"', '' ) === false;
    fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streamed CSV (fgetcsv/fputcsv with byte offsets); WP_Filesystem has no streaming API.

    if ( ! function_exists( 'download_url' ) ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }
    if ( ! function_exists( 'media_sideload_image' ) ) {
        require_once ABSPATH . 'wp-admin/includes/media.php';
    }
    if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
        require_once ABSPATH . 'wp-admin/includes/image.php';
    }

    $default_status = get_option( 'aobulk_upload_import_status', 'draft' ) === 'publish' ? 'publish' : 'draft';
    $skip_duplicates = get_option( 'aobulk_upload_skip_duplicates', 'on' ) === 'on';
    $imported       = 0;
    $warnings       = [];

    foreach ( $rows as $post_data ) {
        $title = sanitize_text_field( $post_data['post_title'] ?? '' );
        if ( $title === '' ) {
            $warnings[] = 'Skipped a row with no title.';
            continue;
        }

        // Skip files that are already sold as a download in the store.
        $download_url_raw = esc_url_raw( $post_data['download_url'] ?? '' );
        $file_hash        = $download_url_raw ? aobulk_get_file_hash( $download_url_raw ) : '';
        if ( $file_hash && $skip_duplicates ) {
            $existing = aobulk_find_download_by_hash( $file_hash );
            if ( $existing ) {
                $warnings[] = sprintf( '%s: skipped, the same file is already in "%s".', $title, get_the_title( $existing ) );
                continue;
            }
        }

        $price_raw     = trim( (string) ( $post_data['item_price'] ?? '' ) );
        $missing_price = $price_raw === '' || ! is_numeric( $price_raw );
        $status        = $missing_price ? 'draft' : $default_status;

        $download_id = wp_insert_post(
            wp_slash(
                [
                    'post_title'   => $title,
                    'post_content' => wp_kses_post( $post_data['content'] ?? '' ),
                    'post_status'  => $status,
                    'post_type'    => 'download',
                    'post_name'    => sanitize_title( str_replace( '.', '-', $title ) ),
                ]
            ),
            true
        );

        if ( is_wp_error( $download_id ) ) {
            $warnings[] = $title . ': ' . $download_id->get_error_message();
            aobulk_log( 'Error creating download: ' . $download_id->get_error_message() );
            continue;
        }

        // Featured image: reuse the preview file already on disk rather than
        // downloading a second copy of it.
        $image_url = esc_url_raw( $post_data['image_url'] ?? '' );
        if ( $image_url ) {
            $local    = aobulk_upload_resolve_safe_upload_file( $image_url );
            $thumb_id = 0;
            if ( $local ) {
                $local_type = (string) wp_check_filetype( $local )['type'];
                if ( strpos( $local_type, 'image/' ) === 0 ) {
                    $thumb_id = aobulk_attach_local_file( $local, $download_id );
                }
            } else {
                $thumb_id = media_sideload_image( $image_url, $download_id, null, 'id' );
            }
            if ( $thumb_id && ! is_wp_error( $thumb_id ) ) {
                set_post_thumbnail( $download_id, $thumb_id );
            }
        }

        if ( ! empty( $post_data['download_tag'] ) ) {
            $tags = array_filter( array_map( 'trim', array_map( 'sanitize_text_field', explode( ',', $post_data['download_tag'] ) ) ) );
            wp_set_object_terms( $download_id, array_values( $tags ), 'download_tag' );
        }

        if ( ! empty( $post_data['download_category'] ) ) {
            $categories = array_filter( array_map( 'trim', array_map( 'sanitize_text_field', explode( ',', $post_data['download_category'] ) ) ) );
            foreach ( $categories as $category ) {
                $parent = 0;
                foreach ( array_filter( array_map( 'trim', explode( '/', $category ) ) ) as $part ) {
                    $term = term_exists( $part, 'download_category', $parent );
                    if ( ! $term ) {
                        $term = wp_insert_term( $part, 'download_category', [ 'parent' => $parent ] );
                    }
                    if ( ! is_wp_error( $term ) ) {
                        $parent = (int) $term['term_id'];
                    }
                }
                if ( $parent > 0 ) {
                    wp_set_object_terms( $download_id, $parent, 'download_category', true );
                }
            }
        }

        if ( $missing_price ) {
            update_post_meta( $download_id, '_aobulk_missing_price', 1 );
            $warnings[] = $title . ': no price set, saved as a draft.';
        } else {
            update_post_meta( $download_id, 'edd_price', edd_sanitize_amount( $price_raw ) );
        }

        $download_url = esc_url_raw( $post_data['download_url'] ?? '' );
        if ( $download_url ) {
            $file_attachment_id = attachment_url_to_postid( $download_url );
            if ( $file_attachment_id ) {
                wp_update_post( [ 'ID' => $file_attachment_id, 'post_parent' => $download_id ] );
            }
            $files   = edd_get_download_files( $download_id );
            $files   = is_array( $files ) ? $files : [];
            $index   = $files ? max( array_keys( $files ) ) + 1 : 1;
            $files[ $index ] = [
                'index'          => $index,
                'attachment_id'  => $file_attachment_id,
                'thumbnail_size' => false,
                'name'           => basename( wp_parse_url( $download_url, PHP_URL_PATH ) ),
                'file'           => $download_url,
                'condition'      => 'all',
            ];
            update_post_meta( $download_id, 'edd_download_files', $files );
        }

        update_post_meta( $download_id, 'aobulk_upload_batch', $batch_id );
        if ( $file_hash ) {
            update_post_meta( $download_id, '_aobulk_file_hash', $file_hash );
        }
        $imported++;
    }

    $redirect = aobulk_batch_view_url( $batch_id );

    wp_send_json_success(
        [
            'file_pos'     => $next_pos,
            'imported'     => $imported,
            'processed'    => count( $rows ),
            'completed'    => $completed,
            'batch_id'     => $batch_id,
            'warnings'     => $warnings,
            'redirect_url' => $completed ? $redirect : '',
        ]
    );
}
add_action( 'wp_ajax_aobulk_upload_confirm_import', 'aobulk_upload_confirm_import_callback' );

/**
 * Link to the Downloads list filtered to one import batch. Carries a nonce,
 * which the filter and notice below verify.
 */
function aobulk_batch_view_url( $batch_id, $extra = [] ) {
    return add_query_arg(
        array_merge(
            [
                'post_type'          => 'download',
                'aobulk_batch'       => $batch_id,
                'aobulk_batch_nonce' => wp_create_nonce( 'aobulk_view_batch' ),
            ],
            $extra
        ),
        admin_url( 'edit.php' )
    );
}

/**
 * The batch ID requested on the Downloads screen, or '' if absent, the nonce
 * is invalid, or the user may not manage the plugin.
 */
function aobulk_requested_batch() {
    if ( empty( $_GET['aobulk_batch'] ) || ! isset( $_GET['aobulk_batch_nonce'] ) ) {
        return '';
    }
    if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['aobulk_batch_nonce'] ) ), 'aobulk_view_batch' ) ) {
        return '';
    }
    if ( ! current_user_can( 'manage_options' ) ) {
        return '';
    }
    return sanitize_key( wp_unslash( $_GET['aobulk_batch'] ) );
}

/**
 * Lets the Downloads list be filtered to a single import batch.
 */
function aobulk_filter_downloads_by_batch( $query ) {
    if ( ! is_admin() || ! $query->is_main_query() || $query->get( 'post_type' ) !== 'download' ) {
        return;
    }
    $batch_id = aobulk_requested_batch();
    if ( $batch_id === '' ) {
        return;
    }
    $query->set( 'meta_key', 'aobulk_upload_batch' ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin-only list filter.
    $query->set( 'meta_value', $batch_id ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- admin-only list filter.
}
add_action( 'pre_get_posts', 'aobulk_filter_downloads_by_batch' );

/**
 * MD5 of a download file: read from the upload's stored fingerprint, or
 * computed from the local file. Remote (e.g. S3) files return ''.
 */
function aobulk_get_file_hash( $download_url ) {
    $attachment_id = attachment_url_to_postid( $download_url );
    if ( $attachment_id ) {
        $hash = get_post_meta( $attachment_id, '_aobulk_file_hash', true );
        if ( $hash ) {
            return $hash;
        }
    }
    $path = aobulk_upload_resolve_safe_upload_file( $download_url );
    if ( $path ) {
        return (string) md5_file( $path );
    }
    // Files moved to S3: look up the fingerprint recorded at upload time.
    $map = get_option( 'aobulk_remote_file_hashes', [] );
    return is_array( $map ) ? (string) ( $map[ strtok( $download_url, '?' ) ] ?? '' ) : '';
}

/**
 * ID of an existing (non-trashed) download with the given file hash, or 0.
 */
function aobulk_find_download_by_hash( $hash ) {
    $ids = get_posts(
        [
            'post_type'      => 'download',
            'post_status'    => [ 'publish', 'draft', 'pending', 'private', 'future' ],
            'meta_key'       => '_aobulk_file_hash', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin-only lookup of one import batch.
            'meta_value'     => $hash, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- admin-only lookup of one import batch.
            'fields'         => 'ids',
            'posts_per_page' => 1,
            'no_found_rows'  => true,
        ]
    );
    return $ids ? (int) $ids[0] : 0;
}

/**
 * Notice on a batch-filtered Downloads list, with a one-click rollback.
 */
function aobulk_batch_admin_notice() {
    $screen   = get_current_screen();
    $batch_id = aobulk_requested_batch();
    if ( ! $screen || $screen->id !== 'edit-download' || $batch_id === '' ) {
        return;
    }
    $count    = count( aobulk_get_batch_download_ids( $batch_id ) );

    if ( isset( $_GET['aobulk_trashed'], $_GET['aobulk_batch_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['aobulk_batch_nonce'] ) ), 'aobulk_view_batch' ) ) {
        printf( '<div class="notice notice-success is-dismissible"><p>%d item(s) from this import were moved to the Trash. You can restore them from the Trash if needed.</p></div>', absint( $_GET['aobulk_trashed'] ) );
    }
    if ( ! $count ) {
        return;
    }

    $missing = get_posts(
        [
            'post_type'      => 'download',
            'post_status'    => 'any',
            'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin-only lookup of one import batch.
                [ 'key' => 'aobulk_upload_batch', 'value' => $batch_id ],
                [ 'key' => '_aobulk_missing_price', 'compare' => 'EXISTS' ],
            ],
            'fields'         => 'ids',
            'posts_per_page' => -1,
        ]
    );

    $rollback_url = wp_nonce_url(
        add_query_arg( [ 'action' => 'aobulk_trash_batch', 'batch' => $batch_id ], admin_url( 'admin-post.php' ) ),
        'aobulk_trash_batch_' . $batch_id
    );
    ?>
    <div class="notice notice-info">
        <p>
            Showing the <?php echo (int) $count; ?> item(s) created by bulk import <code><?php echo esc_html( $batch_id ); ?></code>.
            <?php if ( $missing ) : ?>
                <strong><?php echo count( $missing ); ?> item(s) had no price and were saved as drafts.</strong>
            <?php endif; ?>
        </p>
        <p>
            <a class="button" href="<?php echo esc_url( $rollback_url ); ?>" onclick="return confirm('Move all items from this import to the Trash?');">Move this batch to Trash</a>
        </p>
    </div>
    <?php
}
add_action( 'admin_notices', 'aobulk_batch_admin_notice' );

function aobulk_get_batch_download_ids( $batch_id ) {
    return get_posts(
        [
            'post_type'      => 'download',
            'post_status'    => [ 'publish', 'draft', 'pending', 'private', 'future' ],
            'meta_key'       => 'aobulk_upload_batch', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin-only lookup of one import batch.
            'meta_value'     => $batch_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- admin-only lookup of one import batch.
            'fields'         => 'ids',
            'posts_per_page' => -1,
        ]
    );
}

function aobulk_trash_batch_handler() {
    $batch_id = isset( $_GET['batch'] ) ? sanitize_key( wp_unslash( $_GET['batch'] ) ) : '';
    if ( ! current_user_can( 'manage_options' ) || ! $batch_id ) {
        wp_die( 'You are not authorized to perform this action.', 403 );
    }
    check_admin_referer( 'aobulk_trash_batch_' . $batch_id );

    $trashed = 0;
    foreach ( aobulk_get_batch_download_ids( $batch_id ) as $id ) {
        if ( wp_trash_post( $id ) ) {
            $trashed++;
        }
    }

    wp_safe_redirect( aobulk_batch_view_url( $batch_id, [ 'aobulk_trashed' => $trashed ] ) );
    exit;
}
add_action( 'admin_post_aobulk_trash_batch', 'aobulk_trash_batch_handler' );
