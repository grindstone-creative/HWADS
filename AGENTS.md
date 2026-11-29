# Hivertise project instructions

- Use HIVE branding and Hive device / Hive devices in client-facing text. Existing internal HPADS/HWADS identifiers remain for compatibility.
- The user's cPanel has neither Terminal nor MultiPHP INI Editor; use available graphical controls or hosting support.
- For WordPress plugin changes, use a temporary local WordPress instance and local browser, then deliver an installable ZIP. Do not request staging/admin access unless explicitly asked to work on that site.
- Keep communication concise; omit routine narration unless required by the host.
- Preserve native WordPress editors, approval/permission controls, saved/published separation, historical snapshots and tracking integrity. Custom media/bulk workspaces are appropriate where specifically requested.
- Current canonical plugin: plugin/hivertise. Historical HWADS notes/tests may describe an older model. Do not replace current source with an older copied tree.
- On every authorized version update follow docs/RELEASE-WORKFLOW.md: reconcile source, test, allocate a new version, package without overwriting, commit and push source/tests/docs/ZIP/checksum, then verify the remote commit. Report blockers honestly. Synchronization never implies deployment.

- Form design: put labels above controls, align field widths, use consistent spacing and grouped sections, and check desktop/mobile layouts. Keep explanatory text below fields rather than inline with inputs.
