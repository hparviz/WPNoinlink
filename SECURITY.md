# Security policy

## Supported versions

Security fixes are made for the latest release only. The GitHub edition (WPNoinlink) updates
itself from this repository; the WordPress.org edition (Noinlink) updates from WordPress.org.

| Version | Supported |
|---------|-----------|
| Latest release | Yes |
| Older releases | No, please update |

## Reporting a vulnerability

Please **do not** open a public issue for a security problem.

Report it privately through GitHub:
[Security → Report a vulnerability](https://github.com/hparviz/WPNoinlink/security/advisories/new).

Please include:

- the plugin version and edition (GitHub or WordPress.org),
- what an attacker can do and which user role they need,
- steps or a proof of concept to reproduce it.

## What happens next

- You get a first answer within 7 days.
- Confirmed problems are fixed in a new release, usually within 30 days, depending on severity.
- The fix is published as a GitHub security advisory. You are credited unless you ask not to be.

## How the code is checked

Every change runs these checks on GitHub Actions:

- unit tests on PHP 7.4 to 8.4,
- PHPCS with the WordPress security sniffs (escaping, sanitizing, nonces, prepared SQL) and PHPCompatibilityWP,
- CodeQL for the JavaScript and the workflows,
- OpenSSF Scorecard for the repository and the release process.
