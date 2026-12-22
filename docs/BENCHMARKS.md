# Benchmarks: `RhosonoDartSassCompiler`

Anonymized real-world measurements collected across two distinct Shopware 6.7 production-derived storefronts (local OrbStack containers) and a managed Linux hosting server. No client, agency, hosting provider, or private theme names are disclosed.

All `v1.0.0` tests below were installed via **Composer from Packagist** (`composer require rhosono/dart-sass-compiler rhosono/parallel-theme-compile`).

## Summary Across Tested Environments

| Store / Environment | Shopware | PHP | Scope | `scssphp` baseline | `RhosonoDartSassCompiler` | Speedup |
| --- | --- | --- | --- | ---: | ---: | ---: |
| **Store A** (OrbStack, ARM64 `musl`) | `6.7.17.0` | `8.4.28` | `theme:compile --active-only --sync` (3 channels, 2 themes) | `20.98 s` | `14.70 s` | **1.43x** (`-30.0%`) |
| **Store A** + `RhosonoParallelThemeCompile` | `6.7.17.0` | `8.4.28` | `theme:compile --active-only --parallel --workers=4` | `20.98 s` | **`8.98 s`** | **2.34x** (`-57.2%`) |
| **Store B** (OrbStack, ARM64 `musl`, warm A/B avg) | `6.7.16.2` | `8.5.14` | `theme:compile --active-only --sync` (2 channels, 2 themes) | `10.26 s` | **`4.59 s`** | **2.24x** (`-55.3%`) |
| **Managed Linux** (Debian `x86_64`, Ryzen 7 7700) | `6.7.16.2` | `8.4` | Pure `compileString()` (1 channel, 40 imports, compressed) | `3.84 s` | **`0.72 s`** | **5.32x** (`-81.2%`) |

*Across both tested Shopware 6.7 storefronts on OrbStack (PHP 8.4 and 8.5), native Dart Sass cut sequential `theme:compile` wall time by **30% to 55%** (up to **57%** when paired with parallel compilation on shared themes). On managed `x86_64` Linux hosting, pure SCSS compilation sped up by **5.32x**.*

---

## Store A: Multi-Channel Storefront with Shared Theme (`v1.0.0`, Packagist)

- **Shopware:** `6.7.17.0` (`env: dev`, `debug: true`)
- **PHP:** `8.4.28` (CLI, `aarch64` container, `proc_open` enabled)
- **Themes & channels:** 3 active Storefront sales channels across 2 distinct themes (2 channels sharing a parent/child theme, 1 channel on a separate theme), plus 1 inactive Storefront channel sharing the same parent/child theme.

### Timing Results (Wall Time & Per-Channel Sum)

| Run | Command | Channels | Reported total | Wall time | Exit |
| --- | --- | ---: | ---: | ---: | ---: |
| Baseline (`scssphp`) | `RHOSONO_DART_SASS_DISABLE=1 bin/console theme:compile --active-only --sync` | 3 | `20.09 s` (`7.23` + `6.00` + `6.86 s`) | `20.98 s` | `0` |
| Dart Sass sequential | `bin/console theme:compile --active-only --sync` | 3 | `13.66 s` (`3.80` + `3.78` + `6.09 s`) | `14.70 s` | `0` |
| Dart Sass parallel (active) | `bin/console theme:compile --active-only --parallel --workers=4` | 3 | `8.21 s` (seeds `5.15 s`, parallel `3.06 s`) | **`8.98 s`** | `0` |
| Dart Sass parallel (all) | `bin/console theme:compile --parallel --workers=4` | 4 | `7.81 s` (seeds `4.87 s`, parallel `2.94 s`) | **`8.65 s`** | `0` |

### Compiled CSS Output (`public/theme/*/css/all.css`, expanded dev mode)

| Theme | `scssphp` | Dart Sass `1.83.4` | Delta |
| --- | ---: | ---: | ---: |
| Shared parent/child theme | `2,051,494 B` | `2,068,370 B` | `+0.82%` |
| Secondary channel theme | `1,965,228 B` | `1,977,625 B` | `+0.63%` |

*(Sequential and parallel Dart Sass outputs were byte-for-byte identical.)*

### Earlier Pre-Release Series on Store A (Single-Channel Median, 3 Runs)

Measured earlier on the same MacBook Pro M1 Max (32 GB RAM, AC power) against the primary sales channel (`--only=<id>`, 42 SCSS `@import` entries):

| Environment | Scope | `scssphp` median | Dart Sass median | Speedup |
| --- | --- | ---: | ---: | ---: |
| Docker Desktop (macOS ARM64) | 1 active channel | `9.90 s` | n/a | baseline |
| OrbStack (macOS ARM64, `musl`) | 1 active channel | `7.47 s` | `3.32 s` | **2.25x** (`-55.6%`) |
| OrbStack (macOS ARM64, `musl`) | 3 active channels (`--active-only`) | `17.22 s` | `7.76 s` | **2.22x** (`-54.9%`) |

*(Docker Desktop 3-channel sequential baseline was `24.42 s`.)*

---

## Store B: Multi-Channel Storefront with Distinct Themes (`v1.0.0`, Packagist)

- **Shopware:** `6.7.16.2` (`env: dev`, `debug: true`)
- **PHP:** `8.5.14` (CLI, `aarch64` container, `proc_open` enabled)
- **Themes & channels:** 2 active Storefront sales channels, each assigned its own distinct theme (1 standard Storefront theme + 1 customized child theme).

### Warm A/B Benchmark (Alternating Runs, Expanded Dev Mode)

| Run | Mode | Wall time | Channel 1 (standard) | Channel 2 (child theme) | Exit |
| --- | --- | ---: | ---: | ---: | ---: |
| Warm #1 | `scssphp` (`RHOSONO_DART_SASS_DISABLE=1`) | `10.78 s` | `3.79 s` | `6.24 s` | `0` |
| Warm #1 | Dart Sass `1.83.4` | **`4.54 s`** | `1.28 s` | `2.59 s` | `0` |
| Warm #2 | `scssphp` (`RHOSONO_DART_SASS_DISABLE=1`) | `9.73 s` | `3.26 s` | `5.70 s` | `0` |
| Warm #2 | Dart Sass `1.83.4` | **`4.64 s`** | `1.38 s` | `2.67 s` | `0` |
| **Warm average** | **`scssphp` vs. Dart Sass** | **`10.26 s` → `4.59 s` (`2.24x`)** | **`3.52 s` → `1.33 s` (`2.65x`)** | **`5.97 s` → `2.63 s` (`2.27x`)** | `0` |

### Compiled CSS Output (`public/theme/*/css/all.css`, expanded dev mode)

| Theme | `scssphp` | Dart Sass `1.83.4` | Delta |
| --- | ---: | ---: | ---: |
| Standard Storefront theme | `724,789 B` (26,555 lines) | `730,573 B` (29,644 lines) | `+0.80%` |
| Customized child theme | `1,553,829 B` (47,543 lines) | `1,565,198 B` (53,905 lines) | `+0.73%` |

### Cold First-Run Notes

- Initial cold `scssphp` run: `9.56 s` wall (`3.05 s` + `5.80 s`).
- Initial cold Dart Sass run: `9.33 s` wall (`3.92 s` + `3.91 s`).
- Subsequent `theme:compile --parallel --workers=4` runs (auto-fallback to sequential because both themes are distinct): `5.24 s` and `6.27 s` wall.

---

## Managed Linux Hosting Server (Pure SCSS Compile)

- **Environment:** Debian `x86_64`, AMD Ryzen 7 7700, PHP `8.4`, Shopware `6.7.16.2`
- **Scope:** Direct `compileString()` comparison across 40 SCSS `@import` entries (`compressed` output), 3 sequential runs.

| Compiler | Individual runs | Median | Output size | Speedup |
| --- | --- | ---: | ---: | ---: |
| `ScssPhpCompiler` | `3.72 / 3.84 / 3.85 s` | `3.84 s` | `1,561,304 B` | baseline |
| `DartSassCompiler` (`linux-x64`) | `0.71 / 0.72 / 0.78 s` | **`0.72 s`** | `1,566,672 B` | **5.32x** (`-81.2%`) |

*(Zero fallback warnings; `ext-ffi` was disabled by default on this host while native Dart Sass executed cleanly via `proc_open`.)*

---

## Verification Checks Performed

- **Zero fallback warnings** and zero `proc_open` or SCSS compatibility errors across both stores.
- **Icon integrity:** DB `OCTET_LENGTH(icon)` matched `src/Resources/config/plugin.png` byte-for-byte (`14,689 B`).
- **Storefront smoke checks:** HTTP `200` on HTML and compiled `all.css` assets on both stores.
- **PHP version coverage:** Verified on both **PHP 8.4.28** (`6.7.17.0`) and **PHP 8.5.14** (`6.7.16.2`).

## Related Write-Up

- [Shopware 6 Theme Compilation Without PHP Overhead: AbstractScssCompiler and Dart Sass Benchmarks (EN)](https://rhosono.com/en/blog/shopware-6-dart-sass-abstract-scss-compiler-benchmarks) ([DE](https://rhosono.com/de/blog/shopware-6-dart-sass-abstract-scss-compiler-benchmarks) · [JA](https://rhosono.com/ja/blog/shopware-6-dart-sass-abstract-scss-compiler-benchmarks))
- Companion plugin: [RhosonoParallelThemeCompile](https://github.com/ryusei-hosono/RhosonoParallelThemeCompile) ([benchmarks](https://github.com/ryusei-hosono/RhosonoParallelThemeCompile/blob/main/docs/BENCHMARKS.md))
