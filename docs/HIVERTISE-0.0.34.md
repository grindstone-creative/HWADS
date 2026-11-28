# Hivertise 0.0.34 — manual advertiser credit pilot

November 28, 2026. Reconciled from released 0.0.33, including its fixed QR behavior. No device runtime update or deployment. Includes the pending removal of the separate website-button metric. Unfinished Writer/content reporting remains separate.

## Approved pricing review incorporated

Source: the **Ad pricing review** chat, through its approved $1 nominal credit architecture and request to include the independent credit foundation in the next build. Whole credits; 95 credits buys one standard High Pockets placement for 30 consecutive local-calendar days. Reference packages: USD 95 / 95 credits, USD 180 / 190 credits, USD 255 / 285 credits. Actual recorded purchase values remain distinct from nominal credits. Purchasing/allocating credits does not reserve inventory. Location rates and duration options are configured separately; confirmed reservations retain their quoted terms.

WooCommerce checkout/payment hooks and credit-sales routes are disabled during this pilot, even if the old purchase-enabled option remains set. No product, order, payment, refund or live advertiser credit is created by installing the update. No default location price is silently applied. Complimentary venue placements and manually managed free playlists remain separate from advertiser credit wallets.

## Using the pilot

1. As **SuperAdmin**, open **Hivertise → Billing**. Configure **Location placement pricing** for each participating location. Set High Pockets to 95 credits per placement / 30 days. Included allowances are images up to 10 seconds and videos up to 30 seconds. Extra-duration prices remain blank/unavailable until explicitly configured; the chat's illustrative upgrade prices were not treated as final prices. An optional maximum reserved seconds per playlist rotation adds a separate duration-capacity check; zero means no configured duration budget.
2. Under **Add or adjust advertiser credits**, choose the advertiser, a positive whole-number credit allocation and a reason. Negative amounts remove eligible available credits without allowing an overdraft. Only SuperAdmin (`hpads_owner`) can adjust credits or pricing; HIVE Admin, account managers and advertisers cannot mint credits. Every change records its actor, reason, request identity and details.
3. Choose Manual allocation, Promotional, or Recorded purchase. Record actual USD payment only for recorded purchases; the form does not take payment. Promotional grants may have optional expiry, eligible locations and image/video restrictions. Those restrictions and recorded values remain visible in history. Package references are editable and do not grant credits automatically.
4. In a **reserved Ad Slots playlist**, choose **Reserve placements with credits**. Select advertiser, start date, media/duration, 30/60/90 consecutive days and quantity. The total updates before confirmation and is recalculated on the server under the shared inventory/credit transaction lock. A changed price requires a fresh review. Eligible location, credit restrictions, placement inventory and configured duration capacity are validated for the whole period. Assign an approved ad within the booked media/duration allowance; approval remains separate from payment.

Available, reserved and redeemed totals are shown per advertiser. Credits leave the available balance when a reservation is confirmed. Future active reservations are classified as reserved; they are classified as redeemed/spent when the period starts or is cancelled. These lifecycle totals derive from the frozen reservation ledger; there is no second monetary ledger or recurring payment. Manual cancellation does not automatically return credits. A SuperAdmin may make an audited credit adjustment after review. General expiration, final refund/cancellation policies, subscriptions and venue settlements remain deferred. Only explicitly configured promotional expiry is enforced.

## Existing data and safety

Existing reservations keep their dates, approved snapshots and entitlements. Their original calendar-month periods are not rewritten. Existing one-credit-per-placement balances remain a **separate legacy entitlement**, not silently multiplied, repriced, merged with, or spent as $1 credits. SuperAdmins must review any such balance before issuing a new-model allocation. Old reservation-entry routes cannot spend one credit under the new model.

New reservations freeze location rate, duration allowance/upgrade, period, quantity and total. Immutable ledger allocations reference their original credit grants, preserving purchase values and restrictions. Replays do not double-credit or double-reserve; changed intent cannot reuse an existing request identity. Credit/inventory/audit write failures roll back together. Expired promotional credits remain visible historically and cannot be spent. Unknown legacy duration capacity fails closed when a duration budget is configured.

Schema 4 adds nullable `credit_terms` to existing Ad Slot reservations. Installation checks the new column before marking the schema upgrade complete. No historical records are deleted. The pilot reuses the existing credit-account/ledger transaction storage and shared Ad Slot lock.

## Reporting change included

Removed standalone **Website-button clicks** KPIs, chart choices and report columns. Advertiser external-URL destinations remain individually tracked in **View links**, with history preserved; combined landing-page link totals still count each action once. QR and embedded-ad metrics remain separate.

## Verification

- SQL-backed domain checks cover 30-day/DST periods, whole-credit prices, legacy separation, SuperAdmin-only grants, idempotence/changed-intent rejection, actual purchase values, duration upgrades, price protection, rollback, promotional eligibility/expiry, negative adjustments and ledger reconciliation. Concurrent advertisers cannot oversell the last slot or spend on a failed reservation. Historical credit/inventory regressions and paid-slot replacement checks pass. WooCommerce-disabled assertions replace enabled-checkout expectations for this pilot.
- An actual 0.0.33-to-0.0.34 ZIP upgrade adds the new schema column while preserving legacy balances, reservation dates and entitlements; an old enabled-purchase flag cannot activate checkout. The complete browser workflow is also exercised on this ZIP-upgraded installation.
- Temporary WordPress/PHP 8.3/SQLite plus local Chrome checks real role permissions, advertiser-scoped billing, manual grant form/retry, live reservation quote and native playlist confirmation, persisted pricing changes, package settings, restriction details and approved-creative duration enforcement.
- The 88 reporting/aggregation checks and dashboard browser interactions/mobile layout preserve destination totals while removing the redundant button metric. USB archive reuse and exported QR geometry/timestamps remain verified. PHP/JavaScript syntax and package integrity/source parity/checksum are checked.

No live hosting/MySQL concurrency test, physical TV/Writer write, real money collection, WooCommerce checkout or deployment is claimed. Local synthetic records contain no customer data. Test the manual-credit workflow before enabling any later payment integration.
