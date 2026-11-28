# Hivertise 0.0.33

**Fixed code** is an optional checkbox in an ad's QR settings and the Quick Ad Editor. Leave it unchecked for a QR tied to one publication. Hover over **Fixed code** for a short explanation.

To switch an existing ad, enable **Show QR code** and **Fixed code**, save the ad, and publish or update its playlist after any required approval. Replace the displayed or printed code once. On a USB TV, send or download a fresh export and update the drive. Subsequent changes to the External URL take effect for the same fixed code after the approved ad revision is published. Clear External URL to use the published Hivertise landing page. Paid slots use the approved revision assigned to the slot, so assign the updated revision through the paid-slot editor.

A fixed code is scoped to the placement, its playlist, and any signed source, partner or TV reference. Keep the placement and fixed setting in that playlist for the code to continue working. Removing the placement or disabling its QR or fixed mode in a new publication retires that code. Older publication-specific codes retain their original destinations. A promotion whose offer changed should use a separate placement.

The redirect performs one extra local playlist lookup before the existing publication and event handling. It looks up the approved destination and sends a non-cacheable HTTP 302 without making an outbound request. Engagement records the publication served, and the source still identifies the issued QR. A fixed scan does not establish which revision of the artwork was displayed.

## Verification

Run `tests/fixed-qr-prepare.py` to create the disposable WordPress Playground blueprint. Serve it on port 9461 with `plugin/hivertise` mounted, then run `tests/fixed-qr-browser.mjs` against local Chrome. The browser path covers the native and Quick Ad editors, two TV export plans, venue and partner QR links, redirect and attribution behavior before and after republishing, retired codes, and compatibility with publication-specific links. Physical TV playback and the production site are outside the local check.

The standalone embed-attribution suite reaches the same QR report label assertion on 0.0.32 and 0.0.33. The local browser regression checks actual stored TV and partner attribution.
