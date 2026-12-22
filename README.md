# RhosonoDartSassCompiler

A lightweight, MIT-licensed Shopware 6 plugin that decorates Shopware's default `ScssPhpCompiler` with a bundled standalone **Dart Sass (`1.83.4`)** binary. It compiles Storefront theme SCSS using native Dart Sass with automatic `~vendor` and custom alias resolution, and transparently falls back to `ScssPhpCompiler` whenever native execution is disabled or unavailable.

## Features

- **Zero core modifications:** Decorates `Shopware\Storefront\Theme\ScssPhpCompiler` purely via Symfony DI (`src/Resources/config/services.yaml`).
- **Zero extra runtime dependencies:** Bundles precompiled Dart Sass `1.83.4` binaries for Linux (`x64`/`arm64`, `glibc` and `musl`/Alpine) under `bin/`.
- **Clean `~alias` resolution:** Extracts Shopware's `resolveMappings` closure and maps `~vendor` and theme/plugin aliases via temporary symlinks inside an isolated temp directory that is always removed in a `finally` block.
- **Fast path for inline validation:** Keeps small in-memory snippets (such as Shopware's `SCSSValidator`) and empty `importPaths` calls inside PHP without spawning a subprocess.
- **Safe automatic fallback:** Checks `proc_open` availability (including `ini_get('disable_functions')`), binary existence/executability, and Dart Sass exit codes. Any failure logs a warning and falls back seamlessly to `ScssPhpCompiler`.
- **Simple runtime controls:** Override the binary path with `RHOSONO_DART_SASS_BIN` or opt out completely with `RHOSONO_DART_SASS_DISABLE`.

## Benchmarks

Measured across **two anonymized Shopware 6.7 storefronts** (installed via Packagist `v1.0.0`, PHP `8.4.28` and `8.5.14`, local OrbStack ARM64) plus a **managed Linux hosting server** (Debian `x86_64`, AMD Ryzen 7 7700, PHP `8.4`):

| Environment | Shopware / PHP | Scope | `scssphp` (baseline) | `RhosonoDartSassCompiler` | Speedup |
| --- | --- | --- | ---: | ---: | ---: |
| **Store A** (OrbStack, `musl arm64`) | `6.7.17.0` / `8.4.28` | `theme:compile --active-only --sync` (3 channels) | `20.98 s` | `14.70 s` | **1.43×** (`-30.0%`) |
| **Store A** + `RhosonoParallelThemeCompile` | `6.7.17.0` / `8.4.28` | `theme:compile --active-only --parallel --workers=4` | `20.98 s` | **`8.98 s`** | **2.34×** (`-57.2%`) |
| **Store B** (OrbStack, `musl arm64`, warm avg) | `6.7.16.2` / `8.5.14` | `theme:compile --active-only --sync` (2 channels) | `10.26 s` | **`4.59 s`** | **2.24×** (`-55.3%`) |
| **Managed Linux** (Debian `x86_64`, Ryzen 7 7700) | `6.7.16.2` / `8.4` | Pure SCSS compile (40 imports, compressed) | `3.84 s` | **`0.72 s`** | **5.32×** (`-81.2%`) |

See [`docs/BENCHMARKS.md`](docs/BENCHMARKS.md) for full run breakdowns, cold vs. warm timings, CSS output size comparisons (`+0.63%` to `+0.82%`), and earlier single-channel series (`7.47 s → 3.32 s`, **2.25×**).

Full methodology, compatibility notes (`~vendor`, `musl` vs. `glibc`, `SCSSValidator`), and comparison against Rust-based alternatives:

- **Blog post (EN):** [Shopware 6 Theme Compilation Without PHP Overhead: AbstractScssCompiler and Dart Sass Benchmarks](https://rhosono.com/en/blog/shopware-6-dart-sass-abstract-scss-compiler-benchmarks)
- **Blog post (DE):** [Shopware 6 Theme-Compile ohne PHP-Bremse: AbstractScssCompiler und Dart Sass im Benchmark](https://rhosono.com/de/blog/shopware-6-dart-sass-abstract-scss-compiler-benchmarks)
- **Blog post (JA):** [PHPのボトルネックなしでのShopware 6テーマコンパイル: AbstractScssCompilerとDart Sassベンチマーク](https://rhosono.com/ja/blog/shopware-6-dart-sass-abstract-scss-compiler-benchmarks)
- **Companion plugin for multi-channel shops:** [RhosonoParallelThemeCompile](https://github.com/ryusei-hosono/RhosonoParallelThemeCompile) ([Packagist](https://packagist.org/packages/rhosono/parallel-theme-compile))

## Requirements

- PHP `>= 8.2`
- Shopware `~6.7.0` (`shopware/core` and `shopware/storefront`)
- Linux `x86_64` or `arm64` (`glibc` or `musl`) for the bundled binaries, or a custom executable configured via `RHOSONO_DART_SASS_BIN`
- `proc_open` enabled in PHP (otherwise the plugin automatically falls back to `ScssPhpCompiler`)

## Compatibility

This branch/release targets **Shopware 6.7 (`~6.7.0`)**. Dedicated branches and releases for other major Shopware versions will follow.

## Installation

### Option 1: Composer (recommended)

```bash
composer require rhosono/dart-sass-compiler
bin/console plugin:refresh
bin/console plugin:install --activate RhosonoDartSassCompiler
bin/console cache:clear
```

For local path-repository development inside a Shopware project, place the plugin under `custom/plugins/RhosonoDartSassCompiler`, register it via a Composer path repository if desired, and run the refresh/install commands above.

### Option 2: Plugin ZIP upload

1. Download the release ZIP or build one using `shopware-cli extension zip`.
2. Extract it into `custom/plugins/RhosonoDartSassCompiler` (or upload it in **Extensions → My extensions**).
3. Activate the plugin and clear the cache:

```bash
bin/console plugin:refresh
bin/console plugin:install --activate RhosonoDartSassCompiler
bin/console cache:clear
```

## Configuration

No Administration configuration is required; the plugin works out of the box after activation. Two optional environment variables control runtime behavior:

| Variable | Description |
| --- | --- |
| `RHOSONO_DART_SASS_BIN` | Absolute path to a custom executable Dart Sass binary. Overrides automatic platform detection. If the path does not exist or is not executable, the plugin logs a warning and falls back to `ScssPhpCompiler`. |
| `RHOSONO_DART_SASS_DISABLE` | Set to `1`, `true`, `yes`, or `on` (case-insensitive) to disable native Dart Sass compilation and delegate directly to `ScssPhpCompiler` without spawning a subprocess or logging warnings. |

Values are read from `$_SERVER` first (when the key is set), falling back to `getenv()`.

## How It Works

1. **Opt-out check:** If `RHOSONO_DART_SASS_DISABLE` is truthy, execution delegates straight to the decorated `ScssPhpCompiler`.
2. **Inline validation fast path:** Calls with an empty/non-array `importPaths` or small snippets (`< 4096` bytes with no `@import` or `@use`) delegate straight to `ScssPhpCompiler`.
3. **Binary & `proc_open` check:** Detects OS/architecture and `musl` vs. `glibc` (or uses `RHOSONO_DART_SASS_BIN`) and checks both `function_exists('proc_open')` and `ini_get('disable_functions')`. If unavailable, logs a warning and falls back.
4. **Alias symlink resolution:** Creates a unique temporary directory (`rhosono_dart_sass_<hex>` in `sys_get_temp_dir()`, falling back to `%kernel.cache_dir%`), creates symlinks for Shopware's `resolveMappings` entries and `~vendor` (pointing to Shopware Storefront's `vendor` directory when not already mapped), and passes `--load-path` arguments to Dart Sass.
5. **Subprocess compilation:** Invokes Dart Sass with `--stdin`, `--style=expanded|compressed`, `--no-source-map`, `--quiet-deps`, and Shopware-compatible `--silence-deprecation` flags (`import`, `global-builtin`, `color-functions`, `slash-div`, `mixed-decls`) with a 120-second timeout.
6. **Cleanup & fallback:** Always deletes the temporary alias directory in a `finally` block. Any non-zero exit code or thrown exception logs a warning and transparently falls back to `ScssPhpCompiler`.

### Bundled Binary Platforms

- `bin/dart-sass-linux-arm64/sass` (Linux ARM64, glibc)
- `bin/dart-sass-linux-arm64-musl/sass` (Linux ARM64, musl / Alpine)
- `bin/dart-sass-linux-x64/sass` (Linux x86_64, glibc)
- `bin/dart-sass-linux-x64-musl/sass` (Linux x86_64, musl / Alpine)

On macOS ARM64 (`darwin-arm64`), the plugin automatically checks `bin/dart-sass-macos-arm64/sass` if provided locally, or you can point `RHOSONO_DART_SASS_BIN` to an installed `sass` executable.

## Testing

From the root of a Shopware 6.7 project containing this plugin under `custom/plugins/RhosonoDartSassCompiler`:

```bash
php -l custom/plugins/RhosonoDartSassCompiler/src/RhosonoDartSassCompiler.php
php -l custom/plugins/RhosonoDartSassCompiler/src/Theme/DartSassCompiler.php
vendor/bin/phpunit -c custom/plugins/RhosonoDartSassCompiler/phpunit.xml.dist
```

The PHPUnit suite covers:

- Inline validation fast path and empty `importPaths` delegation
- `RHOSONO_DART_SASS_DISABLE` opt-out (via `$_SERVER` and `getenv`, plus non-truthy values)
- Missing and non-executable `RHOSONO_DART_SASS_BIN` warning and fallback
- Native compilation with both `expanded` and `compressed` output styles (when a matching bundled binary exists)
- `~vendor` and closure `resolveMappings` alias symlink resolution and temporary directory cleanup
- Invalid SCSS fallback and temporary directory cleanup on failure

## License

- Plugin source code: **MIT License** — see [LICENSE](LICENSE).
- Bundled Dart Sass binaries and Dart SDK runtime: see [THIRD_PARTY_LICENSES.md](THIRD_PARTY_LICENSES.md) and each `bin/*/src/LICENSE`.

Maintained by [Ryusei Hosono](https://rhosono.com) (`96hosono@gmail.com`).
