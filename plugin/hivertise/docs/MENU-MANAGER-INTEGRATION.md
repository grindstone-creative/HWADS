# Hivertise 0.0.21 / Menu Manager 0.9.0

November 27, 2026. Same-site integration; not deployed. Reconciled with Hivertise 0.0.20 and its restored-role/autofill fixes. Hivertise Box remains 0.6.10; no runtime changes are needed.

## Use

Install both ZIPs on the same WordPress site. Menu Manager owns content, layouts, print PDFs and revision history. In a Hivertise placement's **Ad Editor → + Menu Block**, select a published menu and landscape or portrait output. Save the placement, choose eligible locations in Ad Details, and use Ad Approvals for required review. Select an approved matching output from a playlist's Output picker. The output choice is stored per placement; create another placement when both landscape and portrait are needed.

Menu Save Draft changes only the menu editor. Publish renders a new immutable revision, landscape 1920 × 1080 PNG, portrait 1080 × 1920 PNG and the existing print PDF. Portrait has independent layout settings, fixed-size wrapped text and strict overflow checks; it never silently shrinks or clips. Older revisions without portrait return no portrait asset. WordPress installed fonts remain the existing shared font source; no Google Fonts catalog/browser was added.

The same-site helper accepts optional landscape/portrait and returns actual local published files with dimensions/revision/MIME type. A post-commit publication hook copies a revision-specific PNG into owner-scoped Hivertise media. Local file boundaries, image type/dimensions/size and checksums are validated; unchanged copies are reused per owner/output/revision. No remote screenshot service, URL playback or browser page cache is involved.

## Approval and delivery

Each menu binding records menu ID, output, imported revision and the authorized Hivertise linking user. Future menu publications recheck that user's scope; they never inherit a Menu Manager publisher's SuperAdmin approval bypass. New outside-ad revisions reset approvals and submit for the existing location policy. Managed playlist and paid-slot pending intents preserve the old approved snapshot. Approval activates the selected replacement, retaining destination, playlist position and schedule. Legacy publication replaces only the linked published item and does not publish other ad drafts.

Failed media copies keep the old slide and show an editor warning. Hourly WordPress scheduled reconciliation catches publications missed while Hivertise was inactive or a copy conflicted/failed; WordPress scheduled tasks depend on traffic or the site's existing scheduler. Revoked linking-user permissions require an authorized user to reconnect the menu. A later concurrent playlist-management conflict may require reopening/reselecting the placement; no old publication is erased. Disconnecting a menu preserves its copied image and stops future menu updates. Independent ad copies do not silently inherit an active menu binding.

Playlist pickers show only approved ads with an actual matching landscape/portrait output. Output is an explicit picker selection because a location can serve multiple screen orientations. Server assignment checks enforce the same selection. Missing outputs are excluded. New reusable ads must select eligible locations and complete approval in their own editor before selection. Existing previously approved snapshots remain playable while a replacement is pending.

Delivery uses Hivertise's ordinary immutable, content-checksummed image manifests and atomic sync. A Box downloads the new approved image on its next successful sync. Loss of connectivity, including failure during a replacement download, retains the last complete local playlist and media. A device that has never completed its first sync cannot play an asset it has not downloaded.

## Verification

Temporary local WordPress/PHP 8.3/SQLite and local Chrome exercised the bundled High Pockets categories/items/prices and bundled local logo:

- Print PDF, landscape PNG and portrait PNG generated with no layout errors and exact TV dimensions.
- Changed one item price: menu draft save retained the Hivertise media ID/publication; subsequent menu Publish generated a distinct asset URL/hash.
- Venue-owned menu updated automatically; advertiser-owned menu retained its old approved slide while pending, cleared inherited approval bypass, and switched to the correct portrait PNG only after its designated reviewer approved.
- Destination URL, weekly test schedule and playlist position were preserved.
- Approved/landscape/portrait picker filtering, missing-output exclusion and server refusal of a wrong-orientation assignment.
- + Menu Block in the existing native placement Ad Editor, normal placement Save Draft without live publication, eligible-location retention, and explicit output controls.
- Legacy publication updated only the linked menu while preserving another ad's saved-but-unpublished edit.
- Hivertise deactivated: standalone Menu Manager continued publishing both TV outputs and print PDF. Reconciliation after reactivation found the missed menu revision.
- Real WordPress-generated before/pending/approved API manifests and rendered PNG bytes passed through the production sync/cache/checksum/player-selection implementation for both orientations. A fixture transport replaced TLS; no player implementation was mocked. Disconnection before sync and failure during a replacement download retained playable cached media. No media request carried the device bearer header.
- All 147 existing Box tests passed; existing playlist-manager and paid-slot replacement domain tests passed; PHP and changed JavaScript syntax passed. ZIP integrity, source parity and SHA-256 checksums are verified by release packaging.

Tests: `tests/menu-integration-server.mjs`, `menu-integration-browser.mjs`, `menu-integration-fixture.php`, `menu-integration-render.mjs`, and `menu-integration-offline.py`. The local test-only authenticated endpoint is created only by the disposable runner and is not in either plugin ZIP. Fixture users/credentials, uploads, logs and local exported manifests are not packaged or committed.

## Limits

This is a same-WordPress-site connection. It does not add cross-site credentials/APIs, automatic menu reflow between outputs, or print-to-Box playback. Menu layouts remain separately configurable. Hivertise content migration copies static images but does not transfer live Menu Manager bindings. Public website viewers and Box downloads use Hivertise's normal published content protections. Physical screens, live hosting/MySQL and licensed Divi were not modified or acceptance-tested; local transport/cache verification does not claim physical-device acceptance. Prior unrelated device/browser issues are not declared fixed.
