<?php
/**
 * Plugin Name: AO Digital Bulk Uploader & Importer for Easy Digital Downloads
 * Plugin URI: https://wordpress.org/plugins/ao-bulk-uploader-for-edd/
 * Description: Bulk upload images and videos to create Easy Digital Downloads items quickly, with protected storage for your original files and bulk tools for tags, categories and prices.
 * Text Domain: ao-bulk-uploader-for-edd
 * Version: 1.0.4
 * Author: Adam Langley
 * Author URI: https://profiles.wordpress.org/aodigitalau/
 * Requires at least: 6.2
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

// There is no "Requires Plugins" header on purpose. The plugin works with Easy Digital Downloads and with
// Easy Digital Downloads (Pro), which has another slug. With the header WordPress refuses to activate the plugin
// on sites that only have Pro. includes/bootstrap.php checks for either one and shows a notice if both are missing.

define( 'AOBULK_PLUGIN_VERSION', '1.0.4' );
define( 'AOBULK_PLUGIN_FILE', __FILE__ );

require_once __DIR__ . '/includes/bootstrap.php';
