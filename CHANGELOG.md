# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.1] - 2026-12-26

### Added

- Code comments and PHPDocs guidelines in `CONTRIBUTING.md` (and community guidelines, PHPStan `level: max`, and PHPUnit CI checks added since `v1.0.0`).
- Anonymized multi-store Shopware 6.7 benchmark figures (`docs/BENCHMARKS.md`) and README cross-references added since `v1.0.0`.

### Changed

- Removed redundant WHAT-summary prose from `DartSassCompiler` and duplicate `@param` type tag from `DartSassCompilerTest` while keeping PHPStan `level: max` type contracts, `@phpstan-ignore` reasons, and WHY-comments.

## [1.0.0] - 2026-12-21

### Added

- Decorated `Shopware\Storefront\Theme\ScssPhpCompiler` via Symfony DI using bundled standalone Dart Sass `1.83.4` binaries (`linux-arm64`, `linux-arm64-musl`, `linux-x64`, `linux-x64-musl`).
- Added automatic `~vendor` and `resolveMappings` closure alias symlink resolution with guaranteed temporary directory cleanup in `finally`.
- Added inline validation fast path (skipping subprocess execution for empty `importPaths` and small snippets without `@import`/`@use`).
- Added `RHOSONO_DART_SASS_BIN` binary override and `RHOSONO_DART_SASS_DISABLE` opt-out environment variables (checking `$_SERVER` then `getenv`).
- Added hardened `proc_open` availability check inspecting both `function_exists('proc_open')` and `ini_get('disable_functions')`, with automatic fallback to `ScssPhpCompiler` and warning logs on unavailability or failure.
- Added PHPUnit configuration (`phpunit.xml.dist`) and unit/integration test suite under `tests/Theme/DartSassCompilerTest.php`.
- Added MIT `LICENSE`, `THIRD_PARTY_LICENSES.md`, `README.md`, `.gitignore`, and GitHub Actions CI workflow (`.github/workflows/ci.yml`).
- Added SVG-first `256×256` opaque `72 DPI` plugin icon (`src/Resources/config/plugin.svg` and `src/Resources/config/plugin.png`).
