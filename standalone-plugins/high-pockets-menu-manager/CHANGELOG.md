# 0.10.0 — additional menu pages

- Add Page on an existing menu: Letter portrait, Letter landscape, TV portrait, TV landscape and Custom positive whole pixel dimensions, including 1 × 1.
- Each added page has its own layout, color/background image and individual PDF or PNG export. Original print/TV templates and their URLs remain unchanged.
- Reuse master sections through linked blocks. Split a section into contiguous item ranges; edit each split point and independently position/size each block. The final block follows through the end, including newly added master items. Current item order, names, descriptions and prices are read from the master menu, without duplicated page copies.
- Save draft with overflow/overlap errors. Publish validates every original output and added page, lists page/block errors with navigation, and commits all files under one revision only when valid. Server checks coverage, geometry, overlaps and rendered-source freshness. Failed publications preserve the previous live files.
- Compare and download added-page revisions. Older revisions from before a page existed remain usable. Export/import retains added pages and their background media.
- Existing Hivertise placements retain their original output binding and continue using the established approval and cached-image playback workflow. Added page files are separate exports, not automatic reassignment of existing placements.
