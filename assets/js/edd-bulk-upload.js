/* global edd_bulk_lite_upload_vars, ajaxurl */
function edd_bulk_dbg() {
    if (typeof edd_bulk_lite_upload_vars !== 'undefined' && edd_bulk_lite_upload_vars.js_debugging === 'on') {
        console.log.apply(console, arguments);
    }
}

jQuery(document).ready(function($) {
    
    // Renders a URL as a link using DOM APIs (never HTML strings), so file
    // names and URLs can't inject markup into the admin page.
    function edd_bulk_setLink($container, url, note) {
        $container.empty();
        if (!url) {
            $container.text('Not available');
            return;
        }
        $('<a>', { href: url, target: '_blank', rel: 'noopener' }).text(url).appendTo($container);
        if (note) {
            $('<p>').text(note).appendTo($container);
        }
    }

    let uploadedFiles = []; // Store metadata for uploaded files
    let pendingUploadsMap = new Map(); // Track pending uploads with unique IDs
    let pendingUploads = 0;
    let dropArea = $('#edd-drag-drop-area');

	dropArea.on('dragover', function(event) {
        event.preventDefault();
        dropArea.addClass('drag-over');
    });

    dropArea.on('dragleave', function(event) {
        event.preventDefault();
        dropArea.removeClass('drag-over');
    });

    dropArea.on('drop', function(event) {
        event.preventDefault();
        dropArea.removeClass('drag-over');
        let files = event.originalEvent.dataTransfer.files;
        edd_bulk_lite_upload_handleFileUploads(files);
    });

    $('#edd-file-upload').on('change', function(event) {
        let files = event.target.files;
        edd_bulk_lite_upload_handleFileUploads(files);
    });
	
	var pendingProcesses = 0;
  	var uploadQueue = [];
	var activeUploads = 0;
	var maxSimultaneous = 10; // Limit to 10 simultaneous uploads
    const generateTagsButton = $("#generate-tags-button");
    const extractMetaTagsButton = $('#extract-metadata-button');
    const generateImportFileButton = $('#edd-generate-import-file');
    const generateTitlesButton = $('#generate-titles-button');
    const generateDescriptionButton = $('#generate-descriptions-button');
    const addTagsButton = document.getElementById('add-tags-button');
	const removeTagsButton = document.getElementById('remove-tags-button');
	const addCategoryButton = document.getElementById('add-category-button');
	const removeCategoryButton = document.getElementById('remove-category-button');
	const bulkUpdatePricesButton = document.getElementById('bulk-update-prices-button');
	
	$(document).on('click', '#removeSelectedItems', function () {
		// Check if any checkboxes are selected
		const selectedCheckboxes = $('#edd-upload-tbody .bulkActionSelections:checked').not('#actionSelectAll');
		edd_bulk_dbg('Selected checkboxes:', selectedCheckboxes);

		if (selectedCheckboxes.length === 0) {
			alert('No items selected for removal.');
			return;
		}

		// Prevent multiple popups by checking if one already exists
		if ($('#remove-items-popup').length > 0) { // Use a unique popup ID
			edd_bulk_dbg('Popup already exists.');
			return; // Popup already exists
		}

		// Create the popup HTML with a unique ID
		const popup = $(`
			<div class="edd_bulk_lite_upload_delete_popup_overlay" id="remove-items-popup">
				<div class="edd_bulk_lite_upload_delete_popup">
					<p>Are you sure you want to remove the selected items?</p>
					<button class="edd_bulk_lite_upload_popup_yes">Yes</button>
					<button class="edd_bulk_lite_upload_popup_cancel">Cancel</button>
				</div>
			</div>
		`);
		edd_bulk_dbg('Popup created:', popup);

		// Append the popup to the body
		$('body').append(popup);
		edd_bulk_dbg('Popup appended to body.');

		// Event handler for the 'Yes' button
		popup.find('.edd_bulk_lite_upload_popup_yes').on('click', function () {
			// Iterate over each selected checkbox and remove its corresponding row
			selectedCheckboxes.each(function () {
				var checkboxId = $(this).attr('id'); // e.g., 'actionupload-1734045520982-753'
				var rowId = checkboxId.replace(/^action/, ''); // Remove 'action' prefix to get 'upload-1734045520982-753'
				edd_bulk_dbg('Removing row with ID:', rowId);
				$('#' + rowId).remove(); // Remove the row with the corresponding ID
			});

			// Remove the popup
			popup.remove();
			edd_bulk_dbg('Popup removed after confirmation.');
		});

		// Event handler for the 'Cancel' button
		popup.find('.edd_bulk_lite_upload_popup_cancel').on('click', function () {
			// Remove the popup without taking any action
			popup.remove();
			edd_bulk_dbg('Popup removed after cancellation.');
		});
	});

	if (addTagsButton) {
		addTagsButton.addEventListener('click', function () {
			const newTagsInput = document.getElementById('tagsChangeInput');
			const newTags = newTagsInput ? newTagsInput.value.trim() : '';

			if (!newTagsInput) {
				console.error('Tags input element not found.');
				return;
			}

			if (newTags === '') {
				alert('Please enter some tags to add.');
				return;
			}

			// Select only the checked checkboxes within #edd-upload-tbody, excluding #actionSelectAll
			const selectedCheckboxes = document.querySelectorAll('#edd-upload-tbody .bulkActionSelections:checked:not(#actionSelectAll)');
			edd_bulk_dbg('Selected checkboxes:', selectedCheckboxes);

			if (selectedCheckboxes.length === 0) {
				alert('No items selected for tag addition.');
				return;
			}

			selectedCheckboxes.forEach(function (checkbox) {
				const checkboxId = checkbox.id; // e.g., 'actionupload-1734045520982-753'
				const rowId = checkboxId.replace(/^action/, ''); // 'upload-1734045520982-753'
				const row = document.getElementById(rowId);

				if (row) {
					const tagsInput = row.querySelector('.tags-input');
					if (tagsInput) {
						const existingTags = tagsInput.value.trim();
						if (existingTags) {
							tagsInput.value = `${existingTags}, ${newTags}`;
						} else {
							tagsInput.value = newTags;
						}
						edd_bulk_dbg(`Tags updated for row ID: ${rowId}`);
					} else {
						console.warn(`.tags-input not found in row ID: ${rowId}`);
					}
				} else {
					console.warn(`Row with ID '${rowId}' not found.`);
				}
			});

			newTagsInput.value = '';
			alert('Tags added to selected uploads!');
		});
	}



	if (removeTagsButton) {
		removeTagsButton.addEventListener('click', function () {
			const removeTagsInput = document.getElementById('tagsChangeInput');
			const tagsToRemove = removeTagsInput ? removeTagsInput.value.split(',').map(tag => tag.trim()) : [];

			if (!removeTagsInput) {
				console.error('Tags input element not found.');
				return;
			}

			if (tagsToRemove.length === 0 || tagsToRemove[0] === '') {
				alert('Please enter some tags to remove.');
				return;
			}

			// Select only the checked checkboxes within #edd-upload-tbody, excluding #actionSelectAll
			const selectedCheckboxes = document.querySelectorAll('#edd-upload-tbody .bulkActionSelections:checked:not(#actionSelectAll)');
			edd_bulk_dbg('Selected checkboxes for tag removal:', selectedCheckboxes);

			if (selectedCheckboxes.length === 0) {
				alert('No items selected for tag removal.');
				return;
			}

			selectedCheckboxes.forEach(function (checkbox) {
				const checkboxId = checkbox.id; // e.g., 'actionupload-1734050304203-343'
				const rowId = checkboxId.replace(/^action/, ''); // 'upload-1734050304203-343'
				const row = document.getElementById(rowId);

				if (row) {
					const tagsInput = row.querySelector('.tags-input');
					if (tagsInput) {
						const existingTags = tagsInput.value.split(',').map(tag => tag.trim());
						const updatedTags = existingTags.filter(tag => !tagsToRemove.includes(tag));
						tagsInput.value = updatedTags.join(', ');
						edd_bulk_dbg(`Tags updated for row ID: ${rowId}`);
					} else {
						console.warn(`.tags-input not found in row ID: ${rowId}`);
					}
				} else {
					console.warn(`Row with ID '${rowId}' not found.`);
				}
			});

			removeTagsInput.value = '';

			alert('Tags removed from selected uploads!');
		});
	}

	if (addCategoryButton) {
		addCategoryButton.addEventListener('click', function () {
			const newCategoryInput = document.getElementById('categoryChangeinput');
			const newCategory = newCategoryInput ? newCategoryInput.value.trim() : '';

			if (!newCategoryInput) {
				console.error('Category input element not found.');
				return;
			}

			if (newCategory === '') {
				alert('Please enter some categories to add.');
				return;
			}

			// Select only the checked checkboxes within #edd-upload-tbody, excluding #actionSelectAll
			const selectedCheckboxes = document.querySelectorAll('#edd-upload-tbody .bulkActionSelections:checked:not(#actionSelectAll)');
			edd_bulk_dbg('Selected checkboxes for category addition:', selectedCheckboxes);

			if (selectedCheckboxes.length === 0) {
				alert('No items selected for category addition.');
				return;
			}

			selectedCheckboxes.forEach(function (checkbox) {
				const checkboxId = checkbox.id; // e.g., 'actionupload-1734050304203-343'
				const rowId = checkboxId.replace(/^action/, ''); // 'upload-1734050304203-343'
				const row = document.getElementById(rowId);

				if (row) {
					const categoryInput = row.querySelector('.category-input');
					if (categoryInput) {
						const existingCategory = categoryInput.value.trim();
						if (existingCategory) {
							categoryInput.value = `${existingCategory}, ${newCategory}`;
						} else {
							categoryInput.value = newCategory;
						}
						edd_bulk_dbg(`Category updated for row ID: ${rowId}`);
					} else {
						console.warn(`.category-input not found in row ID: ${rowId}`);
					}
				} else {
					console.warn(`Row with ID '${rowId}' not found.`);
				}
			});

			// Clear the form input after adding categories
			newCategoryInput.value = '';
			alert('Categories added to selected uploads!');
		});
	}


	if (removeCategoryButton) {
		removeCategoryButton.addEventListener('click', function () {
			const removeCategoryInput = document.getElementById('categoryChangeinput');
			const categoriesToRemove = removeCategoryInput ? removeCategoryInput.value.split(',').map(category => category.trim()) : [];

			if (!removeCategoryInput) {
				console.error('Category input element not found.');
				return;
			}

			if (categoriesToRemove.length === 0 || categoriesToRemove[0] === '') {
				alert('Please enter some categories to remove.');
				return;
			}

			// Select only the checked checkboxes within #edd-upload-tbody, excluding #actionSelectAll
			const selectedCheckboxes = document.querySelectorAll('#edd-upload-tbody .bulkActionSelections:checked:not(#actionSelectAll)');
			edd_bulk_dbg('Selected checkboxes for category removal:', selectedCheckboxes);

			if (selectedCheckboxes.length === 0) {
				alert('No items selected for category removal.');
				return;
			}

			selectedCheckboxes.forEach(function (checkbox) {
				const checkboxId = checkbox.id; // e.g., 'actionupload-1734050304203-343'
				const rowId = checkboxId.replace(/^action/, ''); // 'upload-1734050304203-343'
				const row = document.getElementById(rowId);

				if (row) {
					const categoryInput = row.querySelector('.category-input');
					if (categoryInput) {
						const existingCategories = categoryInput.value.split(',').map(category => category.trim());
						const updatedCategories = existingCategories.filter(category => !categoriesToRemove.includes(category));
						categoryInput.value = updatedCategories.join(', ');
						edd_bulk_dbg(`Categories updated for row ID: ${rowId}`);
					} else {
						console.warn(`.category-input not found in row ID: ${rowId}`);
					}
				} else {
					console.warn(`Row with ID '${rowId}' not found.`);
				}
			});

			// Clear the form input after removing categories
			removeCategoryInput.value = '';
			alert('Categories removed from selected uploads!');
		});
	}



	if (bulkUpdatePricesButton) {
		bulkUpdatePricesButton.addEventListener('click', function () {
			const bulkUpdatePricesInput = document.getElementById('bulk-update-prices-input');
			const newPrice = bulkUpdatePricesInput ? parseFloat(bulkUpdatePricesInput.value.trim()) : NaN;

			if (!bulkUpdatePricesInput) {
				console.error('Bulk update prices input element not found.');
				return;
			}

			if (isNaN(newPrice) || newPrice < 0) {
				alert('Please enter a valid positive number for the price.');
				console.warn('Invalid price entered'); 
				return;
			}

			// Select only the checked checkboxes within #edd-upload-tbody, excluding #actionSelectAll
			const selectedCheckboxes = document.querySelectorAll('#edd-upload-tbody .bulkActionSelections:checked:not(#actionSelectAll)');
			edd_bulk_dbg('Selected checkboxes for price update:', selectedCheckboxes);

			if (selectedCheckboxes.length === 0) {
				alert('No items selected for price update.');
				return;
			}

			selectedCheckboxes.forEach(function (checkbox) {
				const checkboxId = checkbox.id; // e.g., 'actionupload-1734050304203-343'
				const rowId = checkboxId.replace(/^action/, ''); // 'upload-1734050304203-343'
				const row = document.getElementById(rowId);

				if (row) {
					const priceInput = row.querySelector('.price-input');
					if (priceInput) {
						priceInput.value = newPrice.toFixed(2);
						edd_bulk_dbg(`Price updated for row ID: ${rowId}`);
					} else {
						console.warn(`.price-input not found in row ID: ${rowId}`);
					}
				} else {
					console.warn(`Row with ID '${rowId}' not found.`);
				}
			});

			// Clear the form input after updating prices
			bulkUpdatePricesInput.value = '';

			alert('Prices updated for selected uploads!');
		});
	}

	
	function edd_bulk_lite_upload_toggleGenerateTagsButtonState() {
		if (pendingUploads > 0 || pendingProcesses > 0) {
			generateImportFileButton.prop("disabled", true);
		} else {
			generateImportFileButton.prop("disabled", false);
		}
	}
    

    function edd_bulk_lite_upload_InitiateS3Upload(originalUrl, newFileName, $currentRow,renamedUrl,fileType,uniqueId,watermarkedUrl) {
        if (edd_bulk_lite_upload_vars.edd_bulk_lite_enable_s3_storage === 'on') {
			pendingProcesses ++;
			edd_bulk_lite_upload_toggleGenerateTagsButtonState()
            $('#edd-generate-import-file').prop('disabled', true);
            $currentRow.find('.upload-status').text('Uploading to S3...').css('color', 'orange');
            if (edd_bulk_lite_upload_vars.js_debugging === 'on') {
                edd_bulk_dbg("S3 storage enabled. Initiating S3 upload for:", newFileName);
                edd_bulk_dbg("Renamed File Name:", newFileName);
                edd_bulk_dbg("Renamed URL:", renamedUrl);
                edd_bulk_dbg("Original URL:", originalUrl);
            }
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'edd_bulk_lite_upload_send_file_to_amazon_s3',
                    edd_bulk_lite_upload_nonce: edd_bulk_lite_upload_vars.nonce,
                    download_url: originalUrl,
                    file_name: newFileName,
                    file_type: fileType,
                },
                success: function (s3Response) {
					pendingProcesses --;
					edd_bulk_lite_upload_toggleGenerateTagsButtonState()
                    if (edd_bulk_lite_upload_vars.js_debugging === 'on') {
                        edd_bulk_dbg("S3 upload response:", s3Response);
                    }
                    if (s3Response.success) {
                        let s3Url = s3Response.data.s3_url.split('?')[0]; // Strip auth string from S3 URL
                        $currentRow.find('.upload-status').text('Uploaded to S3').css('color', 'green');

                        edd_bulk_setLink($currentRow.find('.download-url'), s3Url, 'Stored in S3. EDD generates a signed link for validated downloads.');

                        // Update uploadedFiles with the correct URLs
                        uploadedFiles.push({
                            id: uniqueId,
                            title: $currentRow.find('.title-input').val(),
                            upload_url: watermarkedUrl,
                            download_url: s3Url,
                            tags: $currentRow.find('.tags-input').val(),
                            category: $currentRow.find('.category-input').val(),
                            content: $currentRow.find('.content-input').val() || '',
                            item_price: $currentRow.find('.price-input').val(),
                        });
                        edd_bulk_lite_upload_toggleGenerateTagsButtonState();
                    } else {
                        $currentRow.find('.upload-status').text('Failed to upload to S3').css('color', 'red');
                        if (edd_bulk_lite_upload_vars.js_debugging === 'on') {
                            console.error("S3 upload failed for file:", newFileName, s3Response);
                        }
                        
                    }
                },
                error: function (jqXHR, textStatus, errorThrown) {
					pendingProcesses --;
					edd_bulk_lite_upload_toggleGenerateTagsButtonState()
                    $currentRow.find('.upload-status').text('Failed to upload to S3').css('color', 'red');
                    if (edd_bulk_lite_upload_vars.js_debugging === 'on') {
                        console.error("S3 AJAX error for file:", newFileName, textStatus, errorThrown);
                    }
                    
                },
            });
        } else {
            uploadedFiles.push({
                id: uniqueId,
                title: $currentRow.find('.title-input').val(),
                upload_url: watermarkedUrl,
                download_url: originalUrl,
                tags: $currentRow.find('.tags-input').val(),
                category: $currentRow.find('.category-input').val(),
                content: $currentRow.find('.content-input').val() || '',
                item_price: $currentRow.find('.price-input').val(),
            });
        }
    }

	function edd_bulk_lite_upload_handleUploadCompletion() {
		pendingUploads--;
		edd_bulk_lite_upload_toggleGenerateTagsButtonState();
		if (pendingUploads === 0 && uploadedFiles.length > 0 && pendingProcesses === 0 ) {
			$('#edd-generate-import-file').prop('disabled', false);
		}
	}

	function edd_bulk_lite_upload_handleUploadStart() {
		pendingUploads++;
		edd_bulk_lite_upload_toggleGenerateTagsButtonState();
		$('#edd-generate-import-file').prop('disabled', true);
	}

	function startNextUpload() {
		while (activeUploads < maxSimultaneous && uploadQueue.length > 0  && pendingProcesses < maxSimultaneous) {
			var nextItem = uploadQueue.shift();
			processFileUpload(
				nextItem.file,
				nextItem.uniqueId,
				nextItem.$row,
				nextItem.formData,
				nextItem.newFileName,
				nextItem.renamedFile
			);
		}
	}

	function processFileUpload(file, uniqueId, $row, formData, newFileName, renamedFile) {
		activeUploads++;
		edd_bulk_lite_upload_handleUploadStart();

		// Update row status from 'In Queue' to 'Uploading...'
		$row.find('.upload-status').text('Uploading...').css('color', 'blue');
		$row.find('.thumbnail-column').text('Uploading...').css('color', 'blue');

		$.ajax({
			url: ajaxurl,
			type: 'POST',
			data: formData,
			processData: false,
			contentType: false,
			xhr: function () {
				let xhr = new window.XMLHttpRequest();
				xhr.upload.addEventListener('progress', function (event) {
					if (event.lengthComputable) {
						let percentComplete = (event.loaded / event.total) * 100;
						$row.find('.upload-progress').val(percentComplete);
						if (edd_bulk_lite_upload_vars.js_debugging === 'on') {
							edd_bulk_dbg(`Upload progress for ${newFileName}: ${percentComplete}%`);
						}
					}
				}, false);
				return xhr;
			},
			success: function (response) {
				if (edd_bulk_lite_upload_vars.js_debugging === 'on') {
					edd_bulk_dbg("AJAX success response:", response);
				}

				if (response.success && response.data.files.length > 0) {
					let fileData = response.data.files[0];
					if (edd_bulk_lite_upload_vars.js_debugging === 'on') {
						edd_bulk_dbg("File data received:", fileData);
					}

					if (fileData && fileData.original) {
						let $currentRow = pendingUploadsMap.get(uniqueId).$row;
						const originalUrl = fileData.original;
						const previewUrl = fileData.preview || '';
						const thumbnailUrl = fileData.thumbnail || '';
						const fileType = file.type;

						$currentRow.find('.upload-status').text('Uploaded').css('color', 'green');
						edd_bulk_setLink($currentRow.find('.download-url'), originalUrl, fileData.protected ? 'Stored in the protected folder. Customers get a secure link after purchase.' : '');

						if (fileData.type === 'image') {
							$currentRow.find('.thumbnail-column').empty().append(
								$('<img alt="Thumbnail" style="width: 150px; height: auto;">').attr('src', thumbnailUrl || previewUrl)
							);
							edd_bulk_setLink($currentRow.find('.upload-url'), previewUrl);
							$currentRow.find('.category-input').val('Images');
							edd_bulk_lite_upload_InitiateS3Upload(originalUrl, newFileName, $currentRow, originalUrl, fileType, uniqueId, previewUrl);
						} else {
							const videoPlaceholder = String(edd_bulk_lite_upload_vars.pluginUrl) + 'assets/images/video-placeholder.png';
							$currentRow.find('.thumbnail-column').empty().append(
								$('<img alt="Video preview" style="width: 150px; height: auto;">').attr('src', thumbnailUrl || videoPlaceholder)
							);
							// The poster frame becomes the featured image on import.
							edd_bulk_setLink($currentRow.find('.upload-url'), thumbnailUrl);
							if (fileData.content) {
								$currentRow.find('.content-input').val(fileData.content);
							}
							if (!previewUrl) {
								$currentRow.find('.upload-status').text('Uploaded (video previews use the placeholder image)').css('color', 'orange');
							}
							$currentRow.find('.category-input').val('Videos');
							edd_bulk_lite_upload_InitiateS3Upload(originalUrl, newFileName, $currentRow, originalUrl, fileType, uniqueId, thumbnailUrl);
						}
						uploadedFiles.push(fileData.original);
					} else {
						if (edd_bulk_lite_upload_vars.js_debugging === 'on') {
							console.error("File URL not retrieved for file:", file.name);
						}
						let $currentRow = pendingUploadsMap.get(uniqueId).$row;
						$currentRow.find('.upload-status').text('URL not retrieved').css('color', 'red');
					}
				} else {
					const message = (response.data && response.data.message) ? response.data.message : 'Upload failed';
					pendingUploadsMap.get(uniqueId).$row.find('.upload-status').text(message).css('color', 'red');
				}
			},
			error: function (jqXHR, textStatus, errorThrown) {
				if (edd_bulk_lite_upload_vars.js_debugging === 'on') {
					console.error("AJAX error for file:", file.name, textStatus, errorThrown);
				}
				let $currentRow = pendingUploadsMap.get(uniqueId).$row;
				$currentRow.find('.upload-status').text('Failed').css('color', 'red');
			},
			complete: function () {
				edd_bulk_lite_upload_handleUploadCompletion();
				pendingUploadsMap.delete(uniqueId);
				activeUploads--;

				if (pendingUploadsMap.size === 0 && uploadedFiles.length > 0) {
					if (edd_bulk_lite_upload_vars.js_debugging === 'on') {
						edd_bulk_dbg('All uploads completed. Buttons are now enabled.');
					}
					$('#edd-generate-import-file').prop('disabled', false);
				}

				// Attempt to start another upload
				startNextUpload();
			}
		});
	}

	// Main function to handle file uploads with queuing
	function edd_bulk_lite_upload_handleFileUploads(files) {
		if (edd_bulk_lite_upload_vars.js_debugging === 'on') {
			edd_bulk_dbg("edd_bulk_lite_upload_vars: ", edd_bulk_lite_upload_vars);
			edd_bulk_dbg("Starting file upload process...", files);
		}

		// Disable the import file button while processing
		$('#edd-generate-import-file').prop('disabled', true);

		$.each(files, function (index, file) {
			if (!file.type.startsWith('image/') && !file.type.startsWith('video/')) {
				if (edd_bulk_lite_upload_vars.js_debugging === 'on') {
					console.error("Invalid file type for file:", file.name);
				}
				alert(`Invalid file type: ${file.name}. Only images and videos are allowed.`);
				return true;
			}
			if (edd_bulk_lite_upload_vars.js_debugging === 'on') {
				edd_bulk_dbg(`Processing file ${index + 1} of ${files.length}:`, file);
				edd_bulk_dbg(edd_bulk_lite_upload_vars);
			}

			let formData = new FormData();
			let newFileName = file.name;
			let renamedFile = new File([file], newFileName, { type: file.type });

			// Generate unique ID
			let uniqueId = `upload-${Date.now()}-${Math.floor(Math.random() * 1000)}`;
			if (edd_bulk_lite_upload_vars.js_debugging === 'on') {
				edd_bulk_dbg(`Generated unique ID: ${uniqueId}`);
			}

			const processedFileName = (newFileName || '').toString().replace(/\./g, '_'); 
			let $row = $('<tr>').attr({ 'data-upload-id': uniqueId, id: uniqueId, 'data-type': file.type.startsWith('video/') ? 'video' : 'image' });

			$('<td>').append(
				$('<div class="action-container">').append(
					$('<input type="checkbox" class="bulkActionSelections">').attr({ name: 'action' + uniqueId, id: 'action' + uniqueId })
				)
			).appendTo($row);

			$('<td class="thumbnail-column">').append($('<span>').text('In Queue...')).appendTo($row);

			$('<td>')
				.append($('<h5>').text('Title'))
				.append($('<input type="text" class="title-input">').val(processedFileName))
				.append('<br/>')
				.append($('<h5>').text('Content (Description)'))
				.append($('<textarea rows="7" cols="50" class="content-input" placeholder="Add content description..."></textarea>'))
				.appendTo($row);

			$('<td>')
				.append($('<h5>').text('Tags'))
				.append($('<textarea rows="3" cols="50" class="tags-input" placeholder="Add tags, (comma-separated)"></textarea>'))
				.append('<br/>')
				.append($('<h5>').text('Categories'))
				.append($('<input type="text" class="category-input" placeholder="Add categories, (comma-separated)">'))
				.append('<br/>')
				.append($('<h5>').text('Price'))
				.append($('<input type="text" class="price-input" placeholder="Enter price">'))
				.appendTo($row);

			const $urls = $('<td class="file-url">');
			$urls.append($('<div>').append($('<span>').text('Preview URL: ')).append($('<span class="upload-url">').text('URL not available yet')));
			$urls.append($('<div>').append($('<span>').text('Download URL: ')).append($('<span class="download-url">').text('URL not available yet')));
			$urls.appendTo($row);

			$('<td>')
				.append($('<span class="upload-status">').text('In Queue'))
				.append('<progress value="0" max="100" class="upload-progress"></progress>')
				.appendTo($row);

			$('#edd-upload-tbody').append($row);
			if (edd_bulk_lite_upload_vars.js_debugging === 'on') {
				edd_bulk_dbg("Added new row for file:", file.name);
			}

			pendingUploadsMap.set(uniqueId, {
				file: file,
				$row: $row,
			});

			formData.append('edd_files[]', renamedFile); 
			formData.append('action', 'edd_bulk_lite_upload_handle_file_uploads');
			formData.append('edd_bulk_lite_upload_nonce', edd_bulk_lite_upload_vars.nonce);

			if (edd_bulk_lite_upload_vars.js_debugging === 'on') {
				edd_bulk_dbg("Inspecting FormData before queuing:");
				for (let pair of formData.entries()) {
					edd_bulk_dbg(`${pair[0]}: ${pair[1]}`);
				}
			}

			// Add to upload queue instead of sending immediately
			uploadQueue.push({
				file: file,
				uniqueId: uniqueId,
				$row: $row,
				formData: formData,
				newFileName: newFileName,
				renamedFile: renamedFile
			});
		});

		// Try to start some uploads
		startNextUpload();
	}
    
    $('#edd-generate-import-file').on('click', function() {
        uploadedFiles = [];
        let skipped = 0;
        $('#edd-upload-tbody tr').each(function() {
            let $row = $(this);
            let downloadUrl = $row.find('.download-url a').attr('href');
            if (!downloadUrl || $row.hasClass('edd-bulk-row-error')) {
                skipped++;
                return;
            }
            uploadedFiles.push({
                title: $row.find('.title-input').val() || '',
                upload_url: $row.find('.upload-url a').attr('href') || '',
                download_url: downloadUrl,
                tags: $row.find('.tags-input').val() || '',
                category: $row.find('.category-input').val() || '',
                content: $row.find('.content-input').val() || '',
                item_price: $row.find('.price-input').val() || '',
            });
        });

        if (uploadedFiles.length === 0) {
            alert('No files uploaded for bulk import.');
            return;
        }
        if (skipped > 0 && !confirm(skipped + ' row(s) failed to upload or watermark and will be left out of the import. Continue?')) {
            return;
        }

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'edd_bulk_lite_upload_generate_csv',
                edd_bulk_lite_upload_nonce: edd_bulk_lite_upload_vars.nonce,
                files: uploadedFiles,
            },
            success: function(response) {
                if (response.success) {
                    edd_bulk_lite_upload_showCSVActionArea(response.data.csv_file, response.data.download_url);
                } else {
                    alert('Failed to generate CSV: ' + ((response.data && response.data.message) || 'unknown error'));
                }
            },
            error: function() {
                alert('An error occurred while generating the CSV.');
            }
        });
    });

    function edd_bulk_lite_upload_showCSVActionArea(csvFile, downloadUrl) {
        $('#edd-csv-action-content').remove();
        $('#edd-generate-import-file').text('Regenerate CSV');

        const $area = $('<div id="edd-csv-action-content" class="edd-csv-action-content">');
        $('<h2>').text('CSV Generated Successfully').appendTo($area);
        $('<p>').text('The import CSV is ready. You can download it to review, or import it now.').appendTo($area);
        const $buttons = $('<div class="edd-action-buttons">').appendTo($area);
        $('<a class="button button-primary">').attr('href', downloadUrl).text('Download CSV').appendTo($buttons);
        $('<button type="button" id="edd-proceed-to-import" class="button button-secondary">').text('Proceed to Import').appendTo($buttons);
        $('#generate-import-button-area').append($area);

        $('#edd-proceed-to-import').on('click', function () {
            if (!confirm('All items in the CSV will now be imported as new items. Do you want to proceed?')) {
                return;
            }
            edd_bulk_lite_upload_runImport(csvFile);
        });
    }

    function edd_bulk_lite_upload_runImport(csvFile) {
        const chunkSize = 5;
        let filePos = 0;
        let batchId = '';
        let processed = 0;
        let totalItems = 0;
        let warnings = [];

        showLoadingModal('Calculating total items...');

        $.post(ajaxurl, {
            action: 'edd_bulk_lite_upload_count_csv_rows',
            edd_bulk_lite_upload_nonce: edd_bulk_lite_upload_vars.nonce,
            csv_file: csvFile,
        }).done(function (response) {
            if (!response.success) {
                fail('Failed to count rows: ' + response.data.message);
                return;
            }
            totalItems = response.data.total_rows;
            updateLoadingModal();
            processNextChunk();
        }).fail(function () {
            fail('An error occurred while counting rows.');
        });

        function processNextChunk() {
            $.post(ajaxurl, {
                action: 'edd_bulk_lite_upload_confirm_import',
                edd_bulk_lite_upload_nonce: edd_bulk_lite_upload_vars.nonce,
                csv_file: csvFile,
                file_pos: filePos,
                batch_id: batchId,
                chunk_size: chunkSize,
            }).done(function (response) {
                if (!response.success) {
                    fail('Failed to import: ' + response.data.message);
                    return;
                }
                filePos = response.data.file_pos;
                batchId = response.data.batch_id;
                processed += response.data.processed;
                warnings = warnings.concat(response.data.warnings || []);
                updateLoadingModal();

                if (response.data.completed) {
                    $('#loading-modal-message').text('Import completed.');
                    if (warnings.length) {
                        alert('Import finished with notes:\n\n' + warnings.join('\n'));
                    }
                    window.location.href = response.data.redirect_url;
                } else {
                    processNextChunk();
                }
            }).fail(function () {
                if (confirm('A batch failed to import (the server may have timed out). Items imported so far are kept.\n\nRetry from where it stopped?')) {
                    processNextChunk();
                } else {
                    fail('Import stopped. Items imported so far are kept; you can find them under Downloads.');
                }
            });
        }

        function fail(message) {
            if (edd_bulk_lite_upload_vars.js_debugging === 'on') {
                console.error(message);
            }
            alert(message);
            hideLoadingModal();
        }

        function showLoadingModal(initialMessage) {
            const $modal = $('<div id="edd-loading-modal" class="edd-loading-modal">');
            const $content = $('<div class="edd-modal-content">').appendTo($modal);
            $('<div style="text-align:center;">').append(
                $('<img style="display:block;width:100px;margin:auto;" alt="Processing....">').attr('src', String(edd_bulk_lite_upload_vars.pluginUrl) + 'assets/images/spinner.gif')
            ).appendTo($content);
            $('<h2>').text('Import in Progress').appendTo($content);
            $('<p id="loading-modal-message">').text(initialMessage).appendTo($content);
            $('<p>').text('Please do not close this window or navigate away. Items are imported in batches of ' + chunkSize + ' to avoid timeouts.').appendTo($content);
            $('<p>').text('You will be taken to the imported items when it finishes.').appendTo($content);
            $('body').append($modal);
        }

        function updateLoadingModal() {
            $('#loading-modal-message').text('Imported ' + Math.min(processed, totalItems) + ' of ' + totalItems + ' items...');
        }

        function hideLoadingModal() {
            $('#edd-loading-modal').remove();
        }
    }
  
	$('#actionSelectAll').on('change', function(){
		const isChecked = $(this).is(':checked');

		$('.bulkActionSelections').not('#actionSelectAll').prop('checked', isChecked);
	});
  
});
