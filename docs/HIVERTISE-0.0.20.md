# Hivertise 0.0.20 — user form restoration and credential autofill

November 27, 2026. Not deployed. No Box update required.

## Role restoration

Reproduced the reported mismatch in 0.0.19: setting the select to Venue Admin without a change event, then dispatching a restored-page pageshow event, left venue choices hidden and the global-role description visible. The previous test exercised explicit role changes but missed restored selections. This reproduces the screenshot state; the exact installed browser/password-manager sequence was not traced.

The form now resynchronizes on pageshow, focus, role input/change, form interaction/reset and immediately before submission. Venue/advertiser roles require a membership with inline guidance that preserves entered content, reveals the correct choices and focuses the first option. Hidden unrelated fields remain disabled. Unknown roles are no longer described as global. The server retains all permission and membership validation and now distinguishes missing membership from an incompatible membership rather than combining both into “memberships only.”

## New-account credentials

The team-user form and new username/email/display-name inputs discourage autocomplete. The initial password uses the standard autocomplete="new-password" hint; username/email disable automatic capitalization and spell checking. This form creates another account, not a login for the current account. The existing login/profile/reset forms and saved passwords are unchanged. Browser/password-manager autofill hints are advisory; custom managers and explicit user-selected saved credentials can override them. No injected credentials are silently cleared, logged or stored outside normal account creation.

## Validation

Temporary actual WordPress 7.1.5/PHP 8.3/SQLite and local Chrome reproduced the old mismatch and verified restored Venue Admin/Advertiser Admin selections, required-membership inline blocking, retained typed values, successful account creation and reopening with correct memberships, plus submit-time resynchronization without a prior role-change event. Checked new-password/form/username autocomplete attributes and initially blank new-account fields. The original all-role visibility/disabled-state suite, existing Designer assignment retention, shorter-password creation and server required/mixed-membership/unauthorized checks remain covered. All 64 PHP files and edited JavaScript pass syntax checks; ZIP integrity and source parity pass. A real saved-credential browser profile, installed hosting/MySQL and licensed Divi were not tested or modified.

Fixtures: tests/team-role-restoration-blueprint.json and tests/team-role-restoration-browser.mjs; use the disposable WordPress only. No test endpoints or customer credentials ship in the plugin ZIP.

Install hivertise-0.0.20.zip through Plugins → Add New → Upload Plugin. Close/reopen or reload Add New User after updating so the new script is used. Choose Venue Admin, select its venue membership and enter the new user's own initial password. Check the same flow with a saved-login password manager. No Box update is needed. Existing users, passwords, ads, publications and reporting remain intact. Google Fonts browsing remains tabled; other pending work is unchanged.
