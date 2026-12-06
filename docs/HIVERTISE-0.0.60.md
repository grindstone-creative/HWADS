# Hivertise 0.0.60

## Ad landing page content

- Restore saved Classic Editor copy on ad landing pages when the frozen publication has an empty legacy `main_text` value and its own saved body contains the ad copy.
- Resolve the fallback from the same published snapshot. Draft edits remain private until normal approval and playlist publication.
- Keep title, media, shared layout and each visibility option independent.

## Validation

- Local WordPress 6.8 and Chrome verify the rendered landing page keeps saved Classic copy alongside the title and ad media, including desktop and mobile widths.
- The browser check confirms the media loads and the mobile page has no horizontal overflow.
- Historical signed publication behavior still uses the immutable published snapshot; users must save and republish if the copy is absent from that snapshot. No live customer database or Divi installation was accessed.
- No deployment is included.
