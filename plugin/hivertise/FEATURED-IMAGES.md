# Hivertise 0.0.16 — automatic ad-output featured images

## Behavior

Saving an ad in its native editor generates the featured image from its composed preview, including overlays and QR. The existing composition capture is retained; it now respects custom WordPress featured images rather than replacing them. Quick Ad Editor saves and new drag/drop uploads also generate composed featured images using a separate offscreen renderer. Rendering does not open the landing page or record views/clicks. Old/imported ads are refreshed when saved in one of these editors; this release does not silently regenerate every existing ad or modify historical publications.

Videos use the selected thumbnail frame. In the single ad editor, Slide now also offers Upload / choose video thumbnail and Use selected video frame; Use this frame clears an uploaded-thumbnail choice. The selected uploaded image is used as the video thumbnail's source and composed with the ad overlays. This does not replace the actual video or change playback. Changing the media resets the uploaded-thumbnail choice in that editor.

The WordPress Featured image box retains normal image selection and adds Automatically use ad output. Existing custom images are recognized and retained. Selecting a different featured image overrides automation; the checkbox allows explicit return to generated output. Earlier generated files are recognized by their stored hash/name. An old form does not take over a featured image that another action changed manually. Custom/old image attachments are not deleted because they may be shared.

Generated images are composited as JPEGs to keep native form submissions small; older PNG payloads remain accepted. Output is bounded to 1920 pixels per side / 2,073,600 pixels. Matching generated hashes are reused. Permission checks, supported post types, image decoding/size validation, nonce and ad-revision checks apply. Basic ad settings, landing content, approval and immutable publication behavior remain separate. Saving normal content still follows its existing approval process.

Capture has a bounded timeout. If media, an overlay, cross-origin restrictions or browser capture prevents thumbnail generation, the ad can still save and the existing featured image is retained with a warning. No successful thumbnail generation is claimed for those failures. Offloaded/CORS media and installed Divi/hosting combinations need user acceptance. Server-only imports/API changes without a browser-rendered capture are not automatically rasterized by this release.

## Validation

Passed temporary real WordPress Playground/PHP 8.3 and Chrome checks: generated featured attachment, custom image preservation across Quick Ad Editor saves, explicit native reset to automatic, unselected ad isolation and unchanged landing body. Real WordPress PHP fixture checks cover generated-image defaults, manual override detection, stale automatic form protection, explicit automatic enable and disabled mode. PNG validation rejects malformed/non-image/oversized payloads and unauthorized saves.

Browser pixel checks pass for composed image dimensions, text overlay pixels and QR modules, native single-submit behavior, selected video-frame timing, uploaded video-thumbnail pixels and manual-image capture bypass. Existing landing-content and 18 Classic/optional-Divi contract checks pass. All plugin PHP / edited JavaScript files pass syntax checks. Local WordPress uses SQLite; no live MySQL, hosted media CORS or physical playback acceptance is claimed.

Two older standalone adapters are not current acceptance gates: editor/startup fixture fails in its preexisting player-update mock; attribution fixture cannot find its external WordPress HTML-parser resource. These are not counted as passes or as evidence of a feature regression. The current feature is exercised in the temporary actual WordPress instance.

## Install and check

Upload hivertise-0.0.16.zip through Plugins → Add New → Upload Plugin and replace the current Hivertise plugin after backup. No Box update or new configuration is required.

1. Save a still ad with an overlay/QR; confirm its featured image and Ads-list thumbnail match the preview.
2. Save a video after choosing Use this frame. Then choose an uploaded thumbnail and save again; confirm the expected source is used.
3. Choose a custom WordPress featured image, save repeatedly and use Quick Ad Editor. It must remain unchanged. Explicitly check Automatically use ad output and save to regenerate.
4. Confirm the landing page body, ad media and live publications remain unchanged by thumbnail-only operations.

Future GA4/Meta work remains documented and unimplemented in this release. No deployment was performed.
