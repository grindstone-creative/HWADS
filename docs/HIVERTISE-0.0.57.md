# Hivertise 0.0.57

Ad landing pages show the shared title and media above the ad’s saved editor body. The two existing visibility checkboxes independently suppress their output and remove the corresponding shortcode-only Divi rows. When both are unchecked, the shared header is omitted. The title and media shortcodes remain saved in the shared page.

The ad’s Classic or Divi body renders separately below the shared header at its own layout width. Existing shared templates can retain their legacy ad-content module while it is removed from the rendered header. Legacy title and media shortcodes in saved ad bodies are likewise suppressed during rendering to prevent duplicates. Manually authored headings and images remain part of the body. New ad bodies start blank.

The selected shared layout stays assigned. For future template edits, keep the title and media in separate dedicated rows. The published landing still uses the ad’s published snapshot. Preview uses the draft.

## Validation

- PHP lint, legacy content and Divi initialization checks, and installable ZIP integrity and source parity.
- Temporary WordPress 6.9.1 and Chrome coverage at desktop and mobile widths for all four visibility combinations, independent row removal, body order, legacy placeholder compatibility, and media fit. Divi containers were modeled in WordPress. Verify with the installed Divi version on the site.
