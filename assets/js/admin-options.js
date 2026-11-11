jQuery(document).ready(function ($) {
    const testButton = $("#test_google_vision_key");
    const clearButton = $("#clear_google_vision_key");
    const keyInput = $("#google_vision_api_key");
    const autoTaggingToggle = $("#auto_image_tagging");  
    const metadataTaggingToggle = $("#extract_metadata_toggle");
    const autoTitleToggle = $("#auto_image_titles");
    const autoDescriptionToggle = $("#auto_image_description");
    const s3Button = $("#send-to-s3-button"); 
    const uploadTableBody = $("#edd-upload-tbody");
    const s3Toggle = $("#enable_s3_storage");
    const removeOriginalToggle = $("#remove_original_after_upload");
    const removeOriginalWarning = $("#remove-original-warning");
    const generateTagsButton = $("#generate-tags-button");
    const extractMetaTagsButton = $('#extract-metadata-button');
    const generateImportFileButton = $('#edd-generate-import-file');
    const generateTitlesButton = $('#generate-titles-button');
    const generateDescriptionButton = $('#generate-descriptions-button');
    let pendingUploads = 0;
  
    // Save S3 Storage toggle state
    s3Toggle.on("change", function () {
        const isEnabled = $(this).is(":checked") ? "on" : "off";

        // Send the updated value via AJAX
        $.ajax({
            url: ajaxurl,
            type: "POST",
            data: {
                action: "edd_bulk_lite_upload_save_s3_storage_toggle",
                edd_bulk_lite_upload_nonce: edd_bulk_lite_upload_vars.nonce,
                enable_s3_storage: isEnabled,
            },
            success: function (response) {
                if (response.success) {
                    
                } else {
                    alert("Failed to update S3 Storage Setting: " + response.data.message);
                }
            },
            error: function () {
                alert("An error occurred while saving the S3 Storage Setting.");
            },
        });
    });
  
    $("#remove_original_after_upload").on("change", function () {
        const isChecked = $(this).is(":checked") ? "on" : "off";
        $.ajax({
            url: ajaxurl,
            type: "POST",
            data: {
                action: "edd_bulk_lite_upload_save_remove_original_toggle",
                edd_bulk_lite_upload_nonce: edd_bulk_lite_upload_vars.nonce,
                remove_original_after_upload: isChecked,
            },
            success: function (response) {
                if (response.success) {
                    
                } else {
                    alert("Failed to update Remove Original File setting: " + response.data.message);
                }
            },
            error: function () {
                alert("An error occurred while saving the Remove Original File setting.");
            },
        });
    });
  
    $('#enable_php_debugging').on('change', function () {
        const isChecked = $(this).is(':checked') ? 'on' : 'off';

        // Send AJAX request to update the toggle state
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'edd_bulk_lite_upload_update_php_debugging_toggle',
                php_debugging: isChecked,
                edd_bulk_lite_upload_nonce: edd_bulk_lite_upload_vars.nonce
            },
            success: function (response) {

                if (edd_bulk_lite_upload_vars.js_debugging === 'on') console.log('PHP Debugging toggle updated successfully.');
            },
            error: function () {
                alert('Error updating PHP Debugging toggle.');
                console.error('Error updating PHP Debugging toggle.');
            },
        });
    });

    // Handle enabling/disabling JS Console Debugging
    $('#enable_js_console_debugging').on('change', function () {
        const isChecked = $(this).is(':checked') ? 'on' : 'off';

        // Send AJAX request to update the toggle state
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'edd_bulk_lite_upload_update_js_debugging_toggle',
                js_debugging: isChecked,
                edd_bulk_lite_upload_nonce: edd_bulk_lite_upload_vars.nonce
            },
            success: function (response) {

                if (edd_bulk_lite_upload_vars.js_debugging === 'on') console.log('JS Console Debugging toggle updated successfully.');
            },
            error: function () {
                alert('Error updating JS Console Debugging.');
                console.error('Error updating JS Console Debugging toggle.');
            },
        });
    });

    // Handle locking/unlocking the "Remove Original" toggle based on the S3 Storage toggle
    s3Toggle.on("change", function () {
        const isS3Enabled = $(this).is(":checked");

        if (!isS3Enabled) {
            removeOriginalToggle.prop("checked", false).prop("disabled", true);
        } else {
            removeOriginalToggle.prop("disabled", false);
        }
    });

    // Initial toggle state setup
    removeOriginalToggle.prop("disabled", !s3Toggle.is(":checked"));


    // Function to toggle the "Generate Tags" button state
    function toggleGenerateTagsButtonState() {

    }

    // Monitor the file upload count
    $(document).on("uploadStart", function () {
        pendingUploads++;
    });
  
    $(document).on("uploadComplete", function () {
        pendingUploads--;
    });

  

    // Storage & Import settings share one endpoint.
    function saveSetting(setting, value) {
        $.post(ajaxurl, {
            action: 'edd_bulk_lite_upload_save_setting',
            edd_bulk_lite_upload_nonce: edd_bulk_lite_upload_vars.nonce,
            setting: setting,
            value: value
        }).done(function (response) {
            if (!response.success) {
                alert((response.data && response.data.message) || 'Error saving setting.');
            }
        }).fail(function () {
            alert('Error saving setting.');
        });
    }

    $('.edd-bulk-setting-toggle').on('change', function () {
        saveSetting($(this).data('setting'), $(this).is(':checked') ? 'on' : 'off');
    });
    $('.edd-bulk-setting-select').on('change', function () {
        saveSetting($(this).data('setting'), $(this).val());
    });
    // Protect files uploaded before 1.0.2: scan, then process in batches.
    let protectIds = [];
    const $protectStatus = $('#edd-bulk-protect-status');

    $('#edd-bulk-protect-scan').on('click', function () {
        const $btn = $(this).prop('disabled', true);
        $protectStatus.text('Scanning...');
        $.post(ajaxurl, {
            action: 'edd_bulk_lite_upload_protect_scan',
            edd_bulk_lite_upload_nonce: edd_bulk_lite_upload_vars.nonce
        }).done(function (response) {
            if (!response.success) {
                $protectStatus.text(response.data.message || 'Scan failed.');
                return;
            }
            protectIds = response.data.download_ids;
            if (!protectIds.length) {
                $protectStatus.text('Nothing to do: every imported item already uses a protected (or remote) file.');
                $('#edd-bulk-protect-run').hide();
                return;
            }
            let msg = protectIds.length + ' item(s) with ' + response.data.file_count + ' public original file(s) found.';
            if (response.data.skipped_videos) {
                msg += ' ' + response.data.skipped_videos + ' video(s) will be skipped because ffmpeg is not available to make a preview.';
            }
            $protectStatus.text(msg);
            $('#edd-bulk-protect-run').show();
        }).fail(function () {
            $protectStatus.text('Scan failed.');
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });

    $('#edd-bulk-protect-run').on('click', function () {
        if (!protectIds.length || !confirm('Move ' + protectIds.length + ' item(s) to protected storage? Make sure you have a backup.')) {
            return;
        }
        const $btn = $(this).prop('disabled', true);
        const queue = protectIds.slice();
        const total = queue.length;
        const totals = { moved: 0, deleted: 0, skipped: [], errors: [] };

        function next() {
            if (!queue.length) {
                let msg = 'Done. ' + totals.moved + ' file(s) protected, ' + totals.deleted + ' public copies removed.';
                if (totals.skipped.length) { msg += '\n\nSkipped:\n' + totals.skipped.join('\n'); }
                if (totals.errors.length) { msg += '\n\nErrors:\n' + totals.errors.join('\n'); }
                $protectStatus.text(msg.split('\n')[0]);
                alert(msg);
                $btn.hide().prop('disabled', false);
                protectIds = [];
                return;
            }
            const batch = queue.splice(0, 5);
            $protectStatus.text('Protecting... ' + (total - queue.length) + ' of ' + total);
            $.post(ajaxurl, {
                action: 'edd_bulk_lite_upload_protect_run',
                edd_bulk_lite_upload_nonce: edd_bulk_lite_upload_vars.nonce,
                download_ids: batch
            }).done(function (response) {
                if (response.success) {
                    totals.moved += response.data.moved;
                    totals.deleted += response.data.deleted;
                    totals.skipped = totals.skipped.concat(response.data.skipped);
                    totals.errors = totals.errors.concat(response.data.errors);
                } else {
                    totals.errors.push((response.data && response.data.message) || 'A batch failed.');
                }
                next();
            }).fail(function () {
                totals.errors.push('A batch failed (server error). Run Scan again to pick up anything left.');
                next();
            });
        }
        next();
    });

    $(document).on('click', '.edd-bulk-lite-upsell-dismiss', function () {
        $('.edd-bulk-lite-upsell').remove();
        $.post(ajaxurl, {
            action: 'edd_bulk_lite_dismiss_upsell',
            edd_bulk_lite_upload_nonce: edd_bulk_lite_upload_vars.nonce
        });
    });
});
