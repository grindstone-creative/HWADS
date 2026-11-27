# PixelYourSite Free compatibility probe

Disposable local WordPress only. Do not upload these fixtures to a real site or bundle them in the Hivertise ZIP.

Tested candidate: PixelYourSite Free 11.4.7 from https://downloads.wordpress.org/plugin/pixelyoursite.11.4.7.zip . SHA256: `03c676b93c7609ef80719e6015485f8279ea90e5d4911bac60041ae30322d2a3`.

The provider is downloaded/extracted outside the repository and mounted as `/wordpress/wp-content/plugins/pixelyoursite`. Its real entry point is `facebook-pixel-master.php`. No vendor source is modified. Mount the current Hivertise source at `/wordpress/wp-content/plugins/hivertise`.

Run `prepare.py /private/tmp/hivertise-pys-test/blueprint.json` from the repository, then start the official Playground CLI with that blueprint and the two plugin mounts (local port 9450). Use one worker for deterministic fixture state. The blueprint disables automatic login, activates the plugins, creates disposable real Hivertise publications and a normal WordPress page, installs the local-only guard/controller and sets a known disposable admin password. The browser test signs in to that disposable account; it never uses real credentials.

Run `browser.mjs` with the local URL in `HIVERTISE_TEST_URL` (default http://127.0.0.1:9450). Optionally set `HIVERTISE_PYS_RESULTS` to a temporary JSON path. The normal visitor context uses a non-headless user-agent string and the provider's `pys_js_bot_detection_options` filter disables its webdriver signal only in this disposable instance. This permits controlled automation; it is not a production bot-policy change.

Browser foreign requests are fulfilled locally without contacting destinations. Server WordPress HTTP calls are blocked and the provider's separate Meta SDK send path is stopped by `pys_disable_server_event_filter` before transport. Pixel/measurement IDs and token are dummy values. Assertions examine local browser queues and SDK formatting, not delivery, attribution, Meta Events Manager or GA4 DebugView. The fixture does not test real WooCommerce checkout, licensed Divi, specific consent-management plugins or live MySQL.

Tests cover normal-page tag placement, custom browser APIs/context/action IDs, duplicate GA4 queue behavior, initial denied-consent behavior, unchanged direct QR routing and native retry/HEAD/prefetch rules, real internal landing/editor-link attribution, and the standalone embed gap. The browser emits its real visible-impression payload; because Playground's keepalive response did not complete reliably, that same payload is replayed to the actual WordPress REST endpoint and its database acknowledgement is checked. Do not count this as a pass for installed browser keepalive transport. There is no production Hivertise-to-provider adapter in this fixture.

`controller.php` is administrator-only and returns disposable fixture metadata. It also demonstrates the unregistered-custom-property gap in the Meta mapper and explicit SDK custom-property augmentation. Never copy this endpoint or `guard.php` to a public site.

Stop Playground and destroy the disposable instance after running. No Hivertise source/version/package, website or Box is changed by this probe.

For compact setup the fixture publishes through the supported legacy/unpaid route with library mode disabled. The public tracking handlers are the current source. Modern Ad Slot purchasing/approval UI is not exercised. See RESULTS-2026-11-27.json for the seven functional observations and explicit gaps.
