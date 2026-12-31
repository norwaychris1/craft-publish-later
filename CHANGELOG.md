# Release Notes for Publish Later, for Craft

## 1.0.0 - 2026-12-31

### Added
- Initial release.
- A Publish Later box in the sidebar of a saved draft of a live entry: pick a date and time, press Schedule.
- Craft's queue applies the draft at that time and clears the entry's caches.
- Both of Craft's checks for applying a draft (may save the draft, may save the live entry) are made when scheduling and again when the job runs, for the person who scheduled it. A person who lost the right, or whose account is no longer active, gets a Skipped row and the draft is left alone.
- A Publish Later list in the control panel menu: what is waiting, and the last 50 results (Applied, Skipped, Failed, Cancelled) with a note. Only entries the person may view are shown. Cancel button on waiting rows.
- A new time replaces the old one for the same draft. A job for a cancelled or moved time does nothing.
- The plugin handle is `urgesta-publish-later`, so the install command is `php craft plugin/install urgesta-publish-later`.
