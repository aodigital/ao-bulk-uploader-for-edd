<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Missing -- every AJAX handler in this file calls edd_bulk_lite_verify_ajax_request() (capability + nonce) before reading $_POST.

function edd_bulk_lite_upload_admin_page() {
    // Add the main menu item
    $GLOBALS['edd_bulk_lite_page_hooks'][] = add_menu_page(
        'AO Bulk Uploader', // Page title
        'AO Bulk Uploader', // Menu title
        'manage_options', // Capability
        'edd-bulk-uploader', // Menu slug
        'edd_bulk_lite_upload_page_content', // Callback function
        'dashicons-upload', // Icon
        58 // Position
    );

    // Add the first submenu item (Dashboard)
    $GLOBALS['edd_bulk_lite_page_hooks'][] = add_submenu_page(
        'edd-bulk-uploader',
        'Dashboard',
        'Dashboard',
        'manage_options',
        'edd-bulk-uploader', 
        'edd_bulk_lite_upload_page_content'
    );
}
add_action('admin_menu', 'edd_bulk_lite_upload_admin_page');

function edd_bulk_lite_upload_page_content() {
    if (
        isset($_SERVER['REQUEST_METHOD']) &&
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        isset($_POST['edd_bulk_lite_form_submit']) &&
        isset($_POST['edd_bulk_lite_nonce']) &&
        wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['edd_bulk_lite_nonce'])), 'edd_bulk_lite_upload')
    ) {
        $message = '';
        $error = false;

        // Sanitize and validate input
        $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
        $subject = sanitize_text_field(wp_unslash($_POST['subject'] ?? ''));
        $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
        $radio = sanitize_text_field(wp_unslash($_POST['radio_select'] ?? ''));
        $message_content = sanitize_textarea_field(wp_unslash($_POST['message'] ?? ''));

        if (!$name || !$subject || !$email || !$radio || !$message_content) {
            $message = "All required fields must be filled out.";
            $error = true;
        } elseif (!is_email($email)) {
            $message = "Please provide a valid email address.";
            $error = true;
        } elseif (!in_array($radio, ['Support Request', 'Feedback & Suggestions', 'Bug Report', 'Other'])) {
            $message = "Invalid selection for the type.";
            $error = true;
        }

        // Handle file upload
        $uploaded_file = isset($_FILES['file_upload']) ? array_map('sanitize_text_field', wp_unslash($_FILES['file_upload'])) : null;

        $file_path = '';

        if ($uploaded_file && $uploaded_file['error'] === UPLOAD_ERR_OK) {
            $allowed_types = ['image/png', 'image/jpeg', 'image/gif', 'video/mp4', 'text/plain', 'application/pdf'];
            $file_type = mime_content_type($uploaded_file['tmp_name']);

            // Validate file type before moving the file
            if (!in_array($file_type, $allowed_types)) {
                $message = "Unsupported file type. Please upload a supported file.";
                $error = true;
            } else {
                // Preserve the original filename and move to uploads directory
                $original_filename = basename($uploaded_file['name']);
                $upload_dir = wp_upload_dir();
                $destination = trailingslashit($upload_dir['path']) . $original_filename;

                if (!function_exists('wp_handle_upload')) {
                    require_once ABSPATH . 'wp-admin/includes/file.php';
                }

                $upload_overrides = ['test_form' => false]; // Disable form field validation as it's not a regular form upload.
                $uploaded_file_data = wp_handle_upload($uploaded_file, $upload_overrides);

                if (isset($uploaded_file_data['file'])) {
                    $file_path = $uploaded_file_data['file']; // Full path to the uploaded file.
                } else {
                    $message = "Failed to process the uploaded file: " . $uploaded_file_data['error'];
                    $error = true;
                }

            }
        }

        // Send email if no errors
        if (!$error) {
            $to = 'hello@aodigital.com.au';
            $subject_line = "AO Bulk Uploader Free ({$radio}) from " . site_url();
            $headers = ['Content-Type: text/html; charset=UTF-8', 'Reply-To: ' . $name . ' <' . $email . '>'];
            $body = "<h3>Details</h3>
                     <p><strong>Name:</strong> {$name}</p>
                     <p><strong>Email:</strong> {$email}</p>
                     <p><strong>Subject:</strong> {$subject}</p>
                     <p><strong>Type:</strong> {$radio}</p>
                     <p><strong>Message:</strong><br>" . nl2br($message_content) . "</p>";

            // Add attachment if exists
            $attachments = $file_path ? [$file_path] : [];

            if (wp_mail($to, $subject_line, $body, $headers, $attachments)) {
                $message = "Message sent successfully, I'll be in touch ASAP if required.";
            } else {
                $message = "Message not sent. Check your WordPress SMTP settings as there may be a problem.";
                $error = true;
            }

            // Delete uploaded file if it exists
            if ($file_path && file_exists($file_path)) {
                wp_delete_file($file_path);
            }
        }
    } 




    
    ?>
    <div class="edd-bulk-intro-container">
        <h1 class="edd-bulk-intro-heading">AO Digital Bulk Uploader &amp; Importer for Easy Digital Downloads</h1>
        <p class="edd-bulk-intro-text">
            This plugin is designed to streamline the process of managing digital products. With powerful tools for bulk uploading images and videos, it allows you to efficiently add or remove tags and categories, update pricing, and process bulk imports to create new download items in your store. 
        </p>
        <p class="edd-bulk-intro-text">
            The plugin also integrates seamlessly with the Amazon S3 extension for Easy Digital Downloads, enabling you to upload digital products directly to your S3 bucket for secure storage and management.
        </p>
        <div class="edd-bulk-intro-buttons">
            <a href="<?php echo esc_url(admin_url('edit.php?post_type=download')); ?>" class="edd-bulk-button">View My Download Items</a>
            <a href="<?php echo esc_url(admin_url('admin.php?page=bulk-upload-image-video')); ?>" class="edd-bulk-button">Bulk Upload Images & Video</a>
            <a href="<?php echo esc_url(admin_url('admin.php?page=bulk-upload-options')); ?>" class="edd-bulk-button">Update Options</a>
        </div>
    </div>


    <?php edd_bulk_lite_upsell_panel(); ?>
    <div class="halfWidthColLeft">
    <div class="edd-plugin-sound-check">
    <h2 class="edd-plugin-sound-check-heading">Plugin Sound Check</h2>
    <p class="edd-plugin-sound-check-description">
        Some of the features in this plugin use extensions or tools that might not be available in many hosting environments, particularly shared hosting.
        To get the best experience, you should be running on a VPS or an environment that allows you to install anything that may be missing.
    </p>

        <div class="edd-sound-check-list">
            <?php
    $memory_to_bytes = static function ( $value ) {
        return wp_convert_hr_to_bytes( (string) $value );
    };
    $checks = [];

    $checks[] = [ version_compare( PHP_VERSION, '8.0', '>=' ), 'PHP version ' . PHP_VERSION . ' is compatible.', 'PHP version ' . PHP_VERSION . ' detected. This plugin requires PHP 8 or higher.' ];

    $memory_limit = ini_get( 'memory_limit' );
    $checks[]     = [ (int) $memory_limit === -1 || $memory_to_bytes( $memory_limit ) >= 256 * MB_IN_BYTES, "Memory limit of $memory_limit is sufficient. Recommended 512M+.", "Memory limit of $memory_limit is low. Recommended 512M+." ];

    $post_max = ini_get( 'post_max_size' );
    $checks[] = [ $memory_to_bytes( $post_max ) >= 128 * MB_IN_BYTES, "post_max_size of $post_max is sufficient. Recommended 256M+.", "post_max_size of $post_max is low. Recommended 256M+." ];

    $upload_max = ini_get( 'upload_max_filesize' );
    $checks[]   = [ $memory_to_bytes( $upload_max ) >= 64 * MB_IN_BYTES, "upload_max_filesize of $upload_max is sufficient.", "upload_max_filesize of $upload_max is low. Adjust based on the size of your files." ];

    $max_exec = (int) ini_get( 'max_execution_time' );
    $checks[] = [ $max_exec === 0 || $max_exec >= 300, "max_execution_time of $max_exec seconds is sufficient.", "max_execution_time of $max_exec seconds is low. Recommended 300+ seconds." ];

    $image_editor = _wp_image_editor_choose( [ 'mime_type' => 'image/jpeg' ] );
    $checks[]     = [ (bool) $image_editor, 'Image library available (' . ( $image_editor === 'WP_Image_Editor_Imagick' ? 'Imagick' : 'GD' ) . ') for preview images.', 'No image library (Imagick or GD) is available. Preview images cannot be created.' ];




    $server   = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
    $is_nginx = stripos( $server, 'nginx' ) !== false;
    $checks[] = [ ! $is_nginx, 'Your web server honours .htaccess, so protected original files are blocked from direct download.', 'Your server runs nginx, which ignores .htaccess. Add a rule denying access to /wp-content/uploads/edd/ so protected original files can\'t be downloaded directly (see the Easy Digital Downloads docs).' ];

    foreach ( $checks as $check ) {
        printf(
            '<div class="edd-sound-check-item %1$s"><span class="check-icon">%2$s</span> %3$s</div>',
            esc_attr( $check[0] ? 'success' : 'fail' ),
            $check[0] ? '&#10003;' : '&#10007;',
            esc_html( $check[0] ? $check[1] : $check[2] )
        );
    }
            ?>
        </div>
    </div>



    </div>
    <div class="halfWidthColRight">
        
        
        <form method="post" enctype="multipart/form-data" action="">
            <?php if (!empty($message)) {
                echo '<div style="margin-bottom: 20px; color: ' . ($error ? 'red' : 'green') . ';">' . esc_html($message) . '</div>';
            }?>
            <h3 class="eddBulkUploadH3" style="max-width: 600px;">Need help?  Get in contact</h3>
            <p>If you need help with anything, want to submit a bug report, suggestions, feedback or a picture or your cat.  You can use the form below.  Just make sure your website is set up to send emails</p>
            <div class="name-email-row">
                <p>
                    <input type="hidden" name="edd_bulk_lite_nonce" value="<?php echo esc_attr(wp_create_nonce('edd_bulk_lite_upload')); ?>">
                    <label for="name">Name (required):</label><br>

                    <input type="text" id="name" name="name" required>
                </p>
                <p>
                    <label for="email">Email (required):</label><br>
                    <input type="email" id="email" name="email" required>
                </p>
            </div>
            <p>
                <label for="subject">Subject (required):</label><br>
                <input type="text" id="subject" name="subject" required>
            </p>
            <p>
                <label>Type (required):</label><br>
                <label><input type="radio" name="radio_select" value="Support Request" required> Support Request</label>
                <label><input type="radio" name="radio_select" value="Feedback & Suggestions" required> Feedback & Suggestions</label>
                <label><input type="radio" name="radio_select" value="Bug Report" required> Bug Report</label>
                <label><input type="radio" name="radio_select" value="Other" required> Other</label>
            </p>
            <p>
                <label for="message">Message (required):</label><br>
                <textarea id="message" name="message" required></textarea>
            </p>
            <p>
                <label for="file_upload">File Upload (optional):</label><br>
                <input type="file" id="file_upload" name="file_upload" accept=".jpg,.jpeg,.png,.gif,.mp4,.txt,.pdf">
            </p>
            <p>
                <button type="submit" name="edd_bulk_lite_form_submit">Submit</button>
            </p>
        </form>

    </div>
    <div class="clearFix"></div>
    <?php
}


// Add submenu item under the main admin page
function edd_bulk_lite_upload_add_uploader_submenu() {
    $GLOBALS['edd_bulk_lite_page_hooks'][] = add_submenu_page(
        'edd-bulk-uploader',
        'Bulk Upload Images & Video',
        'Bulk Upload',         
        'manage_options',                
        'bulk-upload-image-video',         
        'edd_bulk_lite_upload_media_uploader_page'  
    );
}
add_action('admin_menu', 'edd_bulk_lite_upload_add_uploader_submenu');

function edd_bulk_lite_upload_media_uploader_page() {

       ?>
    <div class="eddBulkwrap">
        <h1>Bulk Upload Images &amp; Video</h1>
        
        <?php edd_bulk_lite_upsell_panel(); ?>
        

        <div id="edd-upload-area">
            <div id="edd-drag-drop-area" class="edd-drag-drop-area">
                <p>Drag and drop files here or click the button to upload.</p>
                <label for="edd-file-upload" class="edd-upload-label">Choose Files</label>
                <input type="file" id="edd-file-upload" multiple>
            </div>
        </div>
       
        <div id="eddBulkContentControlsContainer">
            
            <div id="generate-import-button-area">         
                <div id="generate-import-button-form" style="text-align:center;width:auto;margin:auto;">
                    <p>Once all your files are uploaded and you are happy with the content in them, click Proceed to Import.  This will generate a CSV and provide options to either download it or import it.</p>
                    <button id="edd-generate-import-file" class="button button-primary" disabled>
                        Proceed to Import
                    </button>
                </div>
            </div>
            <h3>Bulk Edit Tags, Categories & Prices</h3>
            <table>
            <tr>
                <th>
                    <button type="button" class="removeButtons" id="removeSelectedItems">Remove Seleced Items</button>
                </th>
                <th>
                    <label for="add-tags-input">Add/Remove tags:</label>
                    <input type="text" id="tagsChangeInput" placeholder="Enter tags, separated by commas">
                    <button type="button" id="add-tags-button">Add Tags</button>
                    <button type="button" id="remove-tags-button" class="removeButtons">Remove Tags</button>
                </th>
                <th>
                    <label for="add-category-input">Add/Remove categories: (Parent/Child for child categories)</label>
                    <input type="text" id="categoryChangeinput" placeholder="Enter categories, separated by commas">
                    <button type="button" id="add-category-button">Add Category</button>
                    <button type="button" id="remove-category-button" class="removeButtons" >Remove Category</button>
                </th>
                <th>
                    <label for="bulk-update-prices-input">Bulk update prices:</label>
                    <input type="number" id="bulk-update-prices-input" placeholder="Enter new price" step="0.01" min="0">
                    <button type="button" id="bulk-update-prices-button">Update Prices</button>
                </th>
            </tr>
        </table>
        </div>
        
        
        <table class="edd-upload-list">
            <thead>
                
                <tr>
                    <th><input type="checkbox" id="actionSelectAll" class="bulkActionSelections"></th>
                    <th>Thumbnail</th>
                    <th>Title & Content</th>
                    <th>Tags / Category / Price</th>
                    <th>File URL</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody id="edd-upload-tbody"></tbody>
        </table>


        

    </div>
    <?php

}

// Add submenu item under the main admin page
function edd_bulk_lite_upload_add_options_submenu() {
    $GLOBALS['edd_bulk_lite_page_hooks'][] = add_submenu_page(
        'edd-bulk-uploader',              // Parent slug
        'Bulk Uploader Options',          // Page title
        'Options',                        // Menu title
        'manage_options',                 // Capability
        'bulk-upload-options',          // Menu slug
        'edd_bulk_lite_upload_options_page'  // Callback function
    );
}
add_action('admin_menu', 'edd_bulk_lite_upload_add_options_submenu');

function edd_bulk_lite_upload_options_page() {
    // Check user capabilities
    if (!current_user_can('manage_options')) {
        return;
    }

    $enable_s3_storage = get_option('edd_bulk_lite_enable_s3_storage', 'off');
    $is_edd_s3_active = is_plugin_active('edd-amazon-s3/edd_s3.php');

    ?>
    <div class="eddBulkwrap">
        <h1>Bulk Uploader Options</h1>
        <p>Settings for bulk uploads, storage and importing.</p>
        <?php edd_bulk_lite_upsell_panel(); ?>       
        <form method="post" action="">
            <div class="edd-bulk-option-sections-containers">
                <h2>Basic Settings</h2>
                <div class="halfWidthColLeft">
                    <h3>Debugging Options</h3>
                    <p>IMPORTANT: DO NOT LEAVE ENABLED WHILE NOT DEBUGGING</p>
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="enable_php_debugging">Enable PHP Debugging</label>
                            </th>
                            <td>
                                <label class="switch">
                                    <input
                                        type="checkbox"
                                        id="enable_php_debugging"
                                        name="enable_php_debugging"
                                        <?php echo get_option('edd_bulk_lite_uploader_php_debugging') === 'on' ? 'checked' : ''; ?>
                                    />
                                    <span class="slider round"></span>
                                    
                                </label>
                                
                            </td>
                            <td>
                                <span>Adds comprehensive PHP data logging to debug log</span>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="enable_js_console_debugging">Enable JS Console Debugging</label>
                            </th>
                            <td>
                                <label class="switch">
                                    <input
                                        type="checkbox"
                                        id="enable_js_console_debugging"
                                        name="enable_js_console_debugging"
                                        <?php echo get_option('edd_bulk_lite_uploader_js_debugging') === 'on' ? 'checked' : ''; ?>
                                    />
                                    <span class="slider round"></span>
                                    
                                </label>
                                
                            </td>
                            <td>
                                <span>Adds comprehensive JS data logging to console log</span>
                            </td>
                        </tr>                   
                    </table>
                </div>

                <div class="halfWidthColRight">
                    <h3>Amazon S3 Storage Settings</h3>
                    <p>Requires Amazon S3 Extension installed and enabled</p>
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="enable_s3_storage">Enable S3 Storage Using Existing Settings</label>
                            </th>
                            <td>
                                <label class="switch">
                                    <input
                                        type="checkbox"
                                        id="enable_s3_storage"
                                        name="enable_s3_storage"
                                        <?php echo get_option('edd_bulk_lite_enable_s3_storage') === 'on' ? 'checked' : ''; ?>
                                        <?php echo !$is_edd_s3_active ? 'disabled' : ''; ?>
                                    />
                                    <span class="slider round"></span>
                                </label>
                                
                            </td>
                            <td>
                                <?php if (!$is_edd_s3_active) : ?>
                                    <p style="color: red;">The EDD Amazon S3 plugin is not installed or active. This feature is locked.</p>
                                <?php endif; ?>
                                <?php if ($is_edd_s3_active) : ?>
                                    <span>This feature will upload your original file to S3 once initial upload to WordPress is completed.</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="remove_original_after_upload">Remove Original File from WordPress After Upload</label>
                            </th>
                            <td>
                                <label class="switch">
                                    <input
                                        type="checkbox"
                                        id="remove_original_after_upload"
                                        name="remove_original_after_upload"
                                        <?php echo get_option('edd_bulk_lite_s3_remove_original_after_upload') === 'on' ? 'checked' : ''; ?>
                                        <?php echo get_option('edd_bulk_lite_enable_s3_storage') !== 'on' ? 'disabled' : ''; ?>
                                    />
                                    <span class="slider round"></span>
                                </label>
                                
                            </td>
                            <td>
                                <span>This will remove the original file and all versions that WordPress created aside from the preview/featured image, leaving the original file only in S3</span> 
                            </td>
                        </tr>
                    </table>
                    
                </div>
                <div class="clearFix">&nbsp</div>
                

                
            </div>

            <div class="edd-bulk-option-sections-containers">
                <h2>Storage &amp; Import</h2>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="edd_bulk_protect_originals">Protect original files</label></th>
                        <td>
                            <label class="switch">
                                <input type="checkbox" id="edd_bulk_protect_originals" class="edd-bulk-setting-toggle" data-setting="protect_originals" <?php checked( get_option( 'edd_bulk_lite_upload_protect_originals', 'on' ), 'on' ); ?> />
                                <span class="slider round"></span>
                            </label>
                        </td>
                        <td><span>Stores the full-resolution original (the file customers pay for) in Easy Digital Downloads' protected folder, so it can only be downloaded through a purchase link. Only the thumbnail and preview are public. Strongly recommended.</span></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="edd_bulk_import_status">Status for imported items</label></th>
                        <td>
                            <select id="edd_bulk_import_status" class="edd-bulk-setting-select" data-setting="import_status">
                                <option value="draft" <?php selected( get_option( 'edd_bulk_lite_upload_import_status', 'draft' ), 'draft' ); ?>>Draft</option>
                                <option value="publish" <?php selected( get_option( 'edd_bulk_lite_upload_import_status', 'draft' ), 'publish' ); ?>>Published</option>
                            </select>
                        </td>
                        <td><span>Items with no price are always imported as drafts, so nothing goes live by accident.</span></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="edd_bulk_skip_duplicates">Skip duplicate files</label></th>
                        <td>
                            <label class="switch">
                                <input type="checkbox" id="edd_bulk_skip_duplicates" class="edd-bulk-setting-toggle" data-setting="skip_duplicates" <?php checked( get_option( 'edd_bulk_lite_upload_skip_duplicates', 'on' ), 'on' ); ?> />
                                <span class="slider round"></span>
                            </label>
                        </td>
                        <td><span>When importing, skip any file that is identical to one already sold as a download in your store.</span></td>
                    </tr>
                    <tr>
                        <th scope="row">Protect existing files</th>
                        <td>
                            <button type="button" class="button" id="edd-bulk-protect-scan">Scan</button>
                            <button type="button" class="button button-primary" id="edd-bulk-protect-run" style="display:none;">Protect files</button>
                        </td>
                        <td>
                            <span>Items imported before version 1.0.2 kept their original file in the public uploads folder (and large photos delivered a 1920px copy instead of the original). This moves each original into the protected folder, points the item at the full-resolution file, and removes the public un-watermarked copies. Existing customers' download links keep working. Back up your site first.</span>
                            <p id="edd-bulk-protect-status" aria-live="polite"></p>
                        </td>
                    </tr>
                </table>
            </div>

        </form>           
    </div>

    <?php
}

/**
 * A single, dismissible "what the Full version adds" panel, shown only on
 * this plugin's own pages. Nothing in Lite is locked or disabled; these
 * features simply aren't part of the free plugin.
 */
function edd_bulk_lite_upsell_panel() {
    if ( get_user_meta( get_current_user_id(), 'edd_bulk_lite_upsell_dismissed', true ) ) {
        return;
    }
    ?>
    <div class="notice notice-info edd-bulk-lite-upsell" style="margin:15px 0;padding:12px 15px;">
        <button type="button" class="notice-dismiss edd-bulk-lite-upsell-dismiss"><span class="screen-reader-text">Dismiss this notice.</span></button>
        <p><strong>More in the Full version</strong></p>
        <ul style="list-style:disc;margin-left:20px;">
            <li>Automatic watermarking of preview images (position, size, opacity, tiling)</li>
            <li>Short video preview clips and poster frames</li>
            <li>AI-generated titles, descriptions and tags (OpenAI, optional Google Vision)</li>
            <li>Keyword tags read from your Lightroom / Bridge metadata</li>
            <li>Automatic file renaming</li>
        </ul>
        <p><a href="https://aodigital.com.au/downloads/edd-bulk-uploader-importer-full/" target="_blank" rel="noopener">Learn more about the Full version</a></p>
    </div>
    <?php
}

function edd_bulk_lite_dismiss_upsell_callback() {
    edd_bulk_lite_verify_ajax_request();
    update_user_meta( get_current_user_id(), 'edd_bulk_lite_upsell_dismissed', 1 );
    wp_send_json_success();
}
add_action( 'wp_ajax_edd_bulk_lite_dismiss_upsell', 'edd_bulk_lite_dismiss_upsell_callback' );

require_once __DIR__ . '/admin-page-functions.php';

?>
