<?php
/**
 * Shared helpers: debugging, safe paths, protected storage, previews.
 *
 * @package ao-bulk-uploader-for-edd
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Whether PHP debug logging is switched on.
 */
function edd_bulk_lite_debug_enabled() {
    return get_option( 'edd_bulk_lite_uploader_php_debugging' ) === 'on';
}

/**
 * Log only when debugging is on.
 */
function edd_bulk_lite_log( $value ) {
    if ( edd_bulk_lite_debug_enabled() ) {
        edd_bulk_lite_debug_log( $value );
    }
}

/**
 * Writes deny-all rules + an index file into a directory so its contents
 * can't be listed or fetched over HTTP (Apache/LiteSpeed honour .htaccess;
 * the random filenames we use cover nginx).
 */
function edd_bulk_lite_protect_directory( $dir ) {
    $dir = trailingslashit( $dir );
    if ( ! file_exists( $dir ) ) {
        wp_mkdir_p( $dir );
    }
    if ( ! file_exists( $dir . '.htaccess' ) ) {
        @file_put_contents( $dir . '.htaccess', "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
    }
    if ( ! file_exists( $dir . 'index.php' ) ) {
        @file_put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\n" );
    }
}

/**
 * The plugin's private working directory (CSV files, debug log).
 */
function edd_bulk_lite_get_work_dir() {
    $uploads = wp_upload_dir( null, false );
    $dir     = trailingslashit( $uploads['basedir'] ) . 'bulk-edd-upload-import-files/';
    edd_bulk_lite_protect_directory( $dir );
    return $dir;
}

/**
 * Whether original (paid) files are stored in EDD's protected folder.
 */
function edd_bulk_lite_protect_originals_enabled() {
    return get_option( 'edd_bulk_lite_upload_protect_originals', 'on' ) === 'on' && function_exists( 'edd_set_upload_dir' );
}

/**
 * Confirms a URL points at this site's own uploads directory before it's
 * ever used, so endpoints can't be used to make the server fetch arbitrary
 * internal/external URLs (SSRF).
 */
function edd_bulk_lite_upload_is_local_upload_url( $url ) {
    return (bool) edd_bulk_lite_upload_resolve_safe_upload_file( $url );
}

/**
 * Converts a client-supplied uploads URL or absolute filesystem path into a
 * validated absolute path, refusing anything that doesn't resolve to a real
 * file inside the uploads directory.
 */
function edd_bulk_lite_upload_resolve_safe_upload_file( $url_or_path ) {
    if ( empty( $url_or_path ) || ! is_string( $url_or_path ) ) {
        return false;
    }

    $uploads = wp_upload_dir( null, false );
    $baseurl = untrailingslashit( $uploads['baseurl'] );
    $basedir = untrailingslashit( $uploads['basedir'] );

    // Drop any query string / fragment (cache busters, S3 auth etc).
    $url_or_path = preg_replace( '/[?#].*$/', '', $url_or_path );

    $strip_scheme = static function ( $value ) {
        return preg_replace( '#^https?://#i', '', $value );
    };

    if ( strpos( $strip_scheme( $url_or_path ), $strip_scheme( $baseurl ) . '/' ) === 0 ) {
        $relative       = substr( $strip_scheme( $url_or_path ), strlen( $strip_scheme( $baseurl ) ) );
        $candidate_path = $basedir . rawurldecode( $relative );
    } elseif ( strpos( $url_or_path, $basedir . '/' ) === 0 ) {
        $candidate_path = $url_or_path;
    } else {
        return false;
    }

    $real_path    = realpath( $candidate_path );
    $real_basedir = realpath( $basedir );

    if ( $real_path === false || $real_basedir === false || ! is_file( $real_path ) ) {
        return false;
    }
    if ( strpos( $real_path, trailingslashit( $real_basedir ) ) !== 0 ) {
        return false;
    }

    return $real_path;
}

/**
 * Converts an absolute path inside the uploads dir to its public URL.
 */
function edd_bulk_lite_path_to_url( $path ) {
    $uploads = wp_upload_dir( null, false );
    $basedir = untrailingslashit( $uploads['basedir'] );
    if ( strpos( $path, $basedir . '/' ) !== 0 ) {
        return '';
    }
    $relative = substr( $path, strlen( $basedir ) );
    return untrailingslashit( $uploads['baseurl'] ) . implode( '/', array_map( 'rawurlencode', explode( '/', $relative ) ) );
}

/**
 * Public folder that previews (thumbnails, watermarked images, video clips)
 * are written to: the normal dated uploads folder, never EDD's protected one.
 */
function edd_bulk_lite_get_public_preview_dir() {
    $uploads = wp_upload_dir();
    wp_mkdir_p( $uploads['path'] );
    return trailingslashit( $uploads['path'] );
}

/**
 * Creates a public thumbnail (150px) and preview (max 1920px) next to each
 * other in the public uploads folder, using WP_Image_Editor (Imagick or GD),
 * so it works on hosts without the Imagick extension.
 *
 * The files are named "-eddb-thumb" / "-eddb-preview" so they never collide
 * with WordPress's own "-scaled" big-image copies.
 *
 * @return array|false ['thumbnail' => path, 'preview' => path] or false.
 */
function edd_bulk_lite_upload_generate_resized_images( $original_file_path ) {
    $info      = pathinfo( $original_file_path );
    $extension = strtolower( $info['extension'] ?? '' );

    if ( ! in_array( $extension, [ 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif' ], true ) ) {
        edd_bulk_lite_log( "Unsupported file type for resizing: $extension" );
        return false;
    }

    $dir     = edd_bulk_lite_get_public_preview_dir();
    $results = [];
    $sizes   = [
        'thumbnail' => [ 150, 150, '-eddb-thumb' ],
        'preview'   => [ 1920, 1920, '-eddb-preview' ],
    ];

    foreach ( $sizes as $key => $size ) {
        $editor = wp_get_image_editor( $original_file_path );
        if ( is_wp_error( $editor ) ) {
            edd_bulk_lite_log( 'Error generating resized images: ' . $editor->get_error_message() );
            return false;
        }
        $current = $editor->get_size();
        // Never upscale: only resize when the image is larger than the target.
        if ( $current['width'] > $size[0] || $current['height'] > $size[1] ) {
            $editor->resize( $size[0], $size[1], false );
        }
        $filename = wp_unique_filename( $dir, $info['filename'] . $size[2] . '.' . $extension );
        $saved    = $editor->save( $dir . $filename );
        if ( is_wp_error( $saved ) ) {
            edd_bulk_lite_log( 'Error saving resized image: ' . $saved->get_error_message() );
            return false;
        }
        $results[ $key ] = $saved['path'];
    }

    return $results;
}

/**
 * Lite never runs shell commands, so it can't build video preview clips
 * (that needs ffmpeg and is part of the Full version). Videos use the
 * placeholder image instead.
 */
function edd_bulk_lite_upload_generate_video_previews( $video_path ) {
    return [];
}

/**
 * Creates (or reuses) a Media Library attachment for a file that already
 * sits in the uploads directory, without downloading or copying it.
 *
 * @return int|WP_Error Attachment ID.
 */
function edd_bulk_lite_attach_local_file( $path, $parent_id = 0 ) {
    $url      = edd_bulk_lite_path_to_url( $path );
    $existing = $url ? attachment_url_to_postid( $url ) : 0;
    if ( $existing ) {
        if ( $parent_id && ! wp_get_post_parent_id( $existing ) ) {
            wp_update_post( [ 'ID' => $existing, 'post_parent' => $parent_id ] );
        }
        return $existing;
    }

    $filetype = wp_check_filetype( basename( $path ) );
    $id       = wp_insert_attachment(
        [
            'guid'           => $url,
            'post_mime_type' => $filetype['type'],
            'post_title'     => preg_replace( '/\.[^.]+$/', '', basename( $path ) ),
            'post_content'   => '',
            'post_status'    => 'inherit',
        ],
        $path,
        $parent_id,
        true
    );

    if ( ! is_wp_error( $id ) ) {
        require_once ABSPATH . 'wp-admin/includes/image.php';
        wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $path ) );
    }

    return $id;
}

/**
 * Returns the path to the (unguessable, access-restricted) debug log file.
 */
function edd_bulk_lite_upload_get_debug_log_path() {
    $log_suffix = get_option( 'edd_bulk_lite_debug_log_suffix' );
    if ( ! $log_suffix ) {
        $log_suffix = wp_generate_password( 20, false, false );
        update_option( 'edd_bulk_lite_debug_log_suffix', $log_suffix, false );
    }
    return edd_bulk_lite_get_work_dir() . 'edd-bulk-debug-' . $log_suffix . '.log';
}

/**
 * Appends a line to the debug log. Rotates the log at 5 MB so it can't grow
 * without limit.
 */
function edd_bulk_lite_debug_log( $value ) {
    $log_file = edd_bulk_lite_upload_get_debug_log_path();
    $output   = is_scalar( $value ) ? (string) $value : wp_json_encode( $value );

    if ( file_exists( $log_file ) && filesize( $log_file ) > 5 * MB_IN_BYTES ) {
        global $wp_filesystem;
        if ( empty( $wp_filesystem ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }
        $wp_filesystem->move( $log_file, $log_file . '.1', true );
    }

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
    if ( false === @file_put_contents( $log_file, '[' . gmdate( 'Y-m-d H:i:s' ) . '] ' . $output . PHP_EOL, FILE_APPEND | LOCK_EX ) ) {
        error_log( "EDD Bulk Uploader: failed to write to log file {$log_file}" ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- last-resort notice when the plugin's own debug log can't be written.
    }
}

/**
 * Standard nonce + capability gate for every AJAX endpoint.
 */
function edd_bulk_lite_verify_ajax_request() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [ 'message' => 'You are not authorized to perform this action.' ], 403 );
    }
    $nonce = isset( $_POST['edd_bulk_lite_upload_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['edd_bulk_lite_upload_nonce'] ) ) : '';
    if ( ! wp_verify_nonce( $nonce, 'edd_bulk_lite_upload' ) ) {
        wp_send_json_error( [ 'message' => 'Invalid nonce. Please reload the page and try again.' ], 403 );
    }
}

/**
 * Absolute path for a generated CSV, given only its file name. CSVs are
 * always looked up by name inside the private work dir, never by a
 * client-supplied path or URL.
 */
function edd_bulk_lite_csv_path_from_name( $name ) {
    $name = basename( (string) $name );
    if ( ! preg_match( '/^edd_bulk_lite_import_[0-9_]+_[A-Za-z0-9]{12}\.csv$/', $name ) ) {
        return false;
    }
    $path = edd_bulk_lite_get_work_dir() . $name;
    return file_exists( $path ) ? $path : false;
}

/**
 * Daily cleanup: delete generated CSVs older than 7 days.
 */
function edd_bulk_lite_cleanup_old_csvs() {
    $files = glob( edd_bulk_lite_get_work_dir() . 'edd_bulk_lite_import_*.csv' );
    foreach ( (array) $files as $file ) {
        if ( filemtime( $file ) < time() - 7 * DAY_IN_SECONDS ) {
            wp_delete_file( $file );
        }
    }
}
add_action( 'edd_bulk_lite_upload_cleanup_cron', 'edd_bulk_lite_cleanup_old_csvs' );

/**
 * array_filter() callback: true for non-empty CSV cells (null-safe).
 */
function edd_bulk_lite_cell_has_value( $value ) {
    return $value !== null && $value !== '';
}
