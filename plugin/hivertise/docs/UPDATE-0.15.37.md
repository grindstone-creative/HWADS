# HWADS 0.15.37 — landing-page link clicks

## Included

Engagement → QR & landing now reports Landing-page link clicks per placement. View links opens an inline native WordPress table beneath the placement table, with frozen link label/destination, Website button or Editor content, click count, publication identity and Sources drilldowns. Sources separate Venue website, Third-party website, Hivertise Box / TV and Unknown; supplied partners are shown as a subset of third-party clicks. Comparison deltas use the same reporting scope and dates. The website button is included once in the total, with its previous metric retained as an explicitly labeled subset. Daily/hourly charts can select the new metric.

Eligible HTTP/HTTPS editor links (including relative links resolved against the site) are registered in the immutable publication. New publication snapshots render editor content/Builder modules to identify their link destinations. Link clicks use signed HWADS routes with placement/publication/link identity and source/partner/journey context, then redirect to the saved published destination. Draft edits and arbitrary redirect parameters cannot change that destination. Fragment-only, email/telephone and other non-HTTP links remain ordinary links. The displayed landing-page ad remains unlinked.

Existing QR/embed direct-external redirects do not gain a landing-page step. Internal landing links and the configured website button retain signed attribution. Each fresh browser click, middle click or context-menu activation receives a fresh action ID; identical action retries remain idempotent. GET requests without an action ID cannot reliably distinguish every retry from a new request. HEAD/prefetch requests do not record link actions. Navigation continues if event storage fails. These are anonymous event counts, not unique people or confirmed conversions.

## Installation and rollout

Replace the HWADS plugin with this ZIP and reload a WordPress page. Visit schema upgrades to 4, adding link_id with an empty default; web schema remains 4. Existing event records are retained. No manual SQL changes or Box software update required.

Publish/Update test playlists to freeze editor-link catalogs, especially Builder/shortcode-generated links. Review pending edits first because Update makes them live. Literal links in older frozen editor HTML can be identified on subsequent visits; existing historical events lacking a link ID remain Unknown rather than being assigned invented labels/destinations. This is lightweight test continuity, not a separate legacy-link system. Links generated dynamically outside the published editor content (for example theme menus or later shared-layout changes) are not automatically enrolled. Changes to those destinations require a new publication to track them.

## Validation

Passed: 45 PHP syntax checks, 69 attribution/snapshot/rewrite/identity checks, 72 dashboard/policy/real-SQL adapter checks, eight new signed editor-link route cases, existing 27 route cases, visit/web schema upgrade and index checks, and four Box wire compatibility checks. Chrome tests cover fresh action IDs, signature preservation, inline View links/Sources, tab behavior, date comparisons, chart controls and mobile fit. HTML parsing tests use the official WordPress 6.8.3 tokenizer with isolated host adapters; the test helper accepts WORDPRESS_TEST_ROOT pointing at that source tree.

Installed WordPress/MySQL migration, licensed Builder output, actual landing-page clicks and identically scoped row/report reconciliation remain to be verified. No site or Box was deployed by packaging.

## Installed test

1. Back up HWADSTEST, install, confirm hwads_visit_schema=4 and link_id exists without losing records.
2. Add two distinct HTTP links to a test placement, publish its playlist, and open the generated internal landing URL. Separately test the configured website button by directly viewing a published landing page with that destination configured; normal external QR/embed routes must still go directly externally.
3. Click each link via venue, third-party/partner and Box-origin journeys. Confirm stored landing_content/landing_link rows retain link_id, version/revision and context; compare their totals with View links and Sources under identical filters.
4. Reload reports and expand/collapse details: no new events should appear. Test repeat activations versus retries of the identical action URL, HEAD/prefetch, permissions, unavailable storage and comparison-only data.
5. Edit draft link destinations without publishing: old issued links must keep the prior published destination. Tampered link/source/grant values must fail; a redirect query parameter must never override the published destination.
