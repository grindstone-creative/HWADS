# Repeated “This entry changed” recovery fix — November 21, 2026

Ready for test packaging from current updater/plugin/hpads source. No release number/ZIP/deployment made here. Header remains 0.15.39; preserve concurrent pending changes and allocate next release in packaging chat.

## Confirmed code defect

After a rejected save, HPADS_Editor_Guard serialized the submitted hwads_revision/revision along with user-editable fields. The error redirect loaded current record data and a fresh hidden revision, then editor-guard.js restored the stale rejected revision over it. Reloading the same recovery URL repeated this and rejected subsequent saves even with no user changes. This explains a reproducible endless recovery cycle after a legitimate initial conflict; it does not identify what caused the initial conflict (another tab, playlist edit, builder save, etc.). Do not remove optimistic concurrency checks.

## Fix

- editor-guard.php excludes hwads_revision/revision from newly retained fields, and sanitizes old stored recovery transients on read so existing error URLs stop replaying stale metadata.
- assets/editor-guard.js independently refuses to restore revision metadata. User-entered content remains recoverable, but fresh server-generated revision and security fields remain authoritative.
- Recovery notice tells user to review restored entries against changes made elsewhere before saving. A subsequent concurrent write still rejects normally; there is no automatic retry, forced overwrite or approval bypass.
- post-types.php get_sample_permalink_html filter replaces the misleading native placement-slug URL in the EDITOR ONLY with the canonical published landing URL (?hpads_ad=ID), or a labeled private preview for an unpublished record. Ordinary WordPress permalinks, native builder routes, published historical signatures and authorization remain unchanged. The control is scoped to accessible placement records.

## Tests

28 editor/startup checks pass, including old recovery transient filtering, scope and user/post binding. Isolated browser test verifies a rejected revision 4 cannot overwrite the freshly loaded revision 5 while ad text still submits; source-mode editing remains intact. Four permalink cases pass: published destination, private preview, denied scope and unchanged normal Page. PHP syntax checks pass.

Updated files: includes/editor-guard.php, assets/editor-guard.js, includes/post-types.php; tests/editor-startup-standalone.php, landing-text-save-browser.mjs, new landing-permalink-standalone.php. The startup fixture now explicitly requires play-rules.php, which its existing playlist-settings checks depend on.

## Installed acceptance

After installing the next package, revisit an existing recovery URL, review restored values, save once, then reopen from Ads list to confirm values persisted. Test one real two-tab conflict: first tab saves; second stale tab must reject; its recovery page must keep current server revision, preserve submitted fields for review, and permit an explicit reviewed second save unless another conflict intervenes. Confirm unchecked Show ad/Show title persist and normal publication remains required for published landing changes. Private draft preview and canonical current landing are different from an older signed publication URL.

Temporary workaround before install: navigate away from the error/recovery URL and open the placement afresh via Ads → Edit, reapply changes, then save. Merely refreshing the recovery URL on old code repeats the defect. If an entirely fresh edit also fails, collect that save's trace; the first-conflict cause is not proven resolved by this patch.
