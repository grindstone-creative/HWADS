# Hivertise 0.0.61

Fixes the mismatch between signed ad landing links and the ad editor’s **View Ad** link, and corrects plain landing copy rendering.

- Signed landing URLs now use the ad’s native `/ads/<slug>/` permalink while retaining the signed publication ID and tracking context. The page uses one WordPress singular context and the selected immutable publication.
- The native ad editor now keeps plain Classic Editor copy classified as ad text instead of tagging it as a custom Divi layout. Saving plain copy clears a stale custom-layout marker; Divi module content remains a custom layout.
- Plain HTML ad text is rendered through the standard safe WordPress shortcode/paragraph path, outside Divi’s builder-only content filters. Divi module layouts continue through Divi rendering.
- Added regressions for plain versus Divi body rendering, signed permalink path and publication pinning, and visible frozen body text.

Validation: the landing-content standalone regression passed (24 assertions); the local WordPress/Playwright landing-page suite passed, including shared ad layout and Classic Editor copy on desktop and mobile; PHP lint passed for the changed runtime files. The broader native-permalink fixture could not initialize its demo placement under the local Playground setup, so the signed-link browser case remains to be run in a working local fixture. The site’s live publication 146 contents were not available for direct database inspection. No deployment.
