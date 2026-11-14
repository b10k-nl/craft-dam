# Changelog

All notable changes to the b10k DAM core are documented here. This project
adheres to [Semantic Versioning](https://semver.org).

## 1.0.0-beta.1 - Unreleased

### Added

- Provider-neutral asset model (`Asset`, `AssetCollection`) with `url`,
  `getUrl()`, `transform()`, `srcset()` and `img()` for templates.
- `Transform` with Craft's mode names (`crop`, `fit`, `stretch`), positions,
  formats and quality.
- `DamField`, the base field: JSON storage, validation of type and count,
  search keywords, element-index previews, static view.
- The shared field UI: picked assets with thumbnails, reorder and remove,
  and the hand-off to a connector's picker (`B10kDam.registerProvider()`).
