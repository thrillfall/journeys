# Changelog

All notable changes to this project will be documented in this file.

## [0.38.3] - 2026-12-22
### Fixed
- Video rendering: camera RAW files (`dng`, `cr2`, `cr3`, `nef`, `arw`, `orf`, `rw2`, `raf` and the rest of Nextcloud's `image/x-dcraw` family) are no longer picked for journey videos or the year in review. ffmpeg cannot decode most of them, and with the looped still input it retried the failing frame forever at full CPU. They still belong to their journey and album (#47).
- Video rendering: `ClusterVideoFilePreparer` decodes one frame of every still before it goes to the renderer and skips, with a log warning, any it cannot read, so no other unreadable photo can stall a render either.

## [0.38.2] - 2026-12-17
### Fixed
- Video rendering: the portrait renderer skipped the closing `trim` when a chunk held a single segment. `zoompan` emits `d` frames for every looped input frame, so that still ran for several minutes; chunked renders (any source over 13 MP) whose last chunk held one segment ended in a frozen, silent tail, e.g. 336 s of video over 71 s of music. Single segments now take the same trim and fade-out as every other chunk.

## [0.38.1] - 2026-12-09
### Fixed
- PostgreSQL: three queries on `oc_photos_albums` compared the unquoted `user` column, which PostgreSQL reads as the database session user, so they never matched. Video rendering failed for every album ("No images found for user" / "Album not found or empty"), renaming a journey did not rename its Photos album, custom names were not carried over after re-clustering, the year in review had no journey chapters, and `journeys:list-clusters` listed no Photos albums. They now use the query builder (#45).
### Changed
- CLI: `journeys:render-cluster-video` and `journeys:render-cluster-video-landscape` now say why an album has nothing to render instead of always printing "No images found for user."

## [0.38.0] - 2026-11-19
### Added
- Videos: **Year in review.** A film of about five minutes of one year: an opening montage, a large heading for every month, a map card (from home to the destination, with name and dates) before every journey away from home, a slide where a chapter changes, and a closing card with the year in numbers (trips, days away, countries, farthest distance from home, photos). Journeys get about 70 % of the photos, weighted by length; the everyday photos of each month share the rest. Screenshots are left out.
- Background job `YearReviewJob`: from 28 December to the end of the year it queues the year in review once per user for everyone with automatic videos on (`autoGenerateVideos`), in their preferred orientation. There is no button for it in the app.
- CLI: `journeys:render-year-review <user> <year> [--landscape] [--max-images N] [--dry-run]` renders it right away; `--dry-run` only prints how the photos split across chapters.
- Video rendering: optional `VideoStyle` for both renderers (chronological landscape stacks, fixed order and size, chapter headings, per-file xfade transitions). Journey videos render as before.
- DB migration: `journeys_videos.album_id` becomes nullable, new column `review_year`; year videos show up in the *Videos* view.
- l10n: German translation of the year-in-review card texts.

## [0.37.0] - 2026-11-13
### Added
- UI: **Trips and Videos in the Journeys app.** The app page gets a navigation with *Travel diaries*, *Trips* and *Videos*. Trips shows journeys as cards with cover, date range, video chips and a menu to rename, render portrait or landscape, or open the album in Photos. Videos lists rendered videos and pending renders, plays them in the Nextcloud Viewer, and renders any Photos album via a picker. Both work on phone screens.
- Trips: a trip is a journey away from home with at least one night. Day trips and journeys near home are hidden behind an "Also show excursions" switch. `TripClassifier` decides; without a known home only the night counts.
- API: `GET /api/journeys`, `PUT /api/journeys/{albumId}/name`, `GET /api/videos`, `GET /api/albums`, `POST /api/albums/{albumId}/render` (`JourneysController`).
- DB migration: `is_away` on `journeys_cluster_albums` (older rows are classified on first listing from the album's photo coordinates) and table `journeys_videos`, which links each rendered video to its album.
### Changed
- Settings: the personal settings page keeps only clustering, home and video defaults; the journey list, manual album render and video list moved into the app.
- Video rendering: auto-render now only queues trips (away from home and at least one night), no longer day trips.
- A renamed journey keeps its videos; videos rendered before this release are still matched by name.
### Removed
- Routes `personal_settings/clusters`, `update_cluster_name`, `render_cluster_video`, `render_cluster_video_landscape` and `rendered_videos`.
### Fixed
- Videos: landscape videos were listed as portrait when the file name had no parentheses around "landscape".
- Clustering: `ClusteringManager` called the private `HomeService::getHomeFromConfig()`.
- UI: toasts on the app page rendered unstyled over the header.

## [0.36.2] - 2026-11-04
### Fixed
- UI: the personal settings page scrolled sideways on phones, hiding the Landscape render button. Long journey titles widened the grid tracks past the viewport; grid tracks and cards may now shrink below their content, render buttons ellipsize, and a wrapped card meta line no longer starts with a separator dot.

## [0.36.1] - 2026-10-17
### Fixed
- Journals: the day photo picker and the entry auto-fill were empty for photos that reach the user through a share (user, group or Team / Circles share), even though Memories shows them (#43). The user's own picker now offers shared-in photos, bounded to each share's subtree and the Memories timeline. A trip member's library consent still exposes only that member's own photos, not what was shared with them.
- Clustering: `--include-shared-images` / "include shared images" dropped group and Team (Circles) shares. Shares were matched on `share_with = <uid>`, which only holds for direct user shares; the Files_Sharing mount row is now what counts.
- `MemoriesScope`: a share or jailed mount inside the timeline path was scoped with its mount-relative internal path against the source storage, so only the mount's root folder matched and none of its contents.

## [0.36.0] - 2026-10-17
### Added
- Video rendering: **clips from the trip's videos (#9).** Personal setting `includeVideoClips`, on by default — clips add about 30 % render time on a long trip but not peak memory (measured: 4.3 GB peak ffmpeg RSS with clips vs 4.9 GB without on a 92-item trip, since a clip replaces a high-resolution still). `VideoStorySelector` gives videos of at least 2 s about 12 % of the slots (max 15), `VideoClipExtractor` cuts a ~4 s excerpt from the middle and normalizes it (h264, CFR 30 fps, AAC, long edge ≤ 1920), and both renderers play it as a `clip` segment at native speed. A clip that does not match the canvas orientation is fitted over a blurred fill of itself.
- Video rendering: clip sound is mixed in by `VideoRenderPrimitives::muxSoundtrack()` at the clip's position on the timeline. Clips are levelled towards −20 dB (max +20 dB), and the music ducks by 16.5 dB with a 1 s ramp in dB around each clip. Measured A/V offset is under one frame on Pixel MP4, iPhone HDR MOV and variable-frame-rate sources, including across render chunks.
- `tests/e2e/av_sync_check.py` and section 5 of `tests/e2e/RELEASE-E2E.md` to verify clip sync before a release.
### Changed
- Video rendering: 3-photo landscape stacks hold one second longer; the extra time goes to the centre pause.
- Video rendering: segment durations are snapped to whole frames so chunked renders keep clip sound and picture aligned.
- `appinfo/info.xml` now declares `<php min-version="8.2"/>` (Composer already required it).
### Fixed
- Video rendering: the segment after a GCam motion photo was cut to ~0.8 s. The time-stretch ran as `setpts` after `fps`, so `tpad` never padded the trailer, its stream ended where the outgoing xfade began, and ffmpeg 7 skipped the start of the next segment. The stretch now happens on the input (`-itsscale`).
- Video rendering: a finished video was read into a PHP string before saving, which exhausted `memory_limit` for outputs around 300 MB and left a 0-byte file in `Journeys Movies`. It is streamed now.
- `occ journeys:render-cluster-video` description no longer claims "images only".

## [0.35.2] - 2026-10-15
### Fixed
- CLI: `journeys:list-clusters` and `journeys:remove-all-albums` set their name only via the static `$defaultName`, which newer Symfony Console (Nextcloud 35) no longer reads, so `occ` aborted with "cannot have an empty name". Both now call `setName()` in `configure()` (#44, thanks @rauchc).

## [0.35.1] - 2026-08-29
### Fixed
- **Clustering stays inside the Memories timeline (#41).** `oc_memories` is wider than what Memories shows: the indexer walks the whole home tree by default (`memories.index.mode` = 1) while the timeline is narrowed at *query* time to the user's `timelinePath`, minus `.nomedia` / `.nomemories` subtrees and dot-folders. Reading the table raw clustered photos the user had deliberately kept out of Memories — ebook covers turning up next to holiday pictures, as reported.
- New `MemoriesScope` service reproduces those query-time rules as a SQL predicate; every read of `oc_memories` goes through it. The home branch of `ImageFetcher` and both `DiaryPhotoFetcher` branches get the full predicate (timeline paths, the mounts inside them, and their exclusions).
- `ImageFetcher::fetchImagesByFileIds()` left-joined `oc_memories`, so a fileid with no index row at all was usable for video rendering and diary entry locations. Inner join now; it stays un-timeline-scoped on purpose, since an entry mixes photos from several consented libraries.
- The Group Folder branch joined `oc_mounts` by `storage_id` without scoping to the mount's root subtree, so it could reach sibling folders on the same storage. The allowed-root predicate now bounds it, the way the share branch already bounded itself.
### Changed
- `includeGroupFolders` / `includeSharedImages` get the `.nomedia` / dot-folder exclusions only, not the timeline-path restriction. They are opt-ins by name that already scope themselves by mount, and a Group Folder mounted next to rather than inside the timeline path must not silently vanish from a setting that promises to include it.
- `tests/e2e/RELEASE-E2E.md` gains section 4 covering both checks, and `CLAUDE.md` documents the index-vs-timeline distinction.

## [0.35.0] - 2026-08-26
### Added
- **Automatic clustering is opt-in.** Opening the Journeys app asks once — "Yes, enable clustering into journeys" or "Not now" — and a switch under Personal settings → Journeys changes it later. Both answers are stored, so the question is asked once either way (#34).
- New `AutoClusterSetting` service holding the rule in one place, shared by `DailyClusteringJob`, `PersonalSettingsController` and `DiaryController`. New endpoints `POST /diary/clustering-consent` and `POST /personal_settings/auto_cluster`; the diary index now returns `clusteringAnswered`.
### Changed
- `DailyClusteringJob` skips accounts that answered no. For an account that has never answered it keeps clustering when there is any prior trace of the app (tracked albums, or any stored `journeys` user setting) and skips a fresh account — an existing install never silently stops, and a new one never produces albums of scanned receipts before anyone was asked.
- Journals remain independent of clustering: the diary reads the Memories index and its own tables and never touches albums.

## [0.34.0] - 2026-08-26
### Added
- Journals editor: **a month calendar in the day picker**. Days that hold photos are highlighted and show their photo count, days that already have an entry are marked with a dot, and picking a day fills the date input (#33).
- New endpoint `GET /diary/journals/{id}/photo-days?from=&to=`, backed by `DiaryPhotoFetcher::countsByDay()`. It reads the same sources as the day picker — the caller's own library plus consenting members' libraries for days inside the journal's date range — so the counts can never advertise a day the picker would refuse to open. Days are grouped in PHP: MySQL's `DATE()`, PostgreSQL's cast and SQLite's `date()` disagree on truncating a datetime column.
### Fixed
- Journals: the "completed" badge used `--color-success` as a text colour, but that token is a background tint in both themes (`#D8F3DA` light, `#11321A` dark) — the badge read pale green on white. It uses `--color-success-text` now.

## [0.33.0] - 2026-08-25
### Added
- Journals: **description** — a journal can carry a short description under its title, written in the editor and shown in the journal list and on the public page. The column, the API and the public template already had it; there was simply no way to type one (#32).
### Fixed
- Journals: the day photo picker found nothing on installs where photos are not in a plain filesystem home storage. Object storage names the home storage `object::user:<uid>`, and photos on external storage or in a Group Folder live in a different storage altogether. `DiaryPhotoFetcher` now merges the home storage under both ids with every non-share mount in the user's own files tree, and `isImageInWindow` uses the same scope so a consent check accepts exactly what the picker offered (#35).
- Clustering: the same `home::<uid>` assumption made `ImageFetcher` return zero photos on object-storage installs. Its raw SQL now also uses the `*PREFIX*` placeholder instead of a hardcoded `oc_`.
- PostgreSQL: `user` was unquoted in the raw queries against `*PREFIX*photos_albums`, where it resolves to the database session user rather than the column. Every tracked album looked deleted, the tracking table was wiped at the start of each run, and the daily job re-created the full album set every day without removing the previous copies (#39, thanks @torvalstrom).
- PostgreSQL: `fetchImagesByFileIds()` built its `datetaken` fallback with the MySQL-only `FROM_UNIXTIME`, so saving a diary entry's photo selection answered HTTP 500. The fallback is applied in PHP now (#40, thanks @torvalstrom).
- PostgreSQL: `SimplePlaceResolver` called PostGIS functions on `memories_planet_geometry.geometry`, which Memories stores as PostgreSQL's built-in `polygon` type — the lookup threw once per photo per run and silently degraded to the per-file fallback. It uses the built-in geometric operators, which match Memories' GiST `poly_ops` index, and a failing lookup is logged once instead of once per point (#36, thanks @torvalstrom).
- Nextcloud 35: `RemoveAllAlbumsCommand::execute()`/`configure()` lacked the return types Symfony Console 7 declares — a fatal error that aborted `occ app:update --all` (#37, thanks @CarlSchwan).
### Changed
- Compatibility: declare support for Nextcloud 35 (`max-version` bumped from 34 to 35).

## [0.32.0] - 2026-08-06
### Added
- Journals: **completion flag** — the owner can mark a journal as finished (and reopen it). `completed_at` on the journal row; owner-only, like publishing. Deliberately presentational: a completed journal stays fully editable.
- Journals: **travel stats** — days, countries, distance travelled and photo count, shown in the journal list, the editor and the public page. `days` is the calendar span from the first to the last entry (not the entry count); `distanceKm` sums great-circle hops over the chronologically ordered geolocated entries and is omitted entirely below two points, so a journal without GPS shows no distance rather than "0 km".
- New pure `JournalStats` service (unit tested) plus `POST /diary/journals/{id}/completed`. The journal list computes stats from one grouped entry query and one photo-count query — no query per row.
- DB migration `Version0503Date20260806`: `journeys_journals.completed_at`.
### Fixed
- Journals public page: the distance used hardcoded German thousands separators; it is locale-neutral now.

## [0.31.0] - 2026-08-06
### Added
- Journals: **shared photo libraries**. Any member of a journal can switch on "Let the others pick from my photos"; from then on the other members' day picker also lists that member's photos and can attach them. Consent is per journal, self-service (you can only set your own), and revocable — revoking hides the library again but keeps photos already attached.
- The exposure bound of a consent is the journal's date window: only the consenting user's photos taken between the journal's first and last entry date are listed, previewable or attachable. Enforced on all three surfaces (`journalDayPhotos`, `libraryPhoto`, `setEntryPhotos`), plus the existing member check — a non-member gets 404 everywhere.
- New endpoints: `POST /diary/journals/{id}/library-consent`, `GET /diary/journals/{id}/day-photos`, `GET /diary/journals/{id}/library-photo/{fileid}` (previews a not-yet-attached photo under its owner's storage; `/core/preview` only serves your own files).
- DB migration `Version0502Date20260806`: `journeys_journal_consents`, keyed on `(journal_id, user_id)` rather than the membership row, so users who have access via a group can consent too. Rows are removed with the journal and on account deletion.
### Changed
- Journals editor: the collaborators box is visible to every member (it hosts the consent switch); membership management stays owner-only. The picker groups tiles by contributor and labels foreign ones.

## [0.30.0] - 2026-08-06
### Changed
- Journals: an entry's photos are stored in **capture-time order** — `setEntryPhotos` merge sorts the whole selection by `datetaken` (new `taken_at` column, cached from the Memories index) instead of submission order, so a collaborator's photos interleave into the day's timeline instead of being appended after everyone else's. Photos Memories has no capture time for keep their submitted order and go last.
- Journals editor: dropped the manual ‹ › photo reorder arrows (they fought the automatic order).
### Fixed
- Journals: the day auto-seed and photo pickers no longer offer video files. `oc_memories` indexes videos too, so GCam motion clips (`*.TS.mp4`, `*.LS.mp4`) sitting next to their stills were attached as entry photos, 404'd on preview and rendered as black tiles. Already-attached videos are left alone (removing them silently on the next save would be data loss); remove them with ✕.
### Added
- DB migration `Version0501Date20260805`: `journeys_entry_photos.taken_at` + `(entry_id, taken_at)` index, backfilled from `oc_memories.datetaken` with `sort_order` re-derived, so existing entries become chronological too.

## [0.29.0] - 2026-08-05
### Changed
- Journals public page: the timeline defaults to **newest day first** (the oldest/newest toggle still flips it), matching the editor.
- Journals list: order by effective date `COALESCE(start_date, created_at) DESC` — a journal with no entries has a NULL `start_date`, which sorts last in `DESC`, so freshly created journals used to drop to the bottom of the list.
- Journals editor: same-day entries tiebreak on `sortOrder`/`id` descending, so the most recently added one reads first (matches the public page).
### Fixed
- Journals public page: the footer credit line was pinned to the viewport bottom (NC core styles any public-page `<footer>` as `position: fixed`) and covered the travel map.
- Tests: `ImageFetcherTest` errored since 0.28.1 (constructed `ImageFetcher` with 0 of its 2 injected dependencies). It requires a live DB, so it is now explicitly skipped and the unit suite is green again.

## [0.28.1] - 2026-07-09
### Fixed
- Nextcloud 34: clustering crashed with `Call to undefined method OC\Server::getDatabaseConnection()`. `ImageFetcher` now receives an injected `IDBConnection` instead of the server-container getter that NC 34 removed.
### Changed
- Internal: replaced the deprecated `\OC::$server->query()` with `->get()` in the list-clusters command.
- Packaging: declare the Photos app as a required dependency.

## [0.28.0] - 2026-06-28
### Added
- Journals editor: per-photo captions — click any attached photo to write a short caption. Captions show on the public page beneath the photo and in the lightbox, and survive photo reordering and re-picking a day's selection.
### Changed
- Journals public page: larger base font for more comfortable reading.
### Fixed
- Journals public page: the per-entry location label could render as unreadable low-contrast text (e.g. yellow on a colored background) depending on the theme; it's now a high-contrast pill that reads on any theme.

## [0.27.1] - 2026-06-26
### Changed
- Internal: migrated controller route annotations (`@NoAdminRequired`, `@NoCSRFRequired`, `@PublicPage`) to PHP 8 attributes for forward-compatibility with future Nextcloud majors that drop docblock-annotation support. No behavior change.

## [0.27.0] - 2026-06-26
### Changed
- Compatibility: declare support for Nextcloud 34 (`max-version` bumped from 33 to 34).
- Dependencies: raise minimum PHP to 8.2 to match Nextcloud 34's supported PHP range.

## [0.26.1] - 2026-06-26
### Fixed
- Journals public page: full-size lightbox images now `loading="lazy"` instead of all downloading on page load. The lightbox is `display:none`, but a browser still fetches a non-lazy `<img>` inside it — so a long trip (e.g. 21 days × ~15 photos) pulled tens of MB of hidden full-size images before any interaction. They're now fetched only when a photo is opened; thumbnails were already lazy.

## [0.26.0] - 2026-06-25
### Added
- Journals public page: travel map showing the route between geolocated days — an OpenStreetMap basemap with a route line and numbered stops, rendered and cached server-side and served as a plain `<img>` (no client JS, no CSP changes; shown when 2+ entries have distinct coordinates). Tile source is overridable via the `mapTileUrl` app config value.
### Changed
- Journals public page: removed the Nextcloud logo and the "Nextcloud – a safe home…" footer for a cleaner shared page.
- Diary entry location: the representative coordinate is now a medoid (an actual photo location) instead of the average of all photos. A day whose photos span a wide area (e.g. both shores of a bay) no longer averages out to a point in open water, so its map marker sits on land where photos were taken.
- Journals editor: the new-day date now defaults to today, so adding today's entry is a single click — the button reads "Add today" and switches to "Add day" once you pick a different date. Entries are always listed newest day first.

## [0.25.1] - 2026-06-25
### Added
- Journals public page: oldest/newest sort toggle for the day-by-day timeline (pure-CSS, no JS — the public-page CSP forbids inline script).
### Fixed
- Journals editor: action buttons (back/title/share/delete) overflowed off-screen and were untappable on narrow/mobile screens; the header now wraps and gives the title its own full-width row.
- Journals public page: low-contrast grey text was hard to read (especially in dark mode) — colors are now theme-aware, plus a tighter small-screen layout (smaller headings, denser photo grid).

## [0.25.0] - 2026-06-24
### Added
- Journals: new **Journeys** sidebar app for keeping a travel diary — create a Journal, add day entries auto-seeded with up to 20 photos spread evenly across that day, write text, and curate/reorder photos (multiple entries per day allowed).
- Public sharing: publish a Journal to a revocable public link — server-rendered, mobile-friendly timeline with per-day locations, a visited countries/cities overview, cover photo, a prev/next photo lightbox, and OpenGraph link previews. Photos are served only through the token, scoped to that Journal.
- Collaboration: share a Journal with users or groups (native sharee picker, honoring core share-enumeration settings). Full co-edit; contributors add photos from their own library, anyone can remove; membership/publish/delete stay owner-only. Deleting a user purges their Journals and contributions.
### Changed
- Place names: diary locations prefer an English/Latin-script name over the local script (e.g. *Greece* not *Ελλάς*) and skip OSM timezone polygons. Shared resolver, so clustering album/video names improve too.

## [0.24.3] - 2026-05-07
### Fixed
- Video rendering: per-location subtitles for multi-city trips now use city names instead of sub-city districts (e.g. *Paris* instead of *13e arrondissement*, *Frankfurt am Main* instead of *Süd*). The resolver now picks both a city (admin_level 8/7/6) and a suburb (most specific ≥8) per photo; if the journey spans 2+ distinct cities it captions with the city, otherwise it falls back to the suburb so single-city trips still get intra-city differentiation.

## [0.24.2] - 2026-05-07
### Changed
- Settings: personal-settings sidebar entry now shows a globe icon (`actions/public.svg`) instead of the generic settings cog, making Journeys easier to spot in the personal-settings menu.

## [0.24.1] - 2026-05-07
### Changed
- Settings: clustering settings (basics, near/away thresholds, video & home, save / start-clustering buttons) are now grouped under a collapsible "Clustering settings" header — collapsed by default so the journeys grid is visible without scrolling past the configuration cards. Open/closed state persists in browser `localStorage` under `journeys.settingsExpanded`. The summary line shows the last clustering run timestamp at a glance so users know the daily cron is alive without expanding.

## [0.24.0] - 2026-05-07
### Added
- Settings: user-editable journey names. Each journey card has a pencil button that opens a modal to set a custom name (e.g. "Christmas 2024", "Family reunion", "Sabbatical") on top of the auto-derived location/date title. The custom name becomes the card heading, the Photos album title, and the video title overlay; the auto-derived name is kept as a smaller secondary line and remains the source of truth in `oc_journeys_cluster_albums.name`.
- Clustering: custom journey names survive `--from-scratch` reclustering. Before purge, `AlbumCreator::getCustomNameSnapshot` captures each named album's file IDs; after rebuilding, `CustomNameReassigner` greedily attaches each old name to the new album with the highest file-ID Jaccard overlap (≥ 0.5). Names whose best match falls below threshold are dropped. Robust against algorithm changes, place-resolver improvements, and retroactive photo additions that shift cluster boundaries.
- DB migration: new nullable `custom_name` column on `oc_journeys_cluster_albums` (Version0404Date20260507).
- API: `POST /apps/journeys/personal_settings/update_cluster_name` accepts `{albumId, customName}`. Empty `customName` clears the override and restores the Photos album title to the auto-derived name.

## [0.23.6] - 2026-05-07
### Added
- Clustering: tracked journey albums whose photos have all been deleted are now removed automatically on the next clustering run (daily cron, OCC, or settings UI). New `AlbumCreator::pruneEmptyClusterAlbums` runs ahead of fetching/clustering so it executes even on days with no new photos. Stale tracking rows pointing at albums that were deleted externally are cleaned at the same time. Manual albums and tracked albums that still hold photos are untouched. Closes #24.

## [0.23.5] - 2026-05-06
### Added
- Video rendering: per-location subtitles now also overlay portrait videos (previously landscape-only). Reuses the `showLocationSubtitles` toggle and the same group/5s-cap/single-location-suppression behavior.

## [0.23.4] - 2026-05-06
### Added
- Video rendering: landscape videos now overlay per-location subtitles that fade in/out per location group (capped at 5s). Suppressed automatically when the journey resolves to a single place. New `showLocationSubtitles` user setting (default on).

## [0.23.3] - 2026-05-05
### Fixed
- Video rendering: landscape chunked merge no longer collapses output to a fraction of expected length. `ClusterVideoRendererLandscape::mergeChunks` now probes each chunk's actual on-disk duration before computing cumulative `xfade` offsets; previously it trusted the renderer's formula-based `holdDuration*N + transition` figure, which overstated chunks containing motion-photo segments shorter than their nominal slot. The inflated offsets pushed `xfade` past the end of the running merged stream and ffmpeg silently dropped subsequent chunks. Reproduced on a 96-image / 8-chunk cluster: output went from 57s to 225s (expected). Different layer than the 0.23.2 orientation-filter fix that targeted the same symptom.

## [0.23.2] - 2026-04-28
### Fixed
- Video rendering: landscape videos are no longer truncated. Image selection for the landscape renderer now pre-filters to landscape-orientation candidates instead of inheriting the portrait-biased mix from the user's `videoOrientation` setting. Previously a 120-image selection from a multi-week journey produced a ~1-minute landscape video because `ClusterVideoRendererLandscape::filterLandscapeFiles` dropped every portrait frame after sampling, leaving only ~30–40 usable inputs.

## [0.23.1] - 2026-04-27
### Fixed
- Video rendering: always chunk renders and pick chunk size from the largest source image (16 / 12 / 8 / 4 segments per chunk for ≤8 / ≤16 / ≤32 / >32 MP). The previous "render in one pass unless any input >13 MP" gate let typical phone-camera albums (12 MP) feed 60+ simultaneous `-loop 1 -i image.jpg` decoders to ffmpeg, which kept enough raw frame buffers resident to OOM-kill the renderer mid-album. Each chunk now runs as its own ffmpeg process so peak RSS is released between chunks. Verified end-to-end on an 88-image cluster.

## [0.23.0] - 2026-04-26
### Added
- Settings: filter toolbar above the journeys list — year, month, and free-text location/name search with a result counter and a "Clear" reset, so instances with many journeys stay manageable.
- Settings: new "Rendered videos" section lists every `.mp4` in `Documents/Journeys Movies/` (mtime, size, "Open in Files" deep link).
- Settings: per-journey `▶ Watch` badge appears when a rendered video exists for the cluster and links straight to the file in the Files app.
- Backend: new `GET /personal_settings/rendered_videos` endpoint backed by a `RenderedVideoLister` service; `listClusters` now returns `hasVideo`, `videoFileId`, `videoName` per cluster.

### Changed
- Settings UI: rebuilt the journeys list as a compact, mobile-friendly card grid (replacing the previous HTML tables). Each card shows name, dates, photo count and place on a single line; render buttons sit side-by-side and stay legible at narrow widths.
- Settings: render endpoints (`render_cluster_video`, `render_cluster_video_landscape`) now enqueue a `RenderClusterVideoJob` instead of running ffmpeg synchronously inside the HTTP request. The page returns instantly, the user no longer has to keep the tab open through a multi-minute render, and behavior matches the existing daily-cron auto-render path.
- Settings: render-button labels shortened to `Portrait` / `Landscape` so cards stay compact; the full action ("Re-render landscape video", etc.) lives in the button's title tooltip.

## [0.22.4] - 2026-04-26
### Fixed
- Video rendering: cap ffmpeg's decoder, filter, and encoder thread pools to 2 each (`-threads 2 -filter_threads 2 -filter_complex_threads 2`) to bound peak memory in `zoompan`/`xfade` filter graphs. With ffmpeg's default of `nproc`, concurrent full-resolution frame buffers had OOM-killed or frozen multi-core servers rendering large albums.

## [0.22.3] - 2026-04-25
### Changed
- Video rendering: per-cluster image cap now scales with trip length so multi-week journeys produce longer recap videos. The previous fixed default of 80 images stays in effect for trips up to a week, then climbs by 4 images per extra day up to an absolute cap of 120 (≈3:30 at the default 2.5 s per image). The `--max-images` CLI flag still acts as an explicit override.

## [0.22.2] - 2026-04-23
### Changed
- Clustering: merge pass now absorbs tiny GPS-noise clusters (below `minClusterSize`) that sit between two same-country clusters. Fixes cases where a single-photo cluster with a device-default coordinate (e.g. a spurious Hong Kong fix during a New Zealand trip) blocked adjacent legs from being stitched together. The noise image is preserved in the merged cluster, not dropped.
- Clustering debug: `--debug-splits` now prints `MERGE (through noise)` events with the absorbed cluster's size, fileid, datetime, and coordinates.

## [0.22.1] - 2026-04-23
### Changed
- Clustering debug: `--debug-splits` now emits `NO MERGE` events when the merge pass rejects a pair on country grounds (null country on either side, or name mismatch). Includes resolved country strings, image coordinates, and fileids for the cluster boundary. Helps diagnose cases where adjacent clusters in the same country are not being stitched (e.g. Memories Places index missing admin_level=2 for a coastal area).

## [0.22.0] - 2026-04-23
### Changed
- Compatibility: declare support for Nextcloud 33 (`max-version` bumped from 32 to 33). Verified clean of APIs removed in NC 33 (`IJob::execute`, `IQueryBuilder::execute`, `Files::buildNotExistingFileName`, legacy Search provider classes).

## [0.21.0] - 2026-04-22
### Added
- Clustering: new post-clustering merge pass that stitches adjacent clusters in the same country within 7 days, fixing over-splitting of multi-city road trips and long vacations with photo-less rest days. Away-from-home clusters only; near-home clusters never merge.
- Settings: new "Merge adjacent journeys in the same country (within one week)" toggle in Personal Settings (default on).
- CLI: new `--no-merge` flag on `journeys:cluster-create-albums` to disable the merge pass for debugging.
- CLI: `--debug-splits` now prints `MERGE (same country)` events when adjacent clusters are merged.

## [0.20.3] - 2026-04-22
### Changed
- Video rendering: extracted shared primitives from portrait and landscape renderers into a new `VideoRenderPrimitives` trait (~350 LOC duplication removed). No behavior change; both orientations verified end-to-end.

## [0.20.2] - 2026-02-13
### Changed
- Cron: Reduced `recentCutoffDays` from 5 to 2 in the daily clustering job to align with the OCC command default.

## [0.20.1] - 2026-02-13
### Fixed
- DI: Moved `VideoRenderJobScheduler` service definition inside the XML structure in `services.xml` so auto-generated video rendering jobs are correctly scheduled by the daily clustering cron.

## [0.20.0] - 2026-02-10
### Added
- Clustering: optional date-range scoping to limit which photos are clustered.
- Personal Settings: set an optional "Only cluster from/to" range; daily cron honors it.
- CLI: `--from`, `--to`, and `--last-years` options for `journeys:cluster-create-albums`.

### Changed
- CLI: when no date range is provided via CLI flags, the command falls back to the user's configured UI date range.

## [0.19.6] - 2026-01-05
### Changed
- Cron: Daily clustering job now logs “no images found for user” as info instead of warning.

## [0.19.5] - 2025-12-18
### Fixed
- Clustering: when `--include-shared-images` is enabled, only include images from incoming shares (exclude outbound shares shared by the user).

## [0.19.4] - 2025-12-18
### Fixed
- Clustering: exclude generated videos in `Documents/Journeys Movies/` from clustering input.
- Clustering: more robust timestamp parsing & deterministic sorting to avoid spurious splits when including shared images.

### Changed
- CLI: `--debug-splits` output now includes raw boundary indices plus source (`home/shared`) and location context (`loc=...`, `prevGeo`).

## [0.19.3] - 2025-12-17
### Added
- CLI: `--debug-splits` for `journeys:cluster-create-albums` prints why clustering starts a new cluster (time/distance exceeded amounts and home-aware boundaries).

## [0.19.2] - 2025-12-17
### Fixed
- Clustering: shared image inclusion is now scoped to the shared mount root subtree (prevents pulling unrelated files from other users' storages).

## [0.19.1] - 2025-12-16
### Added
- Clustering debug: When clustering with shared images enabled, the OCC output prints which shared images were included per created cluster (fileid, path, datetaken, datetaken_ts).

## [0.19.0] - 2025-12-16
### Changed
- Video rendering: verified compatibility with FFmpeg 7.x (CFR handling, fades); recommend FFmpeg 7.1+.
- Both orientations end on a still frame when available to ensure reliable fade-outs even after motion clips.
- Landscape retains chunking/logging parity with portrait.

## [0.17.2] - 2025-12-05
### Added
- Clustering OCC command streams cluster creation details immediately as albums are generated.

## [0.17.1] - 2025-12-04
### Fixed
- Clustering now skips screenshot-style images (missing EXIF camera metadata, PNG/WebP, screen keywords) so they no longer appear in albums or videos.

## [0.17.0] - 2025-12-04
### Changed
- Video rendering now prefers photos with faces for video generation
### Fixed
- Personal Settings: "Prefer photos with people when building videos" checkbox now persists its saved value after page reloads.

## [0.16.0] - 2025-11-28
### Added
- Personal Settings: new "Include shared images" toggle now includes shared mounts in clustering and video workflows.
- CLI: `journeys:cluster` prints per-source image counts (home, group folders, shared) for easier debugging.

### Changed
- Surface a warning when shared inclusion yields no matches so users can verify share visibility.

## [0.15.1] - 2025-11-24
### Changed
- Place resolution now automatically falls back to Memories tables when GIS functions are unavailable or fail.

### Upgrade Notes
- Drop existing Journeys albums and re-run clustering to rebuild album titles with the new fallback behavior.

## [0.15.0] - 2025-11-24
### Added
- Video selection now prefers photos with faces when Recognize data is available, improving story highlights.
- Personal Settings: "Prefer photos with people when building videos" checkbox (enabled by default) to control face boosting.
- CLI: `--no-face-boost` flag for both `journeys:render-cluster-video` commands to disable face boosting per run.

## [0.14.0] - 2025-11-20
### Added
- Video title overlay: Videos now display the cluster name on the first image for 4 seconds with smooth fade in/out animation.
- Font size automatically scales to use 80% of video width with intelligent text wrapping at word boundaries and dashes.
- Personal Settings: "Show cluster name title on videos" checkbox to toggle title display (enabled by default).
- CLI: `--no-title` flag for both `journeys:render-cluster-video` and `journeys:render-cluster-video-landscape` commands to disable title overlay.

## [0.13.2] - 2025-11-20
### Fixed
- Video rendering no longer hangs when processing GCam motion clips. Fixed frame padding calculation to use exact frame counts instead of time-based duration.

### Changed
- Rendered videos now always include timestamp suffix (YYYYMMDD-HHMMSS) in filename to avoid file conflicts.

## [0.13.1] - 2025-11-19
### Added
- CLI: `--ffmpeg-verbose` flag for `journeys:render-cluster-video` and `journeys:render-cluster-video-landscape` commands to enable detailed FFmpeg output for debugging rendering issues.

## [0.13.0] - 2025-11-19
### Fixed
- Video rendering: Ken Burns effect now works correctly on still images that follow GCam motion videos in both portrait and landscape renderers. Fixed PTS (Presentation TimeStamp) normalization that was causing static images after motion clips.

## [0.12.1] - 2025-11-19
### Fixed
- `journeys:remove-all-albums` command now only removes Journeys-created albums instead of all user albums. Manually-created albums are now preserved.

### Removed
- Removed dangerous `purgeAllAlbums()` method that deleted all user albums regardless of source.

## [0.12.0] - 2025-11-18
### Added
- Landscape video renderer now supports GCam Motion Photos (Live Photos from Google Camera).
- Automatically extracts and uses embedded motion videos from landscape images when available.
- CLI: `--no-motion` flag for `journeys:render-cluster-video-landscape` command to disable motion inclusion.

### Changed
- Landscape videos now seamlessly blend static images and motion clips with time-stretching and crossfades.

## [0.11.0] - 2025-11-13
### Changed
- Near-home clusters: append frequent sublocality names to make album titles more specific.

## [0.10.0] - 2025-11-13
### Added
- GCam Motion toggle in Personal Settings: `Include motion from GCam photos (Live)`.
- OCC: `--no-motion` flag for `journeys:render-cluster-video` to disable motion inclusion per run.

### Fixed
- Smooth timing for GCam Motion playback: probe trailer duration and time-stretch to match per-image hold with proper crossfades.


## [0.9.2] - 2025-11-06
### Fixed
- Notifications: don't filter out notifications from other apps.

## [0.9.1] - 2025-11-05
### Changed
- Personal Settings: time thresholds are now configured in hours (supports decimals like 0.5 for 30 minutes).
- Docs updated to reflect this change.

## [0.9.0] - 2025-11-05
### Added
- Personal Settings: separate, clearly grouped controls for near-home and away-from-home thresholds (time gap and distance).
- OCC: When arguments/options are omitted, the CLI now falls back to the user's saved settings (including near/away thresholds).
- OCC: Prints the effective settings at the start of each run.

### Changed
- Daily background job reads per-user settings from the UI for both global and near/away thresholds.
- More detailed debug logs for clustering: when a cluster ends (time vs distance) and the thresholds used per near/away segment.

## [0.8.2] - 2025-11-04
### Added
- Optional inclusion of Group Folders and other mounts in clustering.
  - Personal Settings: new "Include Group Folders" toggle (default: off).
  - OCC: `--include-group-folders` flag.

### Changed
- Album assignment now uses `fileid` (mount-agnostic) instead of path, fixing empty albums when clustering images from Group Folders or other mounts.

## [0.8.0] - 2025-11-01
### Added
- Automatic video generation for new away-from-home clusters during the daily cron job.
- Rendering runs as a separate Nextcloud background job; clustering no longer blocks on rendering.
- Personal Settings: toggle to auto-generate videos and choose orientation (portrait/landscape).
- Home name (from stored JSON) is displayed next to the home coordinate fields.

### Changed
- Home-aware is default; removed the "Enable home-aware clustering" checkbox from the UI.

### Notes
- Auto-generation is cron-only; UI and OCC-triggered clustering do not auto-render.

## [0.7.11] - 2025-10-16
### Added
- Dedicated landscape video renderer with Ken Burns motion and crossfade stitching, separate from portrait pipeline.
- OCC command: `journeys:render-cluster-video-landscape` and a "Render Landscape" button in the personal settings UI.

### Fixed
- Rendering would stall after first image in landscape experiments; timing and stitching now mirror portrait (per-image hold+transition, `xfade` offsets, final trim).
- Progress output now shown during OCC runs via ffmpeg `-progress` parsing (e.g., `Progress: 42%`).

## [0.7.10] - 2025-10-16
### Fixed
- Sanitize album titles before creation to replace slashes and backslashes (e.g., `New Zealand/Aotearoa`) with a safe separator. Prevents album/folder path issues in Photos.

## [0.7.8] - 2025-10-12
### Changed
- Selection: coverage-first, two-pass selection spreads picks across the whole journey timeline.

## [0.7.7] - 2025-10-11
### Changed
- Tuning: faster slide-in/out with ~2s center pause for 3-wide stacks.
- Fix: prevent FFmpeg pad error in stack segments by scaling with `force_original_aspect_ratio=decrease` before padding.
- Docs/version sync.

## [0.7.5] - 2025-10-10
### Added
- Portrait videos now include occasional 3-wide landscape stacks with horizontal slides.

### Changed
- Stack rows pause at center (~2s) and slide in/out faster.
- Video selection keeps landscape images; the renderer mixes them automatically.

## [0.7.1] - 2025-09-26
### Fixed
- Trim rendered MP4 files to the expected duration so playback ends when the slideshow does.
- Ensure portrait output uses the correct crop for all frames when crossfades are enabled.

### Improved
- Smoother Ken Burns motion and crossfade transitions without regressing CLI progress reporting.

## [0.7.0] - 2025-09-26
### Added
- Journey albums can now be rendered into MP4 videos via the personal settings page or the `occ journeys:render-cluster-video <user> <albumId>` command.

### Requirements
- Rendering depends on `ffmpeg` being installed and available on the Nextcloud server's `PATH`.

### Known limitations
- Output is currently optimised for mobile-friendly portrait playback. Landscape presets, transitions, and background music will arrive in upcoming releases.

## [0.6.0] - 2025-09-19
### Packaging
- Release workflow builds the frontend before packaging to ensure fresh assets ship with releases.

For local dev from a git checkout, run `npm ci && npm run build`.


## [0.5.8] - 2025-09-19
### Changed
- Settings (#7): Personal settings page is now accessible to all logged-in users (per-user configuration; no admin required).


## [0.5.5] - 2025-09-10
### Changed
- Clustering now uses your home location by default to segment near-home vs away-from-home and apply appropriate thresholds.

### Added
- `--no-home-aware` flag to disable home-based segmentation and use a single global set of thresholds.

### Deprecated
- `--home-aware` (no longer required; default is on).

### Docs
- Updated app description to explain how home location is used by default and how to opt out.

## [0.5.4] - 2025-09-09
### Added
- Aggregated notification per run with an "Open Photos" action that links to the Photos app.


## [0.5.3] - 2025-09-08
### Added
- DB migration: add `start_dt` and `end_dt` columns and an index to `journeys_cluster_albums` for reliable incremental clustering.

### Changed
- Fail-fast album tracking: throw on DB errors instead of ignoring them silently.

## [0.5.2] - 2025-09-08
### Fixed
- Prevent division by zero when interpolating locations for adjacent images with identical `datetaken` (equal timestamps).

## [0.5.0] - 2025-09-07
### Added
- Incremental clustering (default): only process images taken after the latest tracked cluster end.
- OCC flags: `--from-scratch` to fully rebuild clusters; `--recent-cutoff-days` to control skipping of very recent trips (default 5; 0 disables).

## [0.4.3] - 2025-09-05
### Changed
- Skip no-location-only clusters: clusters composed entirely of images without coordinates are no longer turned into albums. This reduces noise from placeholder “Journey # (date range)” albums.

## [0.4.2] - 2025-09-05
### Changed
- Clustering robustness: prevent time-only tails (images without coordinates) from bridging over large spatial jumps by anchoring distance checks to the last-known geolocated photo within a cluster.

## [0.4.1] - 2025-09-03
### Added
- Deterministic purge of cluster albums via DB-backed tracking table (per user). Prevents album accumulation across runs.
### Changed
- Cleanup: removed runtime table creation; rely on app migrations for schema.

## [0.4.0] - 2025-09-03
### Added
- Home-aware clustering: timeline is segmented into near-home and away-from-home blocks; each block is clustered independently.

### Changed
- Near-home thresholds align to global `maxTimeGap/maxDistanceKm` when left at built-in defaults, ensuring consistent behavior near home.
- Near-home distance is capped at 25km when aligning to global defaults to improve local clustering.
- Away thresholds default to 36h / 50km and can be adjusted via CLI flags to better handle multi-day gaps during long trips.
- Removed post-processing merge for home-aware mode; clustering output is used directly.

## [0.3.2] - 2025-07-27
### Changed
- Default `maxDistanceKm` for clustering is now 50.0 (was 100.0)
- Updated documentation and help text in code, README, and info.xml to reflect new default

## [0.3.1] - 2025-07-20
- SystemTag-only album identification: new albums are created without postfix, identified and managed solely via SystemTags.
- Legacy albums with postfix are still purged via fallback logic.
- Added spatial constraint (≤1km) for location interpolation
- Stricter time gap (≤1h) for single neighbor interpolation
- Improved clustering accuracy for album clustering
- Added PHPUnit tests for interpolation logic

## [0.3.0-alpha] - 2025-07-20
### Added
- Spatial constraint for location interpolation: only interpolate image locations if the two neighboring images are within 1km of each other.
- Stricter temporal constraint for single-neighbor interpolation: if only one reference image is available, the time gap must not be larger than 1 hour.
- Comprehensive PHPUnit tests for all major interpolation scenarios.

### Changed
- Updated album creation and clustering logic to use improved location interpolation.
- Version bumped to 0.3.0-alpha in `appinfo/info.xml`.

### Fixed
- Prevented assignment of interpolated locations over large distances, improving album clustering accuracy.
- Fixed test data to match new spatial constraint in interpolation tests.

---

## [0.2.2-alpha] - 2024-XX-XX
- Previous changes (see earlier commits)
