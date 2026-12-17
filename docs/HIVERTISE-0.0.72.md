# Hivertise 0.0.72

## Photo placements

- In the Ad Editor, choose **Add photos** to add JPG, PNG or WebP images to a placement. Use **Earlier**, **Later** and **Remove** to arrange the photos. The first photo becomes the cover.
- The whole placement uses one schedule and one approval. The website and Hivertise Box advance through the photos one per turn. The same QR on each photo opens the full published album. A placement’s website button can still link to the advertiser’s site.
- **Image sizing** applies to all photos in the placement. **Fit** shows the full photo with padding as needed. **Fill** covers the display and crops the edges. **None** centers the photo at its original pixel size. Playback uses the selected TV orientation. Videos use the existing validation.
- In **USB exports**, **Include every album photo** gives each eligible photo a slide, up to the 100-slide limit for a device export. The usual option rotates through the photos as the weighted export gives the placement turns. A Hivertise USB Writer can download the generated ZIP with either option. The last generated mode is also used when Writer checks for updates for that TV.

## Runtime

Hivertise Box 0.6.17 supports albums during connected and offline playback. Earlier Box versions play the album cover. USB TVs use the numbered files in the new export.

## Verification

- Local WordPress and Chrome saved and reordered a three-photo placement. The test checked Fit, Fill and None with an 1800 × 1200 source, confirmed the signed QR opened its published gallery, and observed all three photos rotating in the website embed.
- The default single-group USB plan kept one slide for the placement. The all-photos plan produced a downloadable ZIP with three numbered JPEGs. The schedule regression also passed.
- Reviewed the editor at desktop and mobile widths and the gallery at mobile width. All 156 Hivertise Box tests passed. USB Writer passed 52 tests with five platform-specific skips.
- Physical TV playback and QR scanning remain to be verified.
