# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.5.0] - 2026-12-08

### Added
- `gw/replace-in-post`: replaces an exact text passage in content, title or excerpt of any post, page or CPT entry. Aborts without saving if the number of matches differs from `expected_count`, supports `dry_run` (previews, nothing saved) and `if_modified_gmt` (abort if changed since read). Stores the previous state as a revision before saving, also for post types without revision support (restorable by ID).
- Optional `slug` parameter for `gw/create-post`, `gw/create-page`, `gw/create-cpt-post` and `gw/update-post`. The final slug is returned; adjustments by WordPress (e.g. `-2`) are reported.

### Changed
- `gw/read-post-details` now works for any post type (pages, CPTs) and returns the unmodified `post_content` plus type, status, slug, excerpt, parent, menu order, template, dates incl. `modified_gmt`, author and revision support.

## [1.4.2] - 2026-12-04

### Fixed
- `gw/duplicate-page`: content, title, excerpt and copied meta are now passed through `wp_slash()`. Backslashes (e.g. Greenshift's `\u003e` escapes in block attributes and CSS) survive, the copy is byte-identical to the original. `_edit_lock`, `_edit_last` and `_wp_old_slug` are no longer copied.
- `gw/update-post`, `gw/create-post`, `gw/create-page`, `gw/create-cpt-post`: content and title are slashed before `wp_insert_post()`/`wp_update_post()`, so escaped block attributes are no longer destroyed.
- Write abilities no longer run content through `wp_kses_post()` unconditionally. WordPress core filters content for users without `unfiltered_html`; admins now get the same result as in the block editor (e.g. `<mark style="background-color:rgba(0, 0, 0, 0)">` keeps its style).
- Meta, SEO and media writes are slashed as well.

### Security
- All abilities now check capabilities instead of `__return_true` (e.g. `edit_post` on the target post, `upload_files`, `delete_post`, `manage_categories`, `manage_options`). Publishing via the create abilities requires the post type's publish capability.

## [1.3.0] - 2026-03-19

### Added
- **Media Library abilities**: List, read details, upload (from URL), update metadata, delete, set featured image, bulk update metadata
- Media library section in the settings page with 7 new toggles
- Security-first defaults: read-only abilities active by default, writing abilities disabled

### Changed
- `gw_mcp_is_ability_active()` now uses a whitelist for default-active abilities instead of enabling everything
- Plugin header updated with complete metadata (Author, License, Plugin URI, etc.)

## [1.2.0] - 2026-03-18

### Added
- Custom Post Types abilities: list CPTs, read CPT posts, create CPT posts
- Metadata abilities: read post/page metadata with optional hidden fields
- Taxonomy abilities: read taxonomies, read terms
- Page abilities: read pages, create pages, duplicate pages (with metadata)
- Post abilities: create posts, update posts/pages/CPTs
- Settings page with modern toggle UI for enabling/disabling individual abilities
- Ability registration system via `GW_MCP_Registrator` class

## [1.1.0] - 2026-03-17

### Added
- Read post details ability
- Basic settings page

## [1.0.0] - 2026-03-16

### Added
- Initial release
- Read posts ability
