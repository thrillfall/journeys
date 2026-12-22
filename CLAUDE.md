# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

Nextcloud app (`journeys`, app id `journeys`, namespace `OCA\Journeys`) that clusters a user's photos by time + location into "journey" albums, and optionally renders each album to an MP4 via `ffmpeg`.

Hard dependencies on other Nextcloud apps:
- **Memories** — this app does not scan the filesystem. It reads photo rows (id, path, datetaken, lat, lon) from the Memories index table (`oc_memories`), so the set of clusterable photos is bounded by what Memories has indexed.
  **`oc_memories` is wider than what Memories shows**, and the difference is user-visible: the indexer walks the whole home tree by default (`memories.index.mode` = 1) while the timeline is narrowed at *query* time to the user's `timelinePath`, minus `.nomedia` / `.nomemories` subtrees and dot-folders. Reading the table raw clusters photos the user deliberately kept out of Memories (a `/Documents` scan folder, an excluded backup). `Service\MemoriesScope` reproduces those query-time rules as a SQL predicate — every read of `oc_memories` must go through it. See its class docblock for which of the two predicates applies where.
- **Photos** — albums are created through `OCA\Photos\Album\AlbumMapper`. Only `fileid` is used to add photos (mount-agnostic), not paths.

Supported Nextcloud: `30–33`. PHP `>=8.2`.

## Commands

Frontend build (webpack, two Vue 2 bundles → `js/journeys-diary.js` for the app page, `js/journeys-personalSettings.js` for the settings page):
```sh
npm ci                    # first time
npx webpack --mode production     # production bundle (same as `npm run build`)
npx webpack --mode development --watch   # dev watch
```
`js/` is gitignored and must be rebuilt before testing the personal settings UI. The Makefile targets `build-js`, `watch-js`, `test`, `lint` reference npm scripts (`dev`, `watch`, `test:unit`, `lint`) that are **not defined** in `package.json` — only `build` exists. Don't trust those Makefile targets for day-to-day work; invoke webpack / phpunit directly.

PHP tests (PHPUnit, bootstrapped via Composer autoload — no Nextcloud server required for the `tests/Service/*` suite, which uses pure unit tests):
```sh
vendor/bin/phpunit                                    # all tests
vendor/bin/phpunit tests/Service/ClustererTest.php    # single file
vendor/bin/phpunit --filter testClusterImagesWith...  # single test
```

Packaging for the Nextcloud appstore:
```sh
make appstore     # produces build/artifacts/journeys.tar.gz
```

OCC commands (run from the Nextcloud root as the web user). Primary ones:
```sh
php occ journeys:cluster-create-albums <user> [--from-scratch] [--include-group-folders] \
    [--include-shared-images] [--no-merge] [--debug-splits] [--from <date>] [--to <date>] [--last-years N]
php occ journeys:list-clusters <user>
php occ journeys:remove-all-albums <user>           # only removes albums tracked by this app
php occ journeys:render-cluster-video <user> <albumId>
php occ journeys:render-cluster-video-landscape <user> <albumId>
php occ journeys:latest-end <user>
php occ journeys:render-year-review <user> <year> [--landscape] [--dry-run]
```

### Release verification

Before releasing a **major feature change** (or any change touching the Nextcloud
runtime API surface), run the end-to-end smoke check in
[`tests/e2e/RELEASE-E2E.md`](tests/e2e/RELEASE-E2E.md) against the live dev
instance — it covers clustering, album creation, and journals, with concrete
PASS criteria for each.

## Architecture

### Dependency injection — explicit, not auto-wired

Services are registered in `appinfo/services.xml` (Symfony DI container XML). **Auto-wiring is not used for this app's own services** — if you add a new service with constructor dependencies on other services in `OCA\Journeys\Service\*`, you must add a `<service>` entry in `services.xml` listing each `<argument>`. A silent failure mode we've hit before: forgetting to register a service inside `<services>` → the daily cron appears to work but the dependent feature doesn't run (see 0.20.1 changelog).

`lib/AppInfo/Application.php` is the `IBootstrap` entry point — it only registers the notifier. App config, routes, commands, background jobs, and settings are declared in `appinfo/info.xml` and `appinfo/routes.php`.

### Clustering pipeline

`ClusteringManager::clusterForUser()` is the orchestrator for both OCC and the daily cron. Flow:

1. `ImageFetcher::fetchImagesForUser()` queries `oc_memories` joined against `oc_filecache` / `oc_mounts` to return `Image[]`. Three sources are blended based on flags: home storage (always), Group Folders / external mounts (`includeGroupFolders`), incoming user shares scoped to their mount root (`includeSharedImages`). Per-source counts are exposed via `getLastFetchStats()` / `getLastFileSources()`.
   Each branch is filtered by `MemoriesScope` so nothing outside the user's Memories timeline can be clustered. The home branch gets the full predicate (timeline paths + exclusions); the two opt-in branches get exclusions only, because they already scope themselves by mount and a Group Folder mounted *next to* the timeline path must not silently vanish from a setting that promises to include it.
2. `HomeService` / `HomeLocationDetector` determine the user's home coordinate (manual override via user config, or auto-detected).
3. Timeline is segmented into near-home vs away-from-home blocks (home-aware mode is default). Each segment is clustered independently by `Clusterer::clusterImages()` using per-segment time + distance thresholds. Distance checks anchor to the **last geolocated image** in the current cluster (`prevGeo`), so a run of no-GPS photos cannot bridge a large spatial jump.
4. **`ClusterMerger::mergeAdjacent()` post-processes the cluster list**, stitching adjacent clusters that are in the same country (resolved via `ClusterLocationResolver::resolveClusterCountry()`, OSM `admin_level=2`) and within 7 days of each other. This fixes over-splitting of multi-city road trips and long vacations with photo-less rest days — cases where threshold tuning alone can't help (the user tested `awayDistanceKm=200` in production and multi-city still split). Only away-from-home clusters are merged when home is known; near-home clusters never merge. Disable with `--no-merge` CLI flag or the `mergeAdjacent` user setting.
5. `ClusterLocationResolver` + `SimplePlaceResolver` resolve a place name for each cluster (uses Memories' Places tables; falls back automatically when PostGIS functions are unavailable).
6. `AlbumCreator` creates a Photos album per cluster, tags it with the `journeys-album` SystemTag, and records `(user_id, album_id, start_dt, end_dt, name, location)` in the tracking table `oc_journeys_cluster_albums`, plus `is_away` (left the home radius; NULL for rows from before 0.37, classified lazily by `TripService` on first listing). Incremental runs use `end_dt` to skip already-processed images. `purgeClusterAlbums()` only deletes albums listed in this tracking table — manual albums are preserved.
7. Aggregated notification is sent via `Notifier` with an "Open Photos" action.
8. If auto-render is enabled, `VideoRenderJobScheduler` enqueues one `RenderClusterVideoJob` per newly created **trip** — away from home and spanning at least one night, as decided by `TripClassifier` (runs as a separate Nextcloud background job, does not block clustering). The same rule splits the app's Trips view into trips and excursions (`kind`: `trip` / `excursion` / `nearby`).

User-visible behavior settings (time gap, distance, min cluster size, near/away thresholds, includeGroupFolders, includeSharedImages, mergeAdjacent, rangeFrom/rangeTo, auto-render prefs) live in `IConfig` user values under app `journeys`. CLI flags override; when omitted, the effective value is the stored user value; when that is empty, the code default applies. The daily job (`BackgroundJob\DailyClusteringJob`) reads these same user values so UI changes take effect on the next cron run.

### Video rendering

`ClusterVideoJobRunner` is the entry point used by both the OCC command, the controller action, and `RenderClusterVideoJob`. It composes:
- `ClusterVideoImageProvider` — selects images for the video (coverage-first two-pass spread across the journey, face-boost via `FacePresenceProvider` using Recognize data when available, screenshot filtering, optional `--no-face-boost`).
- `ClusterVideoFilePreparer` — resolves `fileid`s to local paths, handling mounted / shared storages. Camera RAW files (`Image::isRaw()`) stay in journeys but are left out of every video by `VideoStorySelector`, and each still must decode one frame in ffmpeg before it is used: the renderers loop stills with `-loop 1`, and ffmpeg retries a frame it cannot decode forever (#47). User videos (Memories `isvideo`) are cut by `VideoClipExtractor` to a ~4 s excerpt from the middle, normalized (h264, CFR, AAC) and rendered as `clip` segments that play at native speed with their own sound; `VideoStorySelector` gives them ~12 % of the slots. User setting `includeVideoClips`, **default on**. Clips cost render time (~30 % on a long trip, for extraction and re-encode), not peak memory: peak ffmpeg RSS is set by the high-resolution stills, and a clip replaces one.
- Clip sound is placed on the global timeline in `VideoRenderPrimitives::muxSoundtrack()` (music ducked with a 1 s dB ramp, clip levelled towards −20 dB). Sync depends on every segment's on-screen length being exact: durations are frame-snapped, and **never put `trim` or `setpts` after `fps` and before `tpad`** in a segment chain — tpad then silently stops padding, the segment ends where its xfade starts, and ffmpeg 7 skips the start of the next segment. Limit inputs with `-t` / `-itsscale` instead.
- `ClusterVideoRenderer` (portrait) / `ClusterVideoRendererLandscape` — shell out to `ffmpeg` in `PATH`. Ken Burns on stills, optional GCam motion-photo handling, optional 3-wide landscape stacks inside portrait output, title overlay, background music from `data/` (128kbps) with fade-out. Both renderers **chunk** automatically when any source image exceeds 13 MP; otherwise they run single-pass. Requires FFmpeg 7.1+.
- **Year in review** (`YearReviewImageProvider` → `YearReviewComposer` → renderer with a `VideoStyle`): chapters per journey away from home plus everyday photos per month, budget split by `YearReviewPlanner`. `YearReviewCardRenderer` pre-renders the opening montage, map cards and closing card as silent clips ≤ `VideoClipExtractor::CLIP_SECONDS`, so the renderer plays them like any clip. Queued automatically from 28 December by `YearReviewJob` for users with `autoGenerateVideos`; no UI to start it.
- Output defaults to `Documents/Journeys Movies/` in the user's storage. `ClusterVideoJobRunner` records each stored file in `oc_journeys_videos` (album id, file id, orientation) via `RenderedVideoRegistry`, so a renamed journey keeps its video; files from before that table are matched by name in `TripService`.

### Frontend

Two Vue 2 entry points, both on `@nextcloud/vue@^7`:

- **App page** (`src/diary.js` → `src/views/App.vue`, mounted on `#content` by `templates/diary.php`): `NcContent` with an `NcAppNavigation` for *Travel diaries* (`DiaryApp.vue`), *Trips* (`TripsView.vue`) and *Videos* (`VideosView.vue`), switched by URL hash (`#/trips`). Trips and Videos share `src/store/media.js` and talk to `JourneysController` (`/api/journeys`, `/api/videos`, `/api/albums`, `/api/albums/{id}/render`); it polls every 30 s while a render is pending.
- **Settings page** (`src/views/PersonalSettingsPage.vue`, mounted at `#personal_settings` by `templates/settings/personal.php`): clustering, home and video defaults only, via `PersonalSettingsController` (`/personal_settings/*`). Settings auto-save inline on toggle.

CSRF is enabled on both — do not re-add `@NoCSRFRequired`.

Two traps in the installed `@nextcloud/vue` 7.12.8: import components from `dist/Components/*.js` (the `.mjs` build pulls in `@linusborg/vue-simple-portal`, which is not installed), but that `.js` build is older — `NcAppNavigationItem` has no `active` prop (App.vue marks the active entry with its own class) and `NcNoteCard` has no `info` type (it renders a warning). Toast styles must be imported (`@nextcloud/dialogs/styles/toast.scss`) on the app page, or toasts render unstyled over the header.

### Migrations

`lib/Migration/VersionXXXXDate*.php` using `SimpleMigrationStep` manages the `journeys_cluster_albums` tracking table (added `start_dt` / `end_dt` in 0403 for incremental clustering). Do not create tables at runtime — always add a migration. Use `*PREFIX*` placeholder in raw SQL; do not read the connection prefix directly.
