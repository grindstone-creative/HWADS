# HWADS 0.15.41 — existing editor Ad / Landing tabs

Test package only. Not deployed. No Hivertise Box runtime update. Preserves all 0.15.40 engagement, attribution, landing-content and conflict-recovery changes. Commerce remains excluded. Divi Builder stays at 4.20.4.

## Included

- Adds top-level Ad and Landing tabs above the existing workspace. Ad retains canvas, thumbnails, ordering and Slide / QR / Elements controls.
- Playlist Landing tab identifies the selected ad and edits its landing main text, Show ad / Show title switches, and layout source. Main text uses the native WordPress rich-text/Quicktags editor. Layout source is kept separate to avoid destroying existing Divi layouts.
- Per-ad unsaved landing edits survive tab/selection changes. Submit explicitly synchronizes TinyMCE and serializes only visited ad landing fields into the existing playlist batch. Recovery reconstruction retains submitted landing fields. Existing ownership checks, transaction, revision conflicts, approval and immutable publication remain in force.
- Authenticated placement card responses include editable landing draft fields, allowing newly created ads to be edited without an additional lookup. No new public grant or tracking route.
- Single placement/template editor also receives the top-level tabs while retaining native landing fields and Classic/Divi layout controls.
- Draft preview and published-page links are labeled separately. Full landing/Divi editor remains available for visual Builder editing. This build does NOT embed the full Divi Builder in the playlist tab; layout source is editable inline, visual Divi editing uses the existing full editor. Save before opening it to avoid stale competing editors.
- Landing tab pauses workspace playback/rotation. Page-level tab buttons do not submit the form.

## Save behavior and scope

This is a tabbed interface build, not the discussed data-model redesign. Save Draft / Update continues using the existing playlist batch save, including ad changes. There is no newly introduced independent Save ad operation. Playlist Update still publishes under existing approval rules; Save Draft does not publish. No records are reset or reclassified, no sharing/designer or ad-type controls removed in this build, and historical publications remain unchanged.

## Validation

Passed local selected-ad tab fixture: identity, independent ad drafts, returning between tabs/ads, unchecked visibility, layout preservation and capture-phase submit synchronization. Existing browser fixtures pass stale-revision recovery/auxiliary text synchronization/source mode and immediate QR/position behavior. Passed 28 editor/startup, 14 landing-content/save/visibility, four permalink, 79 attribution, 18 Classic/optional Builder and 88 engagement/SQL checks. Passed 27 embed/QR routes and eight signed content-link routes. All 47 plugin PHP files lint; edited JavaScript syntax checks pass. ZIP/source equality is verified during packaging.

Local browser host stubs do not replace installed WordPress/MySQL or licensed Divi 4.20.4 tests. Full WordPress workspace/browser fixtures requiring a running local WordPress instance were not run. No proof of a freeze fix is claimed.

## Installed acceptance

1. Back up the test site; install this package through WordPress. Verify 0.15.41.
2. Open a playlist, choose one ad, then Landing. Confirm correct name, existing text, layout and saved visibility values.
3. Edit main text, uncheck a switch, return to Ad, select another ad and back. Drafts must stay separate. Save Draft, reopen and verify exact persistence. Check both unchecked switches.
4. Publish normally and check a NEW published landing URL. Verify text, layout, switches, link attribution and existing QR destinations. Older signed URLs retain their snapshots.
5. Check newly added and duplicated ads, empty playlists, media/QR/overlay controls, reordering, recovery and stale-tab rejection. Verify permissions, approvals and no report-generated telemetry.
6. For visual Divi editing, save first, use Open full landing / Divi editor, retain Builder 4.20.4, then reload the playlist before further edits. Do not save an old playlist copy over those changes.
7. Check single-ad editor tabs and mobile fit. Repeat controlled saving/navigation with Network recording beforehand and collect matched logs if Connection lost or freezing recurs.

## Stability evidence carried forward

User confirmed two-tab stale-save rejection: Tab A stayed saved, Tab B received the explicit conflict/review notice, and its reviewed recovery save then succeeded. Connection lost occurred intermittently and remains a separate issue. In the larger supplied log all 348 traced requests reached shutdown, max 856ms; seven 403 responses were wp-remove-post-lock, not editor saves. Normal Chrome was stuck while the same admin URL loaded privately; disabling extensions alone did not recover it. Fully quitting/reopening Chrome restored normal saving/navigation, with subsequent repeated actions passing. This narrows the investigation but does not establish a root cause. Do not declare the freeze fixed by tabs.
