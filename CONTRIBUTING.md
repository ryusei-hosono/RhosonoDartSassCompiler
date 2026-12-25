# Contributing to RhosonoDartSassCompiler

Thank you for considering a contribution! Please read and follow our [Code of Conduct](CODE_OF_CONDUCT.md).

## Guidelines

- **Language:** Write all code, PHPDocs, comments, tests, commit messages, PR descriptions, and documentation in English (except localized `de-DE` metadata required in `composer.json`).
- **Scope:** Keep changes minimal, focused, and free of Shopware core modifications or unnecessary runtime dependencies.
- **Compatibility:** This branch targets Shopware `~6.7.0` and PHP `>= 8.2`. Avoid breaking changes in `1.x` releases.
- **Fallback safety:** Never break Shopware's automatic fallback to `ScssPhpCompiler` when native execution is unavailable, disabled, or fails.
- **Comments & PHPDocs:**
  - Do not write WHAT-comments or redundant PHPDocs that restate code, method names, or native PHP/JS/TS types.
  - Keep PHPDoc type annotations (`@param`, `@return`, `@var`, `@template`, `@phpstan-ignore <id> (<reason>)`) only where native types cannot express them (generics, `list<...>`, array shapes, narrowed collections) and PHPStan (`level: max`) verifies them.
  - Comment only the WHY (non-obvious invariants, Shopware/library version workarounds, security/concurrency constraints) or a single-line `@see` pointer to `docs/`.
  - Keep agent and architecture guidance in `README.md` / `docs/`, with at most one concise entry-point pointer in `src/RhosonoDartSassCompiler.php`. Do not copy multi-line prose notices across internal classes or YAML files.
- **Code quality:** All changes must pass:
  - PHP syntax lint (`php -l`)
  - PHPUnit (`vendor/bin/phpunit -c phpunit.xml.dist`)
  - PHPStan **level `max`** (`phpstan.neon.dist`)
  - `shopware-cli extension validate` (including PHP-CS-Fixer, Prettier, builtin checks, and `--check-against next-major`)

## Pull Request Process

1. Fork the repository and create a branch from `main`.
2. Add or update PHPUnit tests for every behavior change.
3. Update `README.md` and `CHANGELOG.md` (under `Unreleased`) when user-facing behavior changes.
4. Run the checks above locally (or verify they pass in GitHub Actions CI).
5. Open a pull request describing what changed, why, and how it was tested.

## Local Verification (inside a Shopware 6.7 project)

```bash
find src tests -type f -name '*.php' -exec php -l {} +
composer validate --no-check-publish
vendor/bin/phpunit -c phpunit.xml.dist
shopware-cli extension validate .
shopware-cli extension validate . --check-against next-major --only phpstan
```
