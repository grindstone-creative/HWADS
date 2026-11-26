# Version update and GitHub synchronization

Standing user instruction, November 25, 2026: keep GitHub updated with every version update.

1. Check local status and remote main before changes. Preserve work from other chats. Canonical released Hivertise source is plugin/hivertise; reconcile any isolated work explicitly, rather than copying an old tree over current source.
2. Implement and run checks appropriate to the change. WordPress plugin changes require a temporary local WordPress instance and browser. Record remaining live hosting/MySQL/Divi/physical-device limitations honestly. Avoid credentials, private configurations, live databases, logs and customer uploads.
3. Allocate the next unused version. Update plugin/runtime/theme headers and release notes. Build the installable package; refuse to overwrite existing releases. Validate ZIP integrity, source parity and checksum.
4. Update README/current-release references and validation notes. Add the new source, meaningful tests, notes, ZIP and checksum to Git. Release ZIPs are otherwise ignored, so explicitly git add -f the intended package or add an exact .gitignore exception.
5. Review the staged diff and file inventory. Commit, then push normally to the authorized repository. Never force-push or overwrite concurrent remote commits. Reconcile remote changes first if needed.
6. Verify GitHub's branch/commit SHA and current release header match the local commit. Only then report GitHub updated and deliver the package. If push fails, report the blocker and distinguish local completion from remote synchronization.

Use a normal commit per version update; tags/GitHub Releases can be created when requested. Source/version updates for companion themes/plugins and Hivertise Box follow the same synchronization rule. No website/device deployment is included.
