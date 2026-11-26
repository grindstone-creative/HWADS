# HWADS Box 0.5.5

Preserves each server-supplied signed QR URL in the local active playlist. This lets QR arrivals identify the displayed published version and revision, including cached/offline playback. Older plugins without this field retain the previous QR URL fallback. Updating from 0.5.4 forces a fresh manifest fetch through the existing client-version check.

Install HWADS plugin 0.15.16 before deploying this Box package. No playback-engine, display-output, update-scheduling or installation/provisioning change is included. Device identity, settings and local media are preserved by the existing updater.
