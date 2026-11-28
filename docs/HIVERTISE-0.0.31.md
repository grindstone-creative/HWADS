# Hivertise 0.0.31 — reuse prepared USB exports

November 28, 2026. Preserves all 0.0.30 source, HIVE device pages/local setup and the released QR publication fixes. No device software change or deployment.

## Batch reuse

The first Download ZIP or Send to USB writers action renders the selected export and prepares its ZIP. Both actions then reuse that exact Blob, including the generated file timestamps. Repeated downloads, repeated sends and failed-upload retries do not redraw artwork or rebuild the archive. Refreshing authorization for an identical export reuses the archive with the new ticket; changes in TV folders, slide order or any item payload require a new archive. Editing export settings clears the plan and archive. Reloading/leaving the page loses this browser-session cache; it is not persistent server-side reuse.

Identical slide payloads are rendered once across the whole batch, rather than separately for each TV folder. Different TV-specific QR URLs remain different payloads and are never combined. The existing 250 MB limit, access checks and Writer batch validation are unchanged. A settings change during an asynchronous render prevents that obsolete build from being sent or downloaded. A transport failure retains a successful build for retry. Failed/incomplete rendering is not cached as a completed archive.

Preview remains a lightweight rotation-plan request. Rendering still begins on the first actual download/send so previewing unused settings does not generate all JPEGs. Large archive memory is released when settings change; cached archives remain in the current page until replaced or closed.

## Validation

Temporary WordPress/PHP 8.3/SQLite plus local Chrome exercises the installed exporter with controlled plans and transport responses. It counts actual JPEG encodes, compares sent multipart ZIP bytes with downloaded ZIP bytes, checks repeat/download/send and failed-send retries, verifies a new authorization ticket does not rerender identical content, and confirms changed QR plans/settings invalidate the archive. Identical slides across TV folders encode once. Settings changed during rendering cannot deliver an obsolete batch. The existing JPEG geometry/timestamp regression also passes against the changed exporter. JavaScript/PHP syntax and full release package integrity/source parity/checksum are checked.

The transport response is simulated in the reuse test; this change does not claim a physical Writer upload or TV test. Previous server permissions/receipt validation remain in force.

## Advertiser spacing — current behavior, not implemented here

Weighted live playback uses time-deficit group selection and shuffled placement bags. Its repeat avoidance concerns the same placement, not different ads belonging to the same vendor. Moving an assignment or leaving an empty slot does not enforce vendor spacing in weighted playback. USB exports preserve the item sequence within each group while interleaving group allocations; no vendor identity separation rule is applied.

A future separation feature must carry advertiser identity in approved publications and apply a consistent rule to live playback and USB export, while preserving weight targets, schedules and fallback behavior. Separation is impossible if there is no eligible different content. With 10 house, 10 community and 15 vendor ads, 25/25/50 gives a 60-slide USB allocation of 15/15/30. Vendor items repeat twice; five items of each other group repeat. Exact uniform per-ad exposure within every group is not guaranteed by that finite loop. Approximately equal per-ad shares would be 28.6/28.6/42.9; vendor priority supports retaining 25/25/50.
