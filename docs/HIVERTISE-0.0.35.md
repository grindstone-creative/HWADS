# Hivertise 0.0.35 — Billing & Credits page design

November 29, 2026. Based on released 0.0.34. No device runtime change or deployment.

Billing now uses a bounded page width, a clear heading, a short credit-policy note and consistent white section cards. Every billing control has an explicit label above it. Longer explanations sit below the control, rather than pushing fields sideways. Account/amount and eligibility fields are grouped separately; the reason is a full-width textarea. Related fields align in two columns on desktop and one column on phones. Location rates, duration upgrades and the three package references use the same form design. The credit-adjustment section opens initially; pricing and package sections remain collapsible.

Advertiser accounts have clear Available / Reserved / Redeemed balance cards and a styled transaction history. History tables scroll inside their own card on small screens. Labels are explicitly associated with controls; help text is linked with aria-describedby. Native disclosure controls remain keyboard accessible. The stylesheet is scoped to billing and shared credit-form fields, leaving unrelated admin forms independent.

No changes to credit pricing calculations, approval or permission checks, credit eligibility, ledger transactions, reservation terms, WooCommerce deferral or historical tracking. Existing action names, request identities, nonces and field names are preserved. The shared input helper also stacks its labels in the existing credit reservation form.

## Validation

Temporary WordPress/PHP 8.3/SQLite plus local Chrome: actual page inspection at 1440, 900 and 390 pixels confirms labels above aligned controls, responsive column counts, associated labels and no page-wide horizontal overflow. The pricing/package sections are expanded and checked too. Desktop and phone screenshots are visually reviewed. Functional browser checks still cover SuperAdmin grants, replay/changed-intent handling, advertiser scope, native reservation confirmation, pricing/package saves, restriction history and approved-ad duration checks. SQL-backed credit and legacy/concurrency regressions, PHP syntax, release ZIP integrity/source parity and checksum pass.

Install the plugin ZIP through WordPress Plugins. No credit allocations, reservations or pricing changes are made by installing this presentation update. No live-site or physical-device deployment was performed.
