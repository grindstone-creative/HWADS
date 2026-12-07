# Hivertise 0.0.64

- **Choose replacement** opens a window-sized picker. **Use this ad** applies that row immediately. Selecting checkboxes and choosing **Add selected ads** fills open playlist positions. The footer stays visible while the list scrolls.
- **Engagement → QR & landing → View links** opens and moves to the existing landing-page breakdown, with each recorded destination, its click count, and its sources. The direct link preserves the report’s date and placement filters and works when JavaScript is disabled.
- Includes the 0.0.63-RC1 draft and landing changes. **Save Draft** keeps edits private. Authors can explicitly replace or withdraw a submission. Review actions bind to the submitted revision. WordPress and Divi autosaves preserve review state. Landing links use the native ad permalink with short signed parameters and continue resolving older signed links.

## Verification

- Local WordPress and Chrome verified a one-click replacement and a two-ad bulk add persisted after reload. The scrollable list and fixed footer were checked at desktop and phone widths. Paid and managed playlist regression checks passed.
- Local WordPress and Chrome followed an actual venue embed to a published landing page, recorded three clicks across two destinations and verified counts of two and one in the report. The venue website source count, direct report with JavaScript disabled, and phone layout passed. The 88 Engagement aggregation checks and the dashboard browser suite passed.
- Local WordPress and Chrome verified the draft, submission, withdrawal, resubmission, stale-review safeguards, and publication workflow in both playlist editors. The Divi autosave regression and native landing/signed-link checks passed.

For the venue check, make one replacement from the picker and click a link on a published landing page. Open **View links** for the same placement and reporting period to see the destination and its count.
