# Hivertise 0.0.37 — Pricing tab, global defaults and Today engagement

Released November 29, 2026. Upload `dist/hivertise-0.0.37.zip` through WordPress Plugins. Includes all previously released fixes. No device software update or deployment is included.

## Placement Pricing

Open the company dashboard's Pricing tab. It contains company defaults, location rate summaries and selected location overrides. Fields populate automatically from global defaults when no override exists. SuperAdmins alone may edit pricing; venue roles receive no new pricing permissions.

Global defaults per placement per 30 days:

| Media | Included duration | Increment | Maximum | Examples |
|---|---|---|---|---|
| Image | 10 seconds | 5 credits/additional second | 20 seconds | 15s: 120; 20s: 145 |
| Video | 30 seconds | 3 credits/additional second | 60 seconds | 31s: 98; 45s: 140; 60s: 185 |

The base is 95 credits. Every whole-second allowance within these limits is available. Quantities and consecutive 30-day periods scale the quoted total. Hierarchy: location override, then company override, then global default. Existing explicit duration-band pricing remains unchanged; switch its pricing model explicitly to adopt per-second rates. Clearing a company override now restores global defaults. Confirmed reservations retain their original quotes, dates and allowances.

Pricing saves require the correct company/location scope, nonce, current revision and shared inventory lock. Other company/location settings are preserved.

## Today engagement

Select Today in the engagement date-range list and apply the filters. It uses midnight through the current day in the WordPress site timezone, across the existing engagement metrics and scoped reports. Previous-period comparison selects yesterday. Delayed offline reports can update totals later; these remain recorded events rather than unique people.

## Validation

SQL-backed tests cover all 80 allowed whole-second quotes, maximum duration rejection, custom increments, inherited pricing, quantity/period totals, permission denial, frozen bookings, atomic credit/inventory updates and concurrency. Existing engagement aggregation checks and tracked destination route regressions pass.

Temporary local WordPress/Chrome checks cover credit reservations, populated defaults, native company dashboard saves, inheritance resets, existing location rates, tab navigation, mobile controls, rejected stale/mismatched-company saves, Today selection/comparison/reload in a different browser timezone, and automated-request exclusion. PHP/JavaScript syntax, ZIP integrity, exact source parity and checksum are checked before delivery.

Live-hosting/Divi and physical Writer/TV acceptance remain outside local verification. Full Distribution, campaigns, fallback advertising and venue/survey work are not delivered features of this release. Internal Distribution foundation code remains isolated rather than being packaged as a completed feature.
