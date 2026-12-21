# Third-Party Licenses

The PHP plugin source code in this repository is licensed under the MIT License (see [LICENSE](LICENSE)).

This plugin bundles standalone precompiled **Dart Sass `1.83.4`** distributions under `bin/` so it can run without Node.js or a system-wide Sass installation.

## Bundled Binaries

| Directory | Platform | C Library | Architecture |
| --- | --- | --- | --- |
| `bin/dart-sass-linux-arm64/` | Linux | glibc | ARM64 (`aarch64` / `arm64`) |
| `bin/dart-sass-linux-arm64-musl/` | Linux | musl (e.g. Alpine) | ARM64 (`aarch64` / `arm64`) |
| `bin/dart-sass-linux-x64/` | Linux | glibc | x86_64 (`x86_64` / `amd64`) |
| `bin/dart-sass-linux-x64-musl/` | Linux | musl (e.g. Alpine) | x86_64 (`x86_64` / `amd64`) |

> Note: macOS ARM64 (`dart-sass-macos-arm64`) is supported by binary detection if supplied locally or via `RHOSONO_DART_SASS_BIN`, but is not bundled in `bin/`.

## Upstream License Notices

- **Dart Sass** (`https://github.com/sass/dart-sass`): MIT License — Copyright (c) 2016, Google Inc.
- **Dart SDK runtime** (`https://dart.dev`): BSD-3-Clause License — Copyright 2012, the Dart project authors.
- **Bundled Dart packages**: BSD-3-Clause, MIT, and Apache-2.0 licenses as applicable.

The complete, unmodified upstream license text shipped with each release archive is preserved in each bundled directory:

- `bin/dart-sass-linux-arm64/src/LICENSE`
- `bin/dart-sass-linux-arm64-musl/src/LICENSE`
- `bin/dart-sass-linux-x64/src/LICENSE`
- `bin/dart-sass-linux-x64-musl/src/LICENSE`
