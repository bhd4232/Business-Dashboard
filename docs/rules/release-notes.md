# Rule: release notes are part of every commit

Part of `CLAUDE.md` (moved here unchanged on 2026-11-11 to keep that file short). Mandatory. Read before every commit.

- **Before any `git commit` / `git push`, write the release note first.** Add or update the entry in `CHANGELOG.md` describing the change (follow `docs/release-policy.md`: categorize as major, minor, patch, security, hotfix, or maintenance, with Added/Fixed/Security/Technical Notes sections). A commit without a matching CHANGELOG entry is not allowed.
- Also keep the working log in `UPDATE_NOTES.md` current — it describes what a pending commit contains, ending with the commit status line.
- Write the `CHANGELOG.md` entry **in the same task** as the change, under the matching `Unreleased` section (`Added`, `Changed`, `Fixed`, `Security`, or `Technical Notes`) — never defer it to a later request. Documentation-only edits whose sole purpose is maintaining `CHANGELOG.md`, `UPDATE_NOTES.md`, `PROJECT_GUIDE.md`, or the agent instruction files (`CLAUDE.md`, `AGENTS.md`) do not need a recursive changelog entry.
- When the user asks to keep an update ready for commit, document it in `UPDATE_NOTES.md` with the date, reason, important changed files and verification results, so the user can tell what belongs in that commit.
- When adding or changing a module, update `PROJECT_GUIDE.md` with what changed, the important files/routes and how to verify it. Do not leave major implementation details only in chat.
