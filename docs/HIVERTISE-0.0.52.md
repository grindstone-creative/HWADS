# Hivertise 0.0.52

Website embeds now draw from the location’s regular published playlists. When a location has an enabled Playback mix, the website carousel follows the same playlist weights and its fallback playlist. Otherwise it follows the location’s existing Primary, Secondary, and House playback settings.

The Website editor no longer has a separate source-playlist picker. Its responsive preview uses the current published location mix, and the existing Website embed code and display controls remain in place. Menus appear on the website when they are part of the location’s regular playback setup.

## Verification

- Temporary local WordPress and browser: weighted website editor preview and public embed, display controls, responsive sizing, and engagement tracking passed.
- Temporary local WordPress and browser: approved Community updates appeared in both the website feed and a newly generated USB export; the unchanged embed URL continued working.
- JavaScript syntax, Python fixture syntax, and Git whitespace checks passed.
- Physical website hosting and device playback were not part of this change.
