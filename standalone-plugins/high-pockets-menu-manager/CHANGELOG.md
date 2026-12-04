# 0.10.6 — original canvases use shared Pages editor

- Represent original Landscape and Portrait canvases as the first two entries in the shared Pages editor.
- Use the shared section blocks and master menu content/prices for original and added pages; legacy TV URLs now publish from those two page renders.
- Add configurable Custom page size, starting text size, and page inset under Menu Manager Settings.
- Keep Print PDF editing and the stable Landscape/Portrait published URLs.

# 0.10.5 — original pages in the thumbnail strip

- Add the existing Landscape TV and Portrait TV canvases to the page thumbnail navigation.
- Selecting either original thumbnail opens its existing canvas editor; added pages continue in the shared page canvas.

# 0.10.4 — lightweight page thumbnails

- Render thumbnails at preview size for efficient visual navigation.

# 0.10.3 — Canva-style page navigation

- Show a centered page canvas with a bottom thumbnail strip for switching between pages.
- Keep page properties and block appearance controls in the editor sidebar.

# 0.10.2 — page text appearance and section splitting

- Add per-block controls for heading, item name, description, price and section detail font, size, color, weight, italic and alignment.
- Keep every master section available in the Add section selector and label the section split action consistently.

# 0.10.0 — additional menu pages

- Add Page on an existing menu: Letter portrait, Letter landscape, TV portrait, TV landscape and Custom positive whole pixel dimensions, including 1 × 1.
- Each added page has its own layout, color/background image and individual PDF or PNG export. Original print/TV templates and their URLs remain unchanged.
- Reuse master sections through linked blocks. Split a section into contiguous item ranges; edit each split point and independently position/size each block. The final block follows through the end, including newly added master items. Current item order, names, descriptions and prices are read from the master menu, without duplicated page copies.
- Save draft with overflow/overlap errors. Publish validates every original output and added page, lists page/block errors with navigation, and commits all files under one revision only when valid. Server checks coverage, geometry, overlaps and rendered-source freshness. Failed publications preserve the previous live files.
- Compare and download added-page revisions. Older revisions from before a page existed remain usable. Export/import retains added pages and their background media.
- Existing Hivertise placements retain their original output binding and continue using the established approval and cached-image playback workflow. Added page files are separate exports, not automatic reassignment of existing placements.
