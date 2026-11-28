# Included in 0.0.34: remove separate website-button metric

User requested removal after 0.0.32. Reconciled from `fix/remove-button-metric` into the 0.0.34 manual-credit build. Existing release ZIPs remain unchanged.

Removes redundant standalone Website-button clicks KPIs, placement/source/partner columns and chart choices from engagement and legacy visit reports. Preserves event collection/history and combined landing-page link totals. The individual destination breakdown retains the advertiser external URL, identified as Advertiser external URL. QR and embedded-ad metrics stay separate.

Validation: 88 scoped reporting/aggregation checks, dashboard Chrome interactions/mobile layout, PHP syntax; temporary WordPress installed-dashboard browser check. External destination records remain present and reconcile in the existing regression fixture.
