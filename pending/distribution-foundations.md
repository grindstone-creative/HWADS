# Next version — Distribution foundations

Started after the verified 0.0.36 release on November 29, 2026. This source is intentionally isolated from the released ZIP. The 0.0.37 release includes the completed pricing work described below; internal Distribution foundations remain in their isolated worktree and are excluded from the package. No deployment.

The internal Distribution foundation defines the nine approved destinations and one stable publishing identity per company/advertiser/platform. It checks existing account scope, explicit entitlement, active status and role preview on every lookup. Publishing identity is separate from content ownership; partner attribution and mere placement visibility grant no publishing authority. The initial own-content resolver rejects cross-organization artwork, including a user who belongs to both organizations. This identity is internal metadata, not a permanent QR or Tracking Link token.

Entitlements currently fail closed unless explicitly enabled in stored account data. No customer-facing setting, export endpoint or new Distribution menu is exposed yet. Existing tracking and export behavior are unchanged. The resolver does not establish approval, creative-version or publication readiness; those are required at the future publication boundary.

## Implementation order

1. Complete entitlement administration and approved cross-organization publishing permissions, preserving existing roles and receiving-location approvals.
2. Add permanent QR and separate Tracking Link publication identities with independent availability and immutable version/history contracts. Preserve all legacy link behavior.
3. Build individual creative and ordered export workflows, fixed orientation validation, redownload/revision behavior and seven-day generated-artifact cleanup.
4. Add campaign membership/history and event-union reporting.
5. Add explicitly chosen advertiser fallback within existing reservations, approved effective-content publications and trustworthy export/update status.
6. Run the full combined WordPress/browser, tracking, reservation and package checks before authorizing the next release.

Venue applications, audience intelligence and private surveys remain the separate approved track. SuperAdmins can view all results; organization ownership and explicit grants govern everyone else. Public venue pages offer an optional Visit venue website link. Pending Writer/content reporting is preserved in its separate worktree and requires reconciliation before inclusion.

Validation: standalone tests cover stable/distinct identities, unsupported destinations, forged organization IDs, dual-role isolation, role preview, inactive/disabled accounts, revoked scope and read-only placement access. Actual WordPress/Chrome verification covers existing account permissions and compatibility with Billing.

## Company Pricing tab correction

Placement Pricing is moved out of the native company/location metabox into a dedicated Pricing tab on the company dashboard. The tab contains company defaults, a location pricing summary and explicitly selected location overrides. Only SuperAdmins can save. The dedicated save path retains shared inventory locking, nonce checks, scope/parent validation and stale revision rejection; unrelated company/location fields and confirmed reservation terms are preserved. Dynamic tab navigation initializes pricing controls, with stacked labels and responsive cards. The subsequently approved global per-second defaults are detailed below. Included in release 0.0.37.

## Global per-second pricing defaults

Approved global defaults now apply when a company and location have no explicit pricing override: 95 credits per placement per 30 days, including images through 10 seconds and videos through 30 seconds. Additional image seconds cost 5 credits through 20 seconds; additional video seconds cost 3 credits through 60 seconds. Every whole-second duration within those limits is offered. Company Pricing fields automatically display these values when inherited, and SuperAdmins may customize base and incremental rates. Location overrides take precedence over company defaults, which take precedence over global defaults. Clearing a company override now returns to global pricing, rather than disabling reservations. Existing explicit duration-band configurations and frozen confirmed reservations are retained. Included in release 0.0.37.
