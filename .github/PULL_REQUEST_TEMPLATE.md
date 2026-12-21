## Summary

<!-- Describe what changed and why. -->

## Type of change

- [ ] Bug fix
- [ ] New feature
- [ ] Documentation / maintenance
- [ ] Compatibility update

## Verification Checklist

- [ ] PHP syntax lint passes (`php -l`)
- [ ] PHPUnit tests pass (and new behavior is covered by tests)
- [ ] PHPStan **level `max`** passes (`phpstan.neon.dist`)
- [ ] `shopware-cli extension validate .` passes (builtin, PHPStan, PHP-CS-Fixer, Prettier)
- [ ] `shopware-cli extension validate . --check-against next-major --only phpstan` passes
- [ ] No Shopware core modifications or unnecessary runtime dependencies
- [ ] `README.md` / `CHANGELOG.md` updated if user-facing behavior changed
