@AGENTS.md

# CLAUDE.md

`AGENTS.md` is upstream's (Akeeba's) agent guide and is imported above unchanged. This file holds only what this fork
adds on top of it, so that merging from `upstream` never conflicts here. Where the two disagree, this file wins.

## Overrides of AGENTS.md

- **Commits and tags: ignore AGENTS.md's "Git: commit and tag outside the sandbox".** That section describes Akeeba's
  1Password signing setup, which this fork does not use. Commit and tag with the repository's own git configuration,
  sandboxed like any other command, and do not force or forbid signing either way (no `-S`, no `--no-gpg-sign`).
- **Memory: ignore AGENTS.md's "Recording new memories".** Record memories for this fork in Claude Code's own memory,
  as usual. `.claude/memory/` is upstream's: still read its files when their triggers in AGENTS.md match, but do not
  add to or edit them, since every change there would conflict on the next merge from `upstream`.

## Joomla changelogs

A release's `changelog` column holds the plain-text CHANGELOG section of that version. `stream.php` adds
`<changelogurl>` to an update only when it is non-empty, pointing to the non-SEF
`index.php?option=com_ars&view=update&task=changelog&format=xml&id=<stream>`, which `Common::buildChangelogXml()`
renders. Items are HTML-escaped inside CDATA because Joomla echoes them verbatim. The glyphs (`!` security, `#` fix,
`$` language, `+` addition, `~` change, `-` remove, `^` note) live in three places that must agree:
`Administrator\Helper\Changelog`, releasemaker's `Configuration\Section\Release` and buildfiles'
`ChangelogCheckTask`. Release Maker's `changelog` update format mirrors this endpoint to a static file and, with
`changelog_url`, rewrites each `<changelogurl>` in the mirrored stream with a regex, so keep the element free of
attributes and child nodes.

## Plugin Events

`onARSBeforeDownload` (`Site\Event\BeforeDownloadEvent`) is raised by `Site\Controller\ItemController::download()`
once a download has passed the item, release and category access checks and `ItemModel::preDownloadCheck()`, before
hit counting, logging and sending the file. The `ars` plugin group is imported first; system plugins get it too.
Its getters are `getItem()`, `getRelease()`, `getCategory()` (the tables) and `getUser()` (the identity the download
runs as, which is the Download ID's owner when the request carries one). A plugin refuses with
`refuse(string $message, int $code = 403)`, which stops propagation. ARS then logs the failed attempt through
`logFailedDownloadAttempt()` but never calls `reportUnauthorisedDownload()` (so no ban, even with `banUnauth` on),
logs out a Download ID login, and answers with that status (anything outside 400-599 becomes 403) and the message as
`text/plain`, never with the `no_access_url` redirect: update clients follow redirects and would try to install the
page. `respondRefused()` ends the request with `close()`, which exits, so it must log out itself: the `finally` in
`download()` does not run after exit. Keep the message short and free of markup.
