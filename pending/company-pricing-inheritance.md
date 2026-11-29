# Released in 0.0.36: company pricing defaults and location overrides

Requested November 29, 2026; included in the subsequently authorized 0.0.36 release.

Placement pricing is now in the native parent company and location editors, rather than Billing. The company defines its default rate, upgrades and duration capacity. Locations without `credit_pricing` inherit the complete company configuration; an explicit location override wins. A location's Pricing source selector can remove that override and return to inheritance. Effective saved pricing/source is shown in context. No missing price is invented.

The user confirmed **SuperAdmins only** may edit both defaults and overrides. Other users get a read-only summary, and forged pricing input is rejected on the server. Native saves preserve the existing revision check and use the shared inventory lock for pricing changes. The retired standalone global pricing action no longer writes settings.

Existing location rates remain explicit overrides; nothing is silently promoted to a company-wide default or erased. Existing confirmed reservations retain their frozen quote and dates. Credit grants, ledger rules and package references remain in Billing. Included in the 0.0.36 plugin package.

Validation: SQL-backed inheritance/override/default propagation, missing price and permission checks, credit/concurrency/legacy regressions; temporary WordPress/Chrome native company/location updates and inheritance reset; existing credit grant/reservation/pricing/package/creative-duration browser regression. PHP/JavaScript syntax and diff checks pass.
