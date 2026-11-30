# Hivertise 0.0.43

## Website Playlists

Open **Hivertise → Website Playlists** and choose the location. Create **High Pockets Website Ads** with **Vendor Ads** and **Community** checked. Leave **Menus** unchecked. Website Playlists reference regular playlists at the same location and alternate their eligible ads. Duplicate placements appear once per rotation. Published changes and scheduled expirations flow through one stable embed URL.

**Website Display** defaults to 3 desktop, 2 tablet, and 1 mobile slide. It uses the High Pockets Slidestone reference of 7 seconds, 450 ms transitions, 11 px gap and 11 px outer padding. Mobile dwell is independently adjustable. Preview the three widths before changing the website. Copy the whole embed snippet into the website's code block so the iframe can resize to the carousel row. Use the shortcode for display on the Hivertise WordPress site. Existing single-playlist embeds and device rotation timing retain their existing behavior. Impressions, clicks and QR attribution continue to belong to the source ads and publications.

## Community flyers

From a Community playlist, open **Manage Community sections**. Allocate concurrent spots to each section, add the contributors' WordPress usernames and share the submission link. A contributor who has one section can upload directly. Multiple grants give them a section picker. **My submissions** shows their own pending, approved and returned flyers.

Venue staff review the flyer before it can be published. Approval checks overlapping dates against the selected section's cap. Regular playlist placements still count toward the overall capacity. A request for changes includes a note and a resubmission link. **Publish approved flyers** applies the reviewed changes to the normal immutable playlist publication. The workflow leaves social sharing and email out.

## Verification

The local browser regression uses temporary WordPress data and independent contributor and reviewer sessions. Use `tests/website-community-prepare.py` to create the fixture, serve it on port 9466, and run `tests/website-community-browser.mjs`. The local Chrome fixture permits its two loopback origins for this test only. Website validation covers a cross-origin frame, slide counts and iframe row height, publication changes and source impressions. Community validation covers assignment permissions, private images, overlapping dates, revision and publication. Production Divi and physical displays require installed acceptance.
