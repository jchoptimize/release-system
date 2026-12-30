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
- **E2E stack: ignore AGENTS.md's "The e2e matrix is committed, not configured".** This fork keeps its own
  self-contained harness, because upstream's depends on `docker/e2e/` in the private `akeeba/buildfiles`, which this
  fork's `../buildfiles` does not have. When merging from `upstream`, keep this fork's
  `tests/integration/docker/{run.sh,env.dist,docker-compose.yml,Dockerfile.php,Dockerfile.web,config/e2e-vhost.conf}`,
  `tests/integration/README.md` and `tests/integration/inbox/readme.txt`, but take upstream's tests and fixtures
  (`tests/integration/src/`, `tests/integration/assets/`). `JOOMLA_MATRIX` lives in
  `tests/integration/docker/env.dist`, with the same value as the default in `run.sh`. It is a list of
  `JOOMLA:PHP[,PHP...]` pairs, not a cross product. For each supported Joomla version, run the **lowest** and the
  **highest** PHP that both ARS *and* that Joomla version permit, plus any **PHP major-version boundary** inside that
  window: the edges are where incompatibilities live, and each pair costs a full site provision. Today: ARS allows
  `>=8.1 <8.7`; Joomla 5.4 requires PHP 8.1+, Joomla 6.x requires 8.3+; the newest published `php:*-fpm` image is
  8.5. Hence `5.4:8.1,8.5 6.0:8.3,8.5 6.1:8.3,8.5 6.2:8.3,8.5`. Recompute the pairs whenever a floor moves, a Joomla
  minor or a PHP is released; `run.sh` enforces both floors and refuses an impossible pair.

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

`onARSResolveDownloadID` (`Site\Event\ResolveDownloadIDEvent`) is raised by `Site\Model\ItemModel::getUserFromDownloadID()`
when no published add-on Download ID matches the `userid:downloadid` in the request, never for a primary one. Its getters
are `getUserId()` (as sent) and `getDownloadId()`. A plugin that knows which user that ID stands for on this site calls
`resolveTo(int $userId)`, which stops propagation, and ARS runs its own lookup again as that user. So a plugin can only
correct the user ID: a revoked Download ID, or another user's, stays refused. It exists for users moved here from another
site under new IDs, whose sites still send the old one (jch-optimize.net's plugin is `plg_ars_jchimportedusers`, in
`../tmpl_g5-jchoptimize`). Keep the knowledge of any other extension in the plugin, not in ARS.
