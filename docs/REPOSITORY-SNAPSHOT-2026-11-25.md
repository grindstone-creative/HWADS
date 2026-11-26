# Repository synchronization — November 25, 2026

Previous main was a31b367 (November 16), HWADS 0.15.10 / Box 0.5.4. This snapshot replaces the obsolete plugin source with the exact Hivertise 0.0.15 package and retains 0.0.14.2's features. All baseline plugin files except header/bootstrap and changelog remain unchanged by the Quick Ad Editor addition.

Includes Hivertise Box 0.6.7 packaged runtime, supporting engineering tests, provisioning, documentation/examples, Hivertise theme 1.0.0 and standalone Site Identity 1.0.0. Selected installable ZIPs are tracked with checksums; older tracked ZIPs remain historical artifacts. Speculative/isolated development folders are not merged wholesale. Historic HWADS documents/tests remain for reference, not as proof all described work is current or passed.

Quick Ad Editor was validated in temporary real WordPress Playground/PHP 8.3 and Chrome. Checks covered whitelisted per-ad saves, preserved landing fields, independent record revisions, unauthorized/stale/invalid-field rejection, separate-client edits followed by fresh selection, unsaved-edit prompts, nonce protection, native upload and actual drag/drop, aligned layout, scroll chaining and mobile containment. All 63 current plugin PHP files lint clean. No live WordPress/MySQL or physical Box acceptance is claimed. Runtime 0.6.7's prior validation/limitations are retained in its own notes; this repository sync does not itself rerun every hardware/legacy test.

Hivertise theme and Site Identity are independent companion packages. No live database, device credential/configuration, logs, customer media, or demo setup generator is included in the current plugin. Test fixtures create disposable sample records locally only.

The intermittent normal-Chrome session freeze remains unproven as to cause; restarting Chrome restored a tested sequence. Repeated browser-player failures on installed 0.6.6 and state-file collisions were observed; normal playback resumed after reboot. Do not declare those universally resolved from source or repository synchronization.

Every future authorized version update must include GitHub synchronization and remote verification under RELEASE-WORKFLOW.md. This push is source/package synchronization only, not deployment.
