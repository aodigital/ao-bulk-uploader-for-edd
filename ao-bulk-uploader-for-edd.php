<?php
/**
 * Plugin Name: AO Digital Bulk Uploader & Importer for Easy Digital Downloads
 * Plugin URI: https://wordpress.org/plugins/ao-bulk-uploader-for-edd/
 * Description: Bulk upload images and videos to create Easy Digital Downloads items quickly, with protected storage for your original files and bulk tools for tags, categories and prices.
 * Text Domain: ao-bulk-uploader-for-edd
 * Version: 1.0.2
 * Author: Adam Langley
 * Author URI: https://aodigital.com.au
 * Requires at least: 6.0.0
 * Requires PHP: 8.0
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * AO Digital Bulk Uploader & Importer for Easy Digital Downloads is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by the Free Software Foundation,
 * either version 2 of the License, or (at your option) any later version.
 *
 * AO Digital Bulk Uploader & Importer for Easy Digital Downloads is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 * See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with this plugin.
 * If not, see <https://www.gnu.org/licenses/>.
 *
 * @package ao-bulk-uploader-for-edd
 * @category Core
 * @author Adam Langley
 */


if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/*
 * Hand-over from the old free plugin (folder "edd-bulk-uploader-importer-lite",
 * distributed before the WordPress.org listing). Both define the same
 * functions, so they must never run together. If the old one is active,
 * switch it off and skip loading for this one request; from the next page
 * load this plugin runs normally with the same settings.
 */
if ( ! function_exists( 'edd_bulk_lite_legacy_handover' ) ) {
    function edd_bulk_lite_legacy_handover() {
        $legacy = 'edd-bulk-uploader-importer-lite/edd-bulk-uploader-importer-lite.php';
        $active = (array) get_option( 'active_plugins', [] );
        $index  = array_search( $legacy, $active, true );
        $loaded = defined( 'EDD_BULK_LITE_PLUGIN_VERSION' ); // Old copy already loaded this request.

        if ( $index === false && ! $loaded ) {
            return false;
        }
        if ( $index !== false ) {
            unset( $active[ $index ] );
            update_option( 'active_plugins', array_values( $active ) );
        }
        update_option( 'edd_bulk_lite_legacy_replaced', 1, false );
        return true;
    }
}
if ( edd_bulk_lite_legacy_handover() ) {
    return;
}

define( 'EDD_BULK_LITE_PLUGIN_VERSION', '1.0.2' );
define( 'EDD_BULK_LITE_PLUGIN_FILE', __FILE__ );

require_once __DIR__ . '/includes/bootstrap.php';
