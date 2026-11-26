# Streaming formats: Netflix, Disney+ and implications for HWADS

Research date: November 17, 2026. Research only; no playback or encoding changes made.

## What “format” means

A codec compresses the video (H.264/AVC, H.265/HEVC, AV1). A container packages the streams (MP4, including fragmented MP4). A delivery protocol/presentation describes how a player requests segments and selects among encoded versions (HLS or MPEG-DASH). Changing only a filename/container does not change the codec or its decoding cost.

HLS can use MPEG transport-stream segments or fragmented MP4; Apple's current authoring specification requires fMP4 for HEVC. Its extension table lists `.m3u8` playlists, `.mp4` initialization/media files and `.m4s` media segments. This is a delivery ecosystem, not one special movie-file extension.

Source: [Apple HLS authoring specification](https://developer.apple.com/streaming/hls-authoring-specification-for-apple-devices.html).

## Netflix

Netflix's engineering team documents AVC/H.264, HEVC/H.265 and AV1 usage and explains AV1 deployment across compatible devices. Its December 2025 article reports AV1 carrying 30% of streaming at that time; that historical figure is not a verified November 2026 market share. The device-supported decoder and encoding choice matter alongside bitrate.

Source: [Netflix: AV1 — Now Powering 30% of Netflix Streaming](https://netflixtechblog.com/av1-now-powering-30-of-netflix-streaming-02f592242d80).

## Disney+

A Disney Streaming video-platform architect documented CMAF packaging and DASH/HLS interoperability across its services. This is direct engineering evidence about the packaging/delivery architecture, dating to 2021; it is not a complete current device-by-device codec matrix.

Disney's public help says the service selects a supported video format according to device capabilities. I did not find an authoritative complete current Disney+ delivery-codec matrix. Avoid describing every device/region as using a single codec.

Disney Advertising's public specifications, updated March 5, 2026, accept `.mov`/`.mp4` ads with ProRes or H.264, prefer 1920×1080 and specify constant frame rate. Those are ad-submission specifications; they do not establish the eventual format delivered to every viewer. Their 10–40 Mbps submission bitrate is not an appropriate automatic target for a small HWADS Box.

Sources:

- [Disney Streaming architect Zachary Cava — CMAF/DASH/HLS presentation and biography](https://www.streamingmedia.com/Conferences/East2021/Speakers/Zachary-Cava.aspx).
- [Disney+ video-quality help](https://help.disneyplus.com/en-GB/article/disneyplus-en-my-video-quality).
- [Disney+ advertising video specifications](https://files.disneyadvertising.com/MediaKit/Disney-Plus/disneyplus_video.pdf).

## HWADS implications — proposals, not measured findings

HWADS downloads complete media files, verifies them and plays the cached copies. Internet adaptive-bitrate switching is therefore a different problem from local decode/render stalls or delays between placements. Adopting HLS/DASH by itself would not establish that either local issue is fixed.

A reasonable shared test profile is MP4 containing H.264 video, SDR, 8-bit 4:2:0, constant 30 fps or the lower original frame rate, with 1080p or 720p variants chosen after visual/performance checks. Do not up-convert lower-frame-rate material just to reach 30 fps. AAC can be used if audio is retained; current HWADS browser playback remains muted.

The official hardware specifications list H.264 decoding up to 1080p30 for Zero 2 W. Pi 4 lists H.264 up to 1080p60 and HEVC up to 4K60. H.264 is the conservative common starting point across these models. Hardware capability does not prove that the installed application/driver is actually using it. Neither specification establishes native AV1 decoding; adopting AV1 should not be assumed to improve playback on these Boxes.

A future controlled trial could compare a representative original upload with a standardized H.264 MP4, record actual codec/profile/bitrate/frame rate, distinguish in-video stutter from between-slide gaps, verify the decoding path, and test next-placement preloading separately. No cause of the current lag has been established by this research.

Sources:

- [Zero 2 W specifications](https://www.raspberrypi.com/products/raspberry-pi-zero-2-w/).
- [Pi 4 specifications](https://www.raspberrypi.com/products/raspberry-pi-4-model-b/specifications/).
