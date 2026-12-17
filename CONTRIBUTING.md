# Contributing to WPNoinlink

Thank you for helping. Bug reports, ideas and pull requests are welcome.

## Reporting a bug or asking for a feature

Open an [issue](https://github.com/hparviz/WPNoinlink/issues) with:

- WordPress, PHP and WPNoinlink versions, and whether WooCommerce is active,
- the URL or link that is not handled as expected and the rule you used,
- what you expected and what happened.

Security problems: see [SECURITY.md](SECURITY.md). Please do not report them in public issues.

## Pull requests

1. Fork the repository and create a branch from `main`.
2. Keep the change focused on one thing.
3. Run the checks below; all must pass.
4. Describe what changed and why in the pull request.

Every pull request runs the same checks on GitHub Actions.

## Checks

```bash
# Unit tests (no WordPress install needed)
php tests/run.php

# Integration tests on real WordPress + WooCommerce (WordPress Playground, Node.js 24)
(cd tests/integration && npm ci --ignore-scripts)
bash tests/integration/run.sh

# PHP syntax on all supported versions is checked by CI (PHP 7.4 to 8.4)
find . -name '*.php' -not -path './vendor/*' -not -path '*/node_modules/*' -print0 | xargs -0 -n1 php -l

# Coding standards: WordPress security sniffs and PHPCompatibilityWP (rules in .phpcs.xml.dist)
composer global require squizlabs/php_codesniffer:3.13.6 wp-coding-standards/wpcs:3.4.1 phpcompatibility/phpcompatibility-wp:2.1.8
phpcs
```

## Code rules

- Escape all output, sanitize all input, check nonces and capabilities on every form and AJAX action.
- Prefix global functions, classes, constants and hooks with `wpnl_` / `WPNL_`.
- User-facing strings are translatable with the `wpnoinlink` text domain. New strings also need a
  Persian translation in `languages/`.
- Keep PHP 7.4 and WordPress 5.7 compatibility.
- Add or update a test in `tests/` for behaviour changes.

## License

By contributing, you agree that your contribution is licensed under the
[GPL-2.0-or-later](LICENSE), the license of this project.
