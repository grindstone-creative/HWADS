# Hivertise 0.0.36 — Company pricing and engagement filtering

Released November 29, 2026. Upload `dist/hivertise-0.0.36.zip` through WordPress Plugins. Includes all previously released fixes. No device software update or deployment is included.

Placement pricing now belongs to the parent company, with optional location overrides. SuperAdmins edit pricing in the native company/location editor. Existing location prices remain overrides; choose inheritance explicitly to use the company default. Confirmed reservations retain their original prices and dates. Billing retains credit adjustments, wallets, package references and history.

Recognized crawler, social-preview and explicit automated-client requests are excluded from new engagement counts. Existing HEAD/prefetch exclusions are shared across engagement routes. Redirects remain available. SuperAdmins can inspect bounded aggregate exclusion diagnostics in Settings; raw user agents, addresses and URLs are not retained. Historical counts are unchanged. Remaining traffic is not represented as verified human visitors or unique people.

## Validation

- SQL-backed pricing inheritance, default propagation, explicit overrides, missing pricing and forged permission checks.
- Manual credit, preserved legacy balances, immutable reservation quotes, duration capacity, transaction rollback and concurrency checks.
- Request classification, shared-ledger exclusion, private diagnostics, missing-user-agent handling and route destination preservation.
- Temporary local WordPress and Chrome: combined credit/reservation/native pricing, company/location inheritance, engagement routes and responsive Billing forms.
- PHP syntax, source/package parity, ZIP integrity and SHA-256 verification.

Local tests do not establish live-hosting/Divi or physical Writer/TV acceptance. Distribution, campaigns, advertiser fallback and venue/survey features remain pending under Amendment 01; this release does not expose unfinished modules.
