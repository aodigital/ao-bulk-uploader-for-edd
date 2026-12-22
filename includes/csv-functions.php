<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


/**
 * Prefixes cells that a spreadsheet app would treat as a formula, so
 * opening the CSV in Excel/Sheets can't execute anything (CSV injection).
 * The importer strips the prefix again.
 */
function aobulk_csv_escape_cell( $value ) {
    $value = (string) $value;
    if ( $value !== '' && in_array( $value[0], [ '=', '+', '-', '@', "\t", "\r" ], true ) ) {
        return "'" . $value;
    }
    return $value;
}

/**
 * Builds the import CSV from the rows on the upload screen.
 */
function aobulk_upload_edd_generate_csv_callback() {
    if ( ! isset( $_POST['aobulk_upload_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['aobulk_upload_nonce'] ) ), 'aobulk_upload' ) ) {
        wp_send_json_error( [ 'message' => 'Invalid nonce. Please reload the page and try again.' ], 403 );
    }
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [ 'message' => 'You are not authorized to perform this action.' ], 403 );
    }

    if ( ! isset( $_POST['files'] ) || ! is_array( $_POST['files'] ) ) {
        wp_send_json_error( [ 'message' => 'No files data received.' ] );
    }

    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitised below.
    $uploaded_files = wp_unslash( $_POST['files'] );

    $csv_name = 'aobulk_import_' . gmdate( 'Ymd_His' ) . '_' . wp_generate_password( 12, false, false ) . '.csv';
    $csv_path = aobulk_get_work_dir() . $csv_name;

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
    $handle = fopen( $csv_path, 'w' );
    if ( ! $handle ) {
        aobulk_log( 'Failed to create CSV file at ' . $csv_path );
        wp_send_json_error( [ 'message' => 'Failed to create CSV file.' ] );
    }

    fputcsv( $handle, [ 'post_title', 'image_url', 'download_url', 'download_tag', 'download_category', 'content', 'item_price' ], ',', '"', '' );

    foreach ( $uploaded_files as $file ) {
        if ( ! is_array( $file ) ) {
            continue;
        }
        $tags = sanitize_text_field( $file['tags'] ?? '' );
        $tags = implode( ',', array_filter( array_map( 'trim', explode( ',', $tags ) ) ) );

        $row = [
            sanitize_text_field( $file['title'] ?? '' ),
            esc_url_raw( $file['upload_url'] ?? '' ),
            esc_url_raw( $file['download_url'] ?? '' ),
            $tags,
            sanitize_text_field( $file['category'] ?? '' ),
            wp_kses_post( $file['content'] ?? '' ),
            sanitize_text_field( $file['item_price'] ?? '' ),
        ];
        fputcsv( $handle, array_map( 'aobulk_csv_escape_cell', $row ), ',', '"', '' );
    }
    fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streamed CSV (fgetcsv/fputcsv with byte offsets); WP_Filesystem has no streaming API.

    wp_send_json_success(
        [
            'csv_file'     => $csv_name,
            'download_url' => aobulk_csv_download_url( $csv_name ),
        ]
    );
}
add_action( 'wp_ajax_aobulk_upload_generate_csv', 'aobulk_upload_edd_generate_csv_callback' );

/**
 * Nonce-protected admin URL that streams a generated CSV. The CSV folder
 * itself is not web-accessible.
 */
function aobulk_csv_download_url( $csv_name ) {
    // Not wp_nonce_url(): that HTML-escapes "&" to "&amp;", which breaks the
    // link once it is sent as JSON and set with jQuery .attr().
    return add_query_arg(
        [
            'action'   => 'aobulk_download_csv',
            'file'     => rawurlencode( $csv_name ),
            '_wpnonce' => wp_create_nonce( 'aobulk_download_csv' ),
        ],
        admin_url( 'admin-post.php' )
    );
}

function aobulk_download_csv_handler() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'You are not authorized to perform this action.', 403 );
    }
    check_admin_referer( 'aobulk_download_csv' );

    $name = isset( $_GET['file'] ) ? sanitize_file_name( wp_unslash( $_GET['file'] ) ) : '';
    $path = aobulk_csv_path_from_name( $name );
    if ( ! $path ) {
        wp_die( 'CSV file not found.', 404 );
    }

    nocache_headers();
    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename="' . basename( $path ) . '"' );
    header( 'Content-Length: ' . filesize( $path ) );
    readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
    exit;
}
add_action( 'admin_post_aobulk_download_csv', 'aobulk_download_csv_handler' );

/**
 * Counts data rows in a generated CSV (quoted multi-line fields count once).
 */
function aobulk_upload_edd_count_csv_rows_callback() {
    if ( ! isset( $_POST['aobulk_upload_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['aobulk_upload_nonce'] ) ), 'aobulk_upload' ) ) {
        wp_send_json_error( [ 'message' => 'Invalid nonce. Please reload the page and try again.' ], 403 );
    }
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [ 'message' => 'You are not authorized to perform this action.' ], 403 );
    }

    $csv_name = isset( $_POST['csv_file'] ) ? sanitize_file_name( wp_unslash( $_POST['csv_file'] ) ) : '';
    $csv_path = aobulk_csv_path_from_name( $csv_name );
    if ( ! $csv_path ) {
        wp_send_json_error( [ 'message' => 'CSV file is missing or invalid.' ] );
    }

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
    $handle = fopen( $csv_path, 'r' );
    if ( ! $handle ) {
        wp_send_json_error( [ 'message' => 'Failed to open the CSV file.' ] );
    }

    $total_rows = -1; // Don't count the header.
    while ( ( $row = fgetcsv( $handle, 0, ',', '"', '' ) ) !== false ) {
        if ( count( array_filter( $row, 'aobulk_cell_has_value' ) ) > 0 ) {
            $total_rows++;
        }
    }
    fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streamed CSV (fgetcsv/fputcsv with byte offsets); WP_Filesystem has no streaming API.

    wp_send_json_success( [ 'total_rows' => max( 0, $total_rows ) ] );
}
add_action( 'wp_ajax_aobulk_upload_count_csv_rows', 'aobulk_upload_edd_count_csv_rows_callback' );
