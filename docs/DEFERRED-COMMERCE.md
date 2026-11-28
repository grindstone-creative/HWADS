# Current commerce status — November 28, 2026

The user authorized the **manual advertiser credit pilot** in Hivertise 0.0.34 after the **Ad pricing review** chat. Current implementation and operational instructions are in [HIVERTISE-0.0.34.md](HIVERTISE-0.0.34.md). Whole $1 nominal credits, manual SuperAdmin allocations, per-location 30-day pricing, restricted promotional lots, quoted duration allowances and frozen date-range reservations are implemented independently of WooCommerce. Existing old-denomination balances and reservations are preserved separately. General expiry/refund policies and final upgrade prices remain undecided; illustrative prices are not defaults.

WooCommerce checkout, automated purchases/refunds, subscriptions and venue settlements remain deferred until the manual workflow is validated. No deployment is authorized. The November 21 handoff below is historical: its old pricing/period model, branding, “not launched” statement and implementation/release restrictions do not replace the later approved model or release authorization. Reconcile from current released source rather than resuming the retired development snapshot.

---

# Resume HWADS placement commerce

Saved November 21, 2026. Commerce implementation is deferred until the user asks to resume. Do not create an automatic reminder or continue development from this handoff alone.

## Resume instruction

Continue the advertising-placement commerce work in the isolated development workspace below. Read the complete specification and architecture assessment first, reconcile intervening project changes, then implement the remaining integration in stages. Preserve existing engagement/reporting, editor, approval and Box behavior. Do not create a release until separately authorized.

## Confirmed decisions

- WooCommerce is the source of truth for checkout, orders, payments, refunds and financial balances.
- The user primarily uses PayPal and will configure the gateway in WooCommerce. Do not create a second payment processor or ask for credentials in chat.
- This product has not launched. Start fresh: no unpaid invoices, customer balances or invoice migration are required.
- HWADS sells inventory for fixed calendar periods, not guaranteed plays. Booking/payment/creative/publication states stay independent.
- No new version, package, release tag or deployment is authorized. This remains true when implementation resumes unless explicitly changed.
- Use the current plugin's native WordPress interfaces and client-facing term “HWADS Box.” Hosting has no cPanel Terminal, MultiPHP INI Editor or local FFmpeg assumption.

## Existing files and state

Workspace: `/Users/grindstone/Documents/ChatGPT/HWADS/development/commerce-2026-11-21/updater`.

Read:

1. `docs/COMMERCE-SPECIFICATION.md` — complete supplied requirements.
2. `docs/COMMERCE-ARCHITECTURE.md` — reuse decisions, gaps and integration plan. Its “existing invoices” question is superseded: the user confirmed there are none.
3. `../BASE-SOURCE-SHA256.json` — the copied source baseline, not a manifest to deploy.
4. Applicable current `AGENTS.md` instructions in the main and isolated workspaces.

Foundation code in `plugin/hpads/includes/commerce/`:

- `pricing.php`: exact integer-minor-unit arithmetic, required explicit pricing/currency, 30/60/90-day packages, included/additional seconds, rate overrides and snapshots.
- `calendar.php`: calendar-day periods in a saved timezone, half-open UTC intervals and full-period slot availability.
- `media.php`: local media verification, file hashing, explicit image duration and raw WordPress-bundled getID3 duration with ceiling billing. WordPress's rounded `length` alone must not be used for billing.
- `inventory.php`: initial InnoDB table definitions and staff-only transactional configuration/hold prototype, stable slots and action IDs, overlap/reduction checks and audit records.

These classes are NOT bootstrapped, exposed through public routes or connected to checkout, payments, approvals or playback. No commerce schema was installed on the user's site. The base plugin version in the copy is 0.15.38; it is not necessarily the current version when resuming.

`tests/commerce-foundation.php`: 49 isolated checks passed at handoff. These cover pricing/rounding, dates/DST, availability/hold-expiry, creative independence, server-duration verification and anonymous mutation denial. They do not prove real MySQL concurrency, gateway behavior or installed playback.

## Ask only the unresolved decisions, one at a time

1. Should commercial slot capacity remain separate from the existing manual Active-switch limit? Separate capacity was recommended but not explicitly accepted. Do not treat a general acknowledgment as a confirmed policy.
2. Confirm use of WooCommerce's configured currency and tax settings. No production monetary values have been supplied.
3. Initial package prices, included seconds, per-second rate and maximum duration can be configured later; leave prices unset and online purchasing disabled until complete.

Do not ask again which payment backend to use or whether invoice balances need migrating.

## Implementation sequence

1. **Reconcile source safely.** The main project was not a Git repository when copied. Compare the baseline with the latest main `updater` and preserve changes from other chats. Do not replace the main tree with the old isolated copy. Establish an isolated branch/workspace for continued work.
2. **Inventory and pricing administration.** Add the native Playlist Editor “Placement Inventory & Pricing” section and global Commerce settings. Explicit opt-in only. Keep legacy playlists/manual entries intact. Stable slot IDs must survive sorting and retirement; reductions must preserve current/future commitments. Provide safe availability views and non-sensitive config export.
3. **Finish persistence and transactional verification.** Validate all required columns, engines and indexes before marking migration ready. Prove simultaneous checkouts cannot oversell using actual MySQL/MariaDB transactions. Test replay, expired holds, reductions, rollback and partial migration failures. The current repository is a prototype, not production-approved storage.
4. **Verified quotes and WooCommerce cart/order integration.** Use supported WooCommerce CRUD/HPOS APIs and one financial ledger. Scope advertisers/customer access explicitly. Recalculate authoritative media duration, pricing and availability server-side. Persist complete quote and media/revision evidence on order items. Add persistent multi-placement carts; do not build invoice migration for the fresh launch.
5. **Payment confirmation and exceptions.** Use WooCommerce's gateway-confirmed server events, never a browser success page. Ensure idempotency, failed/abandoned payment handling, refunds/credits/manual complimentary actions and audit. Resolve a late payment after hold expiry without displacing a later booking. Configure PayPal sandbox in WooCommerce for testing.
6. **Storefront and portal.** Implement `[hwads_placement_store]`, safe public listing filters and authenticated purchase/creative/renewal management. Display only authorized venue/playlist information. No Box credentials or internal financial details in public payloads.
7. **Creative and publication integration.** Reuse revision-bound approval. Booked periods start/end as purchased even when creative is missing, pending, rejected or inactive. Support keeping previously approved creative live during replacement review. Longer replacements require paid top-ups before eligibility; shorter ones do not automatically refund. Renewals are new availability/pricing/payment transactions.
8. **Box enforcement.** Freeze booking identity and valid bounds in authenticated manifests; stop commercial content at exclusive expiry even offline. Preserve valid house/fallback content and disabled-device precedence. Implement reliable-time behavior for offline reboot before commercial playback can be enabled; do not assume network time or an RTC is present.
9. **Reminders and reporting.** Deduplicated configurable expiration notices without reserving renewals. Financial reports use WooCommerce; booking utilization and delivery reference stable bookings/order items. Keep financial totals separate from plays/impressions/QR/clicks.
10. **Installed acceptance.** Test on HWADSTEST with sandbox payments and backups: complete purchase → approval → publication → playback → expiration, future sequential bookings, contention, fresh customer permissions, replacements/top-ups, failures/refunds and offline behavior. Local adapters do not establish operational success.

## Release gate

After implementation, give the user a concise summary of completed features, migrations, tests and remaining gaps. Wait for explicit authorization before any version allocation, packaging, tagging or deployment. Do not run build scripts merely to test this work.
