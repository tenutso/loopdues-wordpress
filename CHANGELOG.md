# Changelog

All notable changes to the LoopDues WordPress plugin. Versions follow [Semantic Versioning](https://semver.org/). When you release, bump the version in `loopdues.php` (both the `Version:` header and `LOOPDUES_VERSION`) and the `Stable tag` in `readme.txt`, and add the entry to the changelog in `readme.txt` too.

## [Unreleased]

## [1.2.0] - 2027-01-01
Brings the two separate lines back together: the version developed for the CAPS website (1.0.4 and 1.1.0 below) and the GitHub repository, which is again the only source.
### Security
- Pages set to members-only with "Who can see this" are now hidden when they're built with Elementor or Beaver Builder. Before, those builders put the page back, and anyone could read it. Update straight away if you use the box on such pages.

### Changed
- If LoopDues's updates stop reaching the site, access no longer lasts forever: a week after the last known paid day (or the end of the grace period), the member is asked to sign in again, which fetches their latest record. `current` in `loopdues_member_record()` and `loopdues_is_current_member()` follow the same rule.
- Members whose membership isn't current can use Member login again to refresh their record after renewing.
- The 1.1.0 role upgrade now runs before sign-in requests, so a member signing in right after the update gets the right role.
- Plugin links point to this repository again.

### Added
- New versions appear on the site's Plugins page and can be installed from there. They come from this repository's GitHub releases.
- `loopdues_record_is_stale()`, and the `loopdues_grace_ends_at` user meta.
- The `LOOPDUES_ROLE` constant is back for older site code (deprecated: use `loopdues_member_role()`). It is set when WordPress runs `init`.

## [1.1.0] - 2026-12-08
### Added
- **Role for members** setting in Settings → LoopDues: the role new members get at first sign-in. Defaults to the plugin's own `loopdues_member` ("Member (LoopDues)"); only existing roles without staff abilities are offered.
- `loopdues_member_role` filter and `loopdues_member_role()` function.
- `loopdues_version` option, used for one-time upgrades.

### Changed (project)
- Source moved off GitHub (the `tenutso/loopdues-wordpress` repository is archived). Plugin and author links now point to loopdues.com; release zips are built from the repository.

### Changed
- The member role is no longer hard-coded as `oao_member`. On upgrade, a site whose users already have `oao_member` keeps it as the setting; otherwise the unused `oao_member` role is removed.

### Removed
- The `LOOPDUES_ROLE` constant. Use `loopdues_member_role()`.

## [1.0.4] - 2026-12-08
### Fixed
- Signing in from a link without `redirect_to` (such as `/?loopdues_login=1`) ended on a blank page: `wp_validate_redirect()` returns an empty string unchanged, so the redirect had no `Location`. It now falls back to the home page, both before going to LoopDues and on the way back.
- Sign-in requests (`loopdues_login`, `loopdues_sso`) now send no-cache headers and define `DONOTCACHEPAGE`. A page cache that stored them stripped the state cookie and the login cookie, so sign-in failed with "This sign-in link has expired or was opened in another browser".

## [1.0.3] - 2026-10-19
### Added
- `loopdues_member_updated` action, run whenever a linked member's record is stored (at sign-in and from webhooks), with the record before and after, the full member record from LoopDues, and where it came from. See "Reacting to changes" in the README.
- `loopdues_member_record()`, which returns the stored record for a user (status, whether current, tier, paid-through date) as one array.
- `README.md` with features, installation and a developer guide (functions, user meta, filters and examples for themes and other plugins).
- Download link and the Allowed websites step in the installation steps in `readme.txt`.

## [1.0.2] - 2026-10-19
### Changed
- Settings page and installation steps now point to **Admin → Website sign-in** in LoopDues, the menu's current name (it was Admin → WordPress).
- Sign-in and the connection check now use `/connect/sso` and `/connect/ping`, the addresses in the LoopDues developer docs. The `/wp/sso` and `/wp/ping` aliases the plugin used before are permanent, so older copies keep working.

## [1.0.1] - 2026-10-19
### Changed
- Now maintained in-house, since LoopDues no longer provides the plugin.
- Plugin header: author is now Tentuso and the plugin URI points to this repo.

### Added
- `Update URI: false` header, so WordPress never offers to replace this plugin with a same-named one from WordPress.org.
- This changelog.

## [1.0.0] - 2026-10-14
### Added
- Original release from LoopDues: join form, member login (SSO), members-only pages and sections, and webhooks for membership status.
- Adapted for oao.on.ca: members get the `oao_member` role.
