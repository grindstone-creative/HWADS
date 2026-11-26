# HWADS 0.15.26 — external QR arrival counting

QR destinations with a configured, valid external URL now redirect directly to that URL from the signed QR tracking route. The visit records one QR arrival, without a synthetic HWADS landing-page load or website-button click. The external URL is read from the frozen publication; query parameters such as Ticket Tailor's ref=hwsite are preserved.

QR destinations without a valid external URL continue to the HWADS landing page. That sequence records a QR arrival and, when the landing endpoint is requested, a separate landing load. Ordinary visits to an HWADS landing page continue counting landing loads, even if that page offers an external website button. Explicit website-button clicks retain their own link channel.

Older unsigned Box QR links through hpads_ad with hwads_source=qr now bypass the landing counter when a valid external destination exists. They retain the existing qr_legacy classification and do not invent publication attribution. Invalid signatures remain rejected; HEAD requests do not count visits; unsafe external schemes do not get redirected.

Install hwads-0.15.26.zip through WordPress plugin upload. No Box package, republishing or SSH action is required for existing QR links served by this updated installation. Older links pointing to another WordPress installation are handled by that installation's plugin, not this one.

Existing historical events are unchanged: the data does not prove which past landing requests were only part of a QR redirect. Test with a new scan after updating; external QR arrivals should no longer increase HWADS landing-page loads.

Validation: eight isolated scenarios exercise the real exit-based QR and landing routes with host adapters: signed external/internal QR, unsigned legacy external QR, ordinary internal/external-configured landing page requests, unsafe destination, invalid grant and HEAD. Modified PHP syntax and archive integrity/source parity pass. A physical scan against the live WordPress installation remains to be verified.
