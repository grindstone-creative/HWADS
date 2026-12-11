# Hivertise 0.0.69

The native editor applies each ad form once. A follow-up WordPress update in the same request can now finish without rechecking the form against the revision it just saved. A successful save reaches WordPress's normal confirmation and browser-backup cleanup. Saves from an older editor tab still protect newer edits and restore submitted fields for review.

The issue was reproduced on 0.0.68 with a follow-up post update after the ad had already published.
