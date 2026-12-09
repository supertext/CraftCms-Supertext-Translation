# Contributing

Thanks for helping improve Supertext Translation for Craft CMS. The plugin is maintained by [Supertext](https://www.supertext.com).

## Questions, bugs and ideas

- **Questions and problems:** use the [support form](https://integrations.supertext.com/en/support?platform=craft-cms). You get an answer by email, and the request is tracked as an issue in this repository (without your contact details).
- **Bugs and feature requests:** open an [issue](https://github.com/Supertext/CraftCms-Supertext-Translation/issues). Please include the Craft, PHP and plugin versions, the steps to reproduce and what you expected.
- **Security problems:** never in a public issue. See [SECURITY.md](SECURITY.md).

Issues and pull requests are in English (German, French and Italian are fine too).

## Pull requests

We accept changes as pull requests against `main`:

1. Fork the repository and create a branch.
2. Make your change, following the rules below.
3. Run the checks locally (see [Local development](docs/DEVELOPER.md#local-development) and [Tests](docs/DEVELOPER.md#tests)):
   ```bash
   composer install
   vendor/bin/phpunit
   vendor/bin/phpstan analyse
   ```
4. Open the pull request with a short description of what changes and why. CI (PHPUnit on PHP 8.2–8.5, PHPStan, the demo check, Semgrep, actionlint and zizmor) must pass.

A maintainer reviews every pull request from outside Supertext before it's merged.

## What a contribution needs

- **Tests:** new functionality and bug fixes come with tests in the automated test suite: unit tests in `tests/unit/`, and for behaviour in the control panel checks in `tests/demo-check.sh` or `tests/e2e/live.mjs`. A pull request that adds functionality without tests isn't merged.
- **Documentation:** a change to behaviour, settings or installation updates [docs/INSTALLATION.md](docs/INSTALLATION.md), [docs/USER_GUIDE.md](docs/USER_GUIDE.md) and [docs/DEVELOPER.md](docs/DEVELOPER.md) in the same pull request, and gets an entry under *Unreleased* in [CHANGELOG.md](CHANGELOG.md).
- **UI languages:** new or changed strings in the plugin's UI need German, French and Italian in `src/translations/{de,fr,it}/` (formal address).
- **Code style:** PSR-12, PHP 8.2, strict types in new code, no new PHPStan findings (level 5). Details under [Conventions](docs/DEVELOPER.md#conventions).
- **Bundled libraries:** don't edit `lib/supertext-sdk` or `lib/supertext-plugin-health`; they are copies of Supertext's SDK and Plugin Health (see [docs/DEVELOPER.md](docs/DEVELOPER.md)).
- **No secrets:** never commit API keys or passwords.

By contributing you agree that your contribution is licensed under the [MIT license](LICENSE) of this project.
