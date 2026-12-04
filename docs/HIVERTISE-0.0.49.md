# Hivertise 0.0.49

Native ad saves now submit composed featured images as compressed JPEGs instead of large PNG data URLs. This prevents ordinary ad artwork from exceeding the server's hidden-field size limit. Browser output is capped to the server's 2,073,600-pixel limit. The server accepts old PNG payloads and new JPEG payloads, validates their actual image type, and saves JPEG attachments with the right MIME type and file extension. Existing custom images and the save-with-warning fallback remain intact.

## Checks

- PHP syntax and standalone image validation passed.
- Temporary WordPress Playground verified JPEG decoding, attachment creation, MIME type and file extension.
- Writer tests passed for the 60-file case, readback verification, timezone-aware FAT32 mounts, receipts and failure handling.
- JavaScript and Python syntax checks passed.
- The local browser pixel test could not start because the installed Chrome process exits with `SIGABRT`; the test remains available in `tests/featured-image-browser.mjs`.
- No live site or physical drive was changed. FAT32 timestamp display on pi007 and Mac still needs a hardware confirmation.
