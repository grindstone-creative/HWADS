HWADS Base 1.0.0
A standalone classic WordPress theme. No parent theme, page builder, external fonts or frontend JavaScript framework is required.

INSTALL
WordPress: Appearance > Themes > Add New > Upload Theme. Choose hwads-base-1.0.0.zip, install and activate.
Use Appearance > Customize for the site logo, title and menu. Use Settings > Reading to select a static homepage if desired.

HWADS CONTENT
Use WordPress blocks or the installed Classic Editor. HWADS shortcodes, published iframes and landing-page shortcodes remain handled by the HWADS plugin. The theme retains the normal content filters, wp_head, wp_body_open and wp_footer hooks. Standalone HWADS embed endpoints retain their own layout.
For a page containing just embeds, choose the "HWADS Canvas (no header or footer)" page template. It still loads normal WordPress/plugin hooks.

LIMITATIONS
Divi layouts and et_pb_* shortcodes require Divi; this theme does not convert them. Use a clean page for embed tests. Changing themes does not deactivate builder add-on plugins; deactivate unused add-ons separately during isolation testing. This theme does not repair the currently undiagnosed WordPress request stalls.
Local PHP syntax and template-hook checks have been run. Installation on your WordPress host and live HWADS behavior still need verification.

LICENSE
GNU General Public License v2 or later. No third-party theme assets bundled.
