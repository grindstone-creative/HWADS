# Hivertise 0.0.67

- Each successful ad save loads a fresh editor page. WordPress previously reused the same success URL, so a cached response could show “Post updated” while containing an older form revision.
- If a newer edit really exists, the editor protects it and restores the submitted fields for review. Landing-page checkboxes now show the restored choices on the first render.

## Verification

Local WordPress and Chrome reproduced the 0.0.66 warning by replaying an older success page. With the fix, consecutive saves updated the public title and image settings immediately, including with Divi active. The test also verified that a genuinely newer edit was protected and that the restored fields could be reviewed and saved.
