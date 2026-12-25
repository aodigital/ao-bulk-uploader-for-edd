=== AO Digital Bulk Uploader & Importer for Easy Digital Downloads ===
Contributors: aodigitalau
Tags: bulk upload, easy digital downloads, edd, importer
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.0.4
License: GPL v2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Easily bulk upload files, add tags, categories, prices, and import items into Easy Digital Downloads.

== Description ==

**AO Digital Bulk Uploader & Importer for Easy Digital Downloads** simplifies the process of managing your digital products with essential bulk management tools. This free version allows you to efficiently upload, organize, and import items into your Easy Digital Downloads (EDD) store.

### Key Features
* **Bulk Upload**: Quickly upload images and videos to prepare EDD items.
* **Tag and Category Management**: Add or remove tags and categories in bulk.
* **Pricing Updates**: Bulk update pricing for multiple items at once.
* **Easy Integration with EDD**: Process bulk imports of new download items.
* **Amazon S3 Integration**: Upload files to your Amazon S3 bucket for secure storage.

### Unlock Advanced Features
Upgrade to the premium version at [this link](https://aodigital.com.au/downloads/edd-bulk-uploader-importer-full/) to access powerful tools like:
* Image renaming.
* Image watermarking.
* Automatic tag extraction from metadata.
* AI-powered tools for generating titles, descriptions, and tags using Google Vision and OpenAI.
* More advanced features coming in future updates!

== Installation ==

1. Download and install the plugin through the WordPress plugin repository or upload it manually to `/wp-content/plugins/`.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Start managing your digital products using the plugin’s intuitive interface.

== Frequently Asked Questions ==

= What features are included in the free version? =
The free version allows bulk uploading of files, bulk addition or removal of tags and categories, updating prices in bulk, and processing bulk imports into Easy Digital Downloads.

= What features are only available in the premium version? =
The premium version includes advanced features like:
* Image renaming.
* Watermarking.
* Metadata extraction.
* AI-powered tag, title, and description creation with Google Vision and OpenAI.

= How do I upgrade to the premium version? =
Visit the [plugin page](https://aodigital.com.au/downloads/edd-bulk-uploader-importer-full/) to purchase the premium version.

= Does the plugin work without the premium version? =
Yes. This free plugin is fully functional for bulk uploading and importing; nothing in it is locked or time-limited. The premium version unlocks advanced tools and features for power users.

== External services ==

This plugin does not contact any external service on its own.

The optional "Need help? Get in contact" form on the plugin's dashboard sends an email, using your site's own mail settings, to the plugin author at hello@aodigital.com.au. It is only sent when you fill in and submit the form. It contains the name, email address, subject, message and optional file you enter, plus your site's address. See the AO Digital privacy policy: https://aodigital.com.au/privacy-policy/

If you enable Amazon S3 storage, files are uploaded to your own S3 bucket through the separate Easy Digital Downloads Amazon S3 extension, under that extension's terms.

== Changelog ==

= 1.0.4 =
* The author link in the plugin header now goes to the WordPress.org profile
* Documented why there is no "Requires Plugins" header: the plugin also works with Easy Digital Downloads (Pro), which has a different slug

= 1.0.3 =
* Uses its own "aobulk_" prefix for all code, settings and data, so it can't clash with Easy Digital Downloads or the old Lite plugin. Settings and import history from the old Lite plugin are copied across automatically
* The plugin no longer activates or deactivates any plugin. If the old Lite plugin is still active, a notice offers a button to deactivate it
* If Easy Digital Downloads isn't active, or the Full version is active, the plugin pauses itself and shows a notice instead of deactivating
* Explicit nonce and permission checks on every request handler, including the batch filter links on the Downloads screen
* WordPress core admin files are only loaded when needed
* The upgrade panel now only appears on the plugin's dashboard page
* Requires WordPress 6.2 or later (the same as Easy Digital Downloads); tested up to WordPress 7.2

= 1.0.2 =
* Security: original (paid) files are now stored in Easy Digital Downloads' protected folder by default; only the thumbnail and preview are public. Previously the full-resolution original sat next to its public preview and could be downloaded for free by editing the preview URL
* Security: generated import CSVs (which list every download URL) now get random names in a folder blocked from the web, are downloaded through a nonce-protected admin link, and are cleaned up after 7 days
* Security: removed an unused file-delete endpoint that could delete files outside the uploads folder
* Security: file names can no longer inject HTML/script into the upload screen
* Security: CSV cells that spreadsheets would treat as formulas are escaped
* Security: debug toggles now require administrator rights
* Fix: customers now receive the true full-resolution original. WordPress was swapping images over 2560px for a downscaled copy, and the plugin's own preview overwrote that copy
* Fix: no more fatal errors on hosts that disable shell_exec or lack the Imagick extension (previews now use WordPress's image editor, Imagick or GD)
* Fix: imports no longer download and store a second copy of every preview image
* Fix: a row with no price no longer gets a price of 110; it is imported as a draft and flagged
* Fix: product descriptions keep their HTML formatting
* Fix: each import gets its own batch ID, and the Downloads list can be filtered to it
* New: "Protect existing files" tool (Options page) moves originals uploaded with earlier versions into the protected folder, switches large photos to deliver the true full-resolution original, and removes the public un-watermarked copies
* New: "Status for imported items" setting (Draft by default)
* New: duplicate detection skips files that are already sold in the store
* New: "Move this batch to Trash" on the filtered Downloads list, to undo an import
* New: video uploads get a short low-resolution preview clip and a poster frame when ffmpeg is available; the video's real length and resolution are filled in
* Performance: large imports read the CSV once instead of once per chunk; the debug log appends instead of rewriting itself and rotates at 5 MB
* Performance: file system setup no longer runs on every page load; the unused Font Awesome stylesheet (59 KB) has been removed

= 1.0.1 =
* Security: added missing capability checks to the file upload/delete and CSV generation AJAX endpoints
* Security: restricted the S3 upload endpoint to this site's own uploads directory
* Security: hardened CSV file path handling against path traversal
* Security: debug log now stored at an unguessable, access-restricted path instead of a predictable public URL
* Fix: "Remove original file after S3 upload" now actually removes the original file
* Fix: CSV import no longer breaks on multi-line download descriptions
* Fix: PHP/JS debugging toggles now actually save (were silently failing due to a missing security token)
* Compatibility: admin page links use `admin_url()` instead of hardcoded `/wp-admin/` paths
* Compatibility: Font Awesome no longer loads on the public-facing site

= 1.0.0 =
* Initial release
* Bulk upload functionality for EDD items
* Bulk addition or removal of tags and categories
* Bulk price updates
* Integration with Amazon S3 for remote storage

== Upgrade Notice ==

= 1.0.3 =
Settings and import history from the old Lite plugin are copied across automatically. If the old plugin is still active, use the notice's button to deactivate it.

= 1.0.2 =
Important security update: paid original files are now kept in Easy Digital Downloads' protected folder. After updating, run Options > Protect existing files to secure items imported with earlier versions.

= 1.0.0 =
The first version is here! Upgrade to the premium version for advanced tools like AI-driven content generation, metadata extraction, and watermarking.

== License ==

This plugin is licensed under GPL v2 or later. You can use, modify, and redistribute the plugin in compliance with the [GPL license terms](https://www.gnu.org/licenses/gpl-2.0.html).
