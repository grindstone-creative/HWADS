# Hivertise 0.0.27

The existing **Hivertise → Player Updates** table lists USB Writer records alongside playback devices. A Writer row links to its existing Devices record and shows that installations take place on the Writer station. The 0.6.11 station runtime does not report its installed version or accept remote installation, so the table shows **Not reported** and offers no install checkbox for that row. The existing player queue still rejects Writer IDs.

Install the Hivertise ZIP in WordPress as an update to the main plugin. The Writer keeps its existing ID, key, authorizations and 0.6.11 station package.

The local WordPress and Chrome regression checks that a Writer appears in both native Devices and Player Updates, links to the same edit screen from both, lacks an install checkbox and leaves playback-device selection in place.
