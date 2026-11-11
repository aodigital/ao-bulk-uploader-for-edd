<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Missing -- every AJAX handler in this file calls edd_bulk_lite_verify_ajax_request() (capability + nonce) before reading $_POST.

/**
 * Prefixes cells that a spreadsheet app would treat as a formula, so
 * opening the CSV in Excel/Sheets can't execute anything (CSV injection).
 * The importer strips the prefix again.
 */
function edd_bulk_lite_csv_escape_cell( $value ) {
    $value = (string) $value;
    if ( $value !== '' && in_array( $value[0], [ '=', '+', '-', '@', "\t", "\r" ], true ) ) {
        return "'" . $value;
    }
    return $value;
}

/**
 * Builds the import CSV from the rows on the upload screen.
 */
function edd_bulk_lite_upload_edd_generate_csv_callback() {
    edd_bulk_lite_verify_ajax_request();

    if ( ! isset( $_POST['files'] ) || ! is_array( $_POST['files'] ) ) {
        wp_send_json_error( [ 'message' => 'No files data received.' ] );
    }

    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitised below.
    $uploaded_files = wp_unslash( $_POST['files'] );

    $csv_name = 'edd_bulk_lite_import_' . gmdate( 'Ymd_His' ) . '_' . wp_generate_password( 12, false, false ) . '.csv';
    $csv_path = edd_bulk_lite_get_work_dir() . $csv_name;

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
    $handle = fopen( $csv_path, 'w' );
    if ( ! $handle ) {
        edd_bulk_lite_log( 'Failed to create CSV file at ' . $csv_path );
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
        fputcsv( $handle, array_map( 'edd_bulk_lite_csv_escape_cell', $row ), ',', '"', '' );
    }
    fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streamed CSV (fgetcsv/fputcsv with byte offsets); WP_Filesystem has no streaming API.

    wp_send_json_success(
        [
            'csv_file'     => $csv_name,
            'download_url' => edd_bulk_lite_csv_download_url( $csv_name ),
        ]
    );
}
add_action( 'wp_ajax_edd_bulk_lite_upload_generate_csv', 'edd_bulk_lite_upload_edd_generate_csv_callback' );

/**
 * Nonce-protected admin URL that streams a generated CSV. The CSV folder
 * itself is not web-accessible.
 */
function edd_bulk_lite_csv_download_url( $csv_name ) {
    // Not wp_nonce_url(): that HTML-escapes "&" to "&amp;", which breaks the
    // link once it is sent as JSON and set with jQuery .attr().
    return add_query_arg(
        [
            'action'   => 'edd_bulk_lite_download_csv',
            'file'     => rawurlencode( $csv_name ),
            '_wpnonce' => wp_create_nonce( 'edd_bulk_lite_download_csv' ),
        ],
        admin_url( 'admin-post.php' )
    );
}

function edd_bulk_lite_download_csv_handler() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'You are not authorized to perform this action.', 403 );
    }
    check_admin_referer( 'edd_bulk_lite_download_csv' );

    $name = isset( $_GET['file'] ) ? sanitize_file_name( wp_unslash( $_GET['file'] ) ) : '';
    $path = edd_bulk_lite_csv_path_from_name( $name );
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
add_action( 'admin_post_edd_bulk_lite_download_csv', 'edd_bulk_lite_download_csv_handler' );

/**
 * Counts data rows in a generated CSV (quoted multi-line fields count once).
 */
function edd_bulk_lite_upload_edd_count_csv_rows_callback() {
    edd_bulk_lite_verify_ajax_request();

    $csv_name = isset( $_POST['csv_file'] ) ? sanitize_file_name( wp_unslash( $_POST['csv_file'] ) ) : '';
    $csv_path = edd_bulk_lite_csv_path_from_name( $csv_name );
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
        if ( count( array_filter( $row, 'edd_bulk_lite_cell_has_value' ) ) > 0 ) {
            $total_rows++;
        }
    }
    fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streamed CSV (fgetcsv/fputcsv with byte offsets); WP_Filesystem has no streaming API.

    wp_send_json_success( [ 'total_rows' => max( 0, $total_rows ) ] );
}
add_action( 'wp_ajax_edd_bulk_lite_upload_count_csv_rows', 'edd_bulk_lite_upload_edd_count_csv_rows_callback' );
