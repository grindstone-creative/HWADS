# High Pockets Menu Manager

Install the ZIP under **Plugins → Add New Plugin → Upload Plugin**. To upgrade an existing install, choose the WordPress option to replace the installed version.

## Menus and editing

- Open **Menus** in the WordPress sidebar. Use **Add New** for a new menu or hover over a row for Edit, Duplicate, Trash, and View. After duplication, the copy has its own content, draft, and publication history. Trashing a menu pauses its stable links until it is restored.
- In the editor, select a section on the canvas or from the sidebar. Edit and reorder its rows in place. Edit prices directly on each row. Every item appears in all outputs. Add rows as needed and adjust each layout to fit before publishing. Venue Info and Notice are movable sections with their own content fields. Venue Info has a per-output logo height in exported pixels and a Show venue name toggle, with separate font, size, capitalization, weight, style, and color controls.
- Use **Edit menu** for the Print PDF layout. Use **Pages** for the original Landscape and Portrait pages and any additional pages. Use **Layout → Add spacer** for a blank section in the print layout. Drag print sections on the canvas or in Layout to reorder them or move them between columns. Use **Fit page** to see all three columns while dragging. Output controls each margin in exported pixels. Print margins refer to the 3300 × 2550 image embedded in the PDF. **Set global** copies all four margins to all outputs of the active menu. On a wide screen, drag the pane divider or focus it and press the arrow keys.
- Use **Section** to set alignment or choose Menu List or Information. Information shows text without a price column. **Appearance** sets the heading, text, and description fonts, sizes, and colors, plus the background color, a Media Library image with size, opacity and blend mode, plus an optional text outline. Image size is relative to the default full-page cover, and the image stays centered. The outline follows the background color unless you pick a custom color.
- Choose **Column** or **Freeform** in Output settings. In Freeform, drag a section, resize it using the handle, or enter its left, top, and width in pixels. Switching back to Column restores the column arrangement and keeps the Freeform positions for later. The preview flags overlaps and sections crossing output margins.
- Shift-click sections or drag a selection box from an empty part of the canvas. In Freeform, drag any selected section to move the group together. Remove selected spacers from the current output. Shared content deletion requires confirmation for all outputs.
- **Preview** checks all formats. Overflow warnings show how many export pixels the affected section needs and how many remain. Click a warning to find the section on the canvas. **Save draft** keeps edits for later. **Publish** validates all fixed layouts and updates their stable links together. You can enter an optional revision note beside the button. **Revisions** shows the saved files and their change log.

**Duplicate section** and **Delete** are at the bottom of the Section tab. A copy of a shared section includes its own editable items and all layouts. Copying or removing spacers applies to the active output. Venue Info and Notice retain their visibility toggles.

## Fonts and section overrides

Appearance sets the default fonts, sizes, colors, line spacing, and letter spacing for the selected output. Open **Section typography** to override an individual role for a section. Clear its override to use the output defaults again. **Show on this output** hides or restores Venue Info and Notice separately for Print and TV.

Installed WordPress Font Library families appear alongside the system fonts. Install fonts through **Appearance → Fonts** on WordPress 7.0 or newer, or through **Appearance → Editor → Styles → Typography → Manage fonts** on WordPress 6.5+ with a block theme. Font Library features require a supported WordPress installation. The existing system fonts remain available on older installations. Menu exports preserve font selections. Install the same families and variants on the destination before publishing an imported menu.

## Transfer a menu between sites

Save the draft, then open **Menus** and choose **Export menu** under the menu’s title. On the destination, install Menu Manager v0.8 or newer and open **Menus → Import Menu**. Choose the downloaded JSON file. The import creates a new draft with the menu content, all layouts, appearance settings, and background images. It registers the images in the destination WordPress Media Library. Publish the imported draft to create its new output URLs and start its revision history.

The transfer supports up to 16 MB of combined background images in a package of up to 24 MB. Images must be available in the source site's uploads as JPEG, PNG, GIF, WebP, or AVIF files. The destination host's upload limit also applies.

## Existing menus

The v0.5 upgrade shows all menu rows in drafts, including rows previously hidden by a display limit. Published revision files retain their original content. The v0.4 upgrade converts existing margin percentages to the nearest output pixel, carries the accent color into Header Color, and marks Venue Info, Seasonings, Sauces / Dressings and Notice as Information. For upgrades from versions before v0.3, the upgrade copies each draft's effective items, including any existing overrides, into its own menu. It uses the previous Print values for venue details, notices, section notes and display limits when the older formats differed. Published files and their revisions retain their URLs. Menu drafts continue to use the plugin's versioned data store. A WordPress menu post supplies each native list entry, title, author, status, and trash behavior.

## Hosting and output

Requires WordPress 6.4+, PHP 8.1+, administrator REST API access, and writable WordPress uploads. A current desktop browser renders the outputs. The plugin wraps a 300 dpi raster in a one-page landscape 11 × 8.5-inch PDF and stores the 1920 × 1080 TV PNG. No external rendering service or graphics extension is needed.

If the host rejects publishing, check its REST request body and PHP limits. Allowing 32 MB request bodies and 128 MB PHP memory is a staging starting point. Exclude requests containing `hpm_menu` from any page cache. Back up the database and `uploads/hpm-revisions` together.


## 0.9.0 — same-site Hivertise integration

Menu Manager remains standalone. Publish creates one revision with landscape TV PNG (1920 × 1080), portrait TV PNG (1080 × 1920), and the existing landscape print PDF. Draft saves emit no publication event. Portrait starts with a separate column layout derived from TV settings and uses fixed-size wrapped text; overflow still blocks publishing rather than shrinking or clipping. Font choices continue to use the installed WordPress Font Library and existing system fonts.

`hpm_published_tv_asset($menu_id, $output = 'landscape')` returns the latest actual published local PNG with revision, MIME type, output and dimensions. An unavailable output returns null, including portrait outputs from older landscape-only revisions. `hpm_menu_published` fires after the revision and its files are committed, with menu ID and revision ID. Existing landscape calls retain their default behavior.

With Hivertise 0.0.21 on the same site, open an ad placement's Ad Editor and choose **+ Menu Block**. Select the published menu and output, then save the placement. The image is copied to Hivertise-owned media. Choose eligible locations and complete Hivertise approval before adding it to a playlist. Menu publication refreshes linked media through Hivertise's approval rules; pending replacements retain the old approved slide. Print exports and menu editing do not depend on Hivertise. No live page or internet connection is needed for cached Box playback.

## 0.10.0 — Add Page and linked section blocks

Use **Add Page** within an existing menu. Choose Letter portrait (2550 × 3300, PDF), Letter landscape (3300 × 2550, PDF), TV portrait (1080 × 1920, PNG), TV landscape (1920 × 1080, PNG), or Custom (PNG). Custom dimensions are positive whole pixels, including 1 × 1. Each page has its own background color/image, layout and file. Landscape and Portrait are the first two pages in the same **Pages** editor as added pages.

Select a master section, then **Add section**. Use **Split this block**, select the resulting blocks and adjust **Through item** to form ranges such as 1–5, 6–12, and 13–end. Starts are derived from the preceding split; the final block always follows through the end. Move blocks on the preview or enter Left, Top, Width and Height. Font size stays fixed until you change it. The same section on another page has its own splits and layout, but every block reads the current master section's items, order and prices. Splits cover the section once per page. There is no automatic pagination or shrink-to-fit.

**Save draft** accepts layout errors. **Publish** validates all original outputs and added pages. **Preview** lists all overflow/overlap errors; choose an error to open its page and block. Fix each affected layout independently. The last publication remains live while drafts are invalid. A valid publication writes every output before committing a shared revision. **Revisions → Added page** compares current/previous page files; each page also has a separate current and revision-specific download link. Older menu revision files and their existing URLs are retained.

Added-page stable URLs use `?hpm_menu=MENU_ID&hpm_page=PAGE_ID`; `&hpm_revision=REVISION_ID` selects an immutable historical file. `hpm_published_page_asset($menu_id, $page_id)` is a read-only same-site asset helper. Its `hivertise_compatible` flag only indicates PNG dimensions of 1920 × 1080 or 1080 × 1920; it grants no placement approval. This standalone release does not add a Hivertise page picker or replace existing Hivertise TV bindings. Existing placements continue through the same orientation, approval and offline-image workflow. No Hivertise Box update is required.

Resource limits: 24 added pages plus the two original TV pages/menu, 100 blocks/page, 16 million pixels/page, 32,767 pixels/axis and 96 million combined added-page pixels. Hosting upload/request limits and available memory still apply. Background exports share the existing combined 16 MB media limit. No new minimum TV-sized canvas requirement is imposed on Custom pages.

## 0.10.2 — page text appearance

Added page blocks have per-role text controls for font, size, color, bold, italic and alignment. Heading, item name, description, price and section detail can each be adjusted independently. All master sections remain selectable for page blocks and split controls use consistent section wording.

## 0.10.4 — page thumbnails

Added pages now use a centered canvas and a bottom thumbnail strip, so you can switch pages visually while keeping their settings and block controls nearby.

## 0.10.5 — original output navigation

The added-page thumbnail strip now includes Landscape TV and Portrait TV. Selecting an original page opens that output in its existing editor.

## 0.10.6 — shared page editor

Landscape and Portrait are the first two pages in **Pages**. All pages use the shared page canvas, section blocks, splits and text controls. Item content and prices remain in the master menu. **Menu Manager → Page defaults** configures Custom page dimensions, starting text size and page inset for new pages. The stable original Landscape and Portrait URLs continue to publish from these page renders.
