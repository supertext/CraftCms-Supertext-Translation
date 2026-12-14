# Working on this repository

Part of Supertext's "translation plugins for the top 20 open source CMS" project. Each CMS has its own repo named `Supertext/<CMS>-Supertext-Translation`. This one is the **Craft CMS 5** plugin (PHP, Composer package `supertext/craft-supertext-translation`, handle `supertext-translation`).

## Documentation rule (always)

Every plugin repo keeps three guides, and **every change that affects behaviour, settings, installation or the code structure updates them in the same commit**:

| File | Audience | Must cover |
| --- | --- | --- |
| `docs/INSTALLATION.md` | Administrators | Requirements, install/update/uninstall, API key, language setup, all settings, troubleshooting |
| `docs/USER_GUIDE.md` | Editors | How to translate and review in the CMS's own UI, what is and isn't translated, what errors mean |
| `docs/DEVELOPER.md` | Developers | Architecture, Supertext API protocol, local setup, tests, CI/deploy, releasing, known limitations/roadmap |

Also: `README.md` stays a short overview linking the three guides, and `CHANGELOG.md` gets an entry under *Unreleased* for every user-visible change. Before finishing any task, check the docs still match the code.

## Supertext account and API key links (always)

Everywhere an administrator enters or is told about the API key — the settings field's help text, the "no API key" / "authentication failed" messages, `docs/INSTALLATION.md`, `README.md` and the demo's `.env.example` — show both links (same as the WordPress plugin):

- Create a Supertext account (or log in): https://www.supertext.com/person/en/account/signin
- Generate the AI API key: https://www.supertext.com/en/integrations/api (supertext.com → Integrations → API; requires the **Admin** role)
- Platform API (API v2, *Classic API* off): workspace keys are generated at https://platform.supertext.com/en/settings/integrations (platform.supertext.com → Settings → Integrations → API keys). Wherever the platform API key is entered or rejected (the *Platform API key* field, the messages with *Classic API* off, the docs), link there instead (`Messages::PLATFORM_KEY_URL`, `Messages::keyUrl()`), and the account link to https://platform.supertext.com/en/signup (`Messages::PLATFORM_SIGNUP_URL`, `Messages::signupUrl()`).

Wording: "No Supertext account yet? Create one at supertext.com. Generate your API key at supertext.com → Integrations → API (requires the Admin role)." In the UI, links open in a new tab (`target="_blank" rel="noopener"`); where the CMS shows plain text only, use the bare URLs. New screens or messages that mention the key get the links too.

## UI languages (always)

The plugin's own UI (buttons, panels, dialogs, settings, permissions, messages) is available in English, German, French and Italian through the CMS's own translation mechanism, so it follows the user's back-end language. New or changed strings get all four languages in the same commit. Formal address (Sie, vous, Lei), the CMS's own terms in each language, "Supertext", placeholders and URLs never translated.

## Plugin list (always)

`README.md` ends with the shared list of all Supertext plugins (between the `<!-- supertext-plugins:start -->` and `<!-- supertext-plugins:end -->` markers). It is identical in every Supertext plugin repo: when a plugin is added, renamed or its description changes, update the list in **all** repos, not just this one.

## Releases (always)

Releases are published by `.github/workflows/release.yml`: never tag or create a GitHub release by hand. To release, follow `docs/DEVELOPER.md` → *Releasing* (new version section in `CHANGELOG.md`, same number in the version files) and push to `main`. A push without a new version releases nothing.

## Repo setup (always)

Every Supertext plugin repo has, and a new one gets from the start:

- `LICENSE` matching the license its manifest declares (`composer.json`, `package.json`, `pyproject.toml`, `.csproj`, plugin header).
- `SECURITY.md`: report vulnerabilities privately through GitHub's private vulnerability reporting or support@supertext.com, never in public issues.
- `.github/dependabot.yml`: weekly updates for its package ecosystem and GitHub Actions, minor and patch updates grouped into one pull request.
- `.github/workflows/checks.yml` (actionlint + zizmor on every push and PR, dependency review on PRs) and `.github/workflows/links.yml` (lychee weekly and on docs changes; broken links open the issue "Broken links in the docs"). Third-party actions are pinned to commit SHAs.
- `.github/workflows/dependabot-merge.yml`: merges Dependabot's minor and patch package updates once all other checks pass (built-in token, so GitHub Actions updates and majors stay for a person). See `docs/DEVELOPER.md` → *Dependency updates*.
- PHPStan in CI (`phpstan.neon`, baseline in `phpstan-baseline.neon`).
- On GitHub: the About box filled in (one-sentence description, website https://www.supertext.com, topics), `main` protected against force-pushes and deletion, Wiki and Projects off, Dependabot alerts, private vulnerability reporting, secret scanning with push protection and CodeQL default setup on, and the Supertext social preview image.
- A row in the plugin list (see *Plugin list*) and in the org profile (`Supertext/.github` → `profile/README.md`).

Claude sessions can't change GitHub repo settings (HTTP 403): add a new repo to Remy's setup script (`set-github-about`) instead of trying.

## Checks and alerts (always)

Before starting work in a repo, look at its open findings and fix what the task touches or what is quick: code scanning alerts (`gh api 'repos/Supertext/<Repo>/code-scanning/alerts?state=open'`), secret scanning alerts (`…/secret-scanning/alerts?state=open`), open Dependabot PRs and the issue "Broken links in the docs". New workflows and workflow changes must pass actionlint and zizmor; PHP code must pass PHPStan at the repo's level. See `docs/DEVELOPER.md` → *Code quality and security checks*.

## Demo accounts rule (always)

Every demo must be usable right after deployment, without anyone registering in a browser. On **every start**, the demo creates these accounts if they don't exist yet:

| Variables | Account |
| --- | --- |
| `DEMO_ADMIN_EMAIL`, `DEMO_ADMIN_PASSWORD` | Full administrator (for Supertext staff) |
| `DEMO_EDITOR_EMAIL`, `DEMO_EDITOR_PASSWORD` | Editor-level account that can translate content in every demo language; used for automated tests and screenshots. Where the CMS has no editor role that works out of the box, use the closest role and document it. |

- Existing accounts are never modified: no password resets from variables, no duplicates on restart.
- A password that doesn't meet the CMS's own password rules skips that account with a clear warning in the log. The demo still starts.
- Values live only in the hosting platform's variables (Railway). Never in the repo, in chat or in logs. Log the variable name, never the password.
- If the CMS has a first-run "create admin" screen, these accounts replace it. Document that once `DEMO_*` is set, the screen no longer appears.
- If a demo already used CMS-specific names (e.g. `TYPO3_ADMIN_*`, `PAYLOAD_ADMIN_*`), keep them as fallbacks for `DEMO_ADMIN_*`.
- The demo also seeds its target languages and at least one sample entry in the source language, and makes sure the editor account can access every target language.
- Document the variables in `docs/DEVELOPER.md` (demo section) and in the demo's `.env.example`.

## Screenshots rule (always)

The user guide and installation guide of every plugin include screenshots of the real UI: at least the translate action before and after translating, a translated result, the overwrite or retranslate warning if there is one, the plugin's settings or configuration screen, and the CMS's language setup. Screenshots are taken from the repo's own demo with the headless browser, by a committed script (e.g. `npm run docs:screenshots`), with real translations from the Supertext API (in CI with the secret `SUPERTEXT_API_KEY`; the stand-in API, which returns translations for the sample content, only without a key, e.g. in forks), so the guides never show placeholder text. Version reports always go to the stand-in, never the live Commando Center. Use no real customer data, no secrets, no local URLs (show the live API endpoint). Keep the images small (1× scale, cropped to the relevant part), store them in `docs/images/`, give each one descriptive alt text, and regenerate them in the same commit whenever the UI they show changes.

## Shared Supertext protocol

Two Supertext APIs, chosen by the setting **Classic API** (`Settings::$classicApi`, on by default, because the platform API doesn't keep links and lists reliably yet): the **Classic API** (AI file translation API v1, same as the WordPress plugin: POST HTML file → poll status → GET translation → DELETE) and, when it's off, the **platform API** (API v2, `sdk\V2`, `Bearer st_live_…` workspace keys, text requests; review service never used). The E2E run covers both (secrets `SUPERTEXT_API_KEY` and `SUPERTEXT_API_KEY_V2`, the demo's `SUPERTEXT_CLASSIC_API=0`). Details in `docs/DEVELOPER.md`. Never commit API keys; use the `SUPERTEXT_API_KEY` environment variable or the plugin's API key setting (an environment variable reference).

Lessons from the live API, apply them here: header `Authorization: Supertext-Auth-Key <key>` (strip a pasted prefix), retry HTTP 429 (per-second rate limit), and keep a whole text in one `data-st-id` element (each one is translated on its own). **Languages:** only the codes Supertext's `GET features` lists (the SDK's `Languages`, `supertext\crafttranslation\sdk\V1`): bare sources (`en`); targets regional only for de/en/fr/it/pt (`de-CH`, `en-US`), `zh-Hans`/`zh-Hant`, `sr-Latn`/`sr-Cyrl`, `gsw-u-sd-chzh`/`chbe`, bare for the rest (`es`, `nl`, `sl`). **Defaults only where obvious:** the site's *Supertext language* (a `forms.selectField` per site of the SDK's `targetOptions()`, preselected with `suggestTarget`; `config/supertext-translation.php` overrides it), else an exact match, else the SDK default (de→de-DE, en→en-US, fr→fr-FR, it→it-IT, pt→pt-PT, zh-CN→zh-Hans, zh-TW→zh-Hant, es-ES→es, …), else the error `unsupported_language` (en-IE, de-LI, gsw, … need a mapping); see `docs/DEVELOPER.md` → *Language codes*.

**Commando Center:** version reports, the automatic API key check and the public ping go through Supertext Plugin Health's `InstallationReporter` with the SDK's `checkApiKey()` (`src/api/Reporting.php`, `src/services/Reporting.php`, state in the table `supertext_state`); see `docs/DEVELOPER.md` → *Commando Center*. Reporting must never break a save or a translation.

## This repo

- Before committing: `vendor/bin/phpunit`, `vendor/bin/phpstan analyse`, PHP lint (`find src tests demo -name '*.php' -not -path '*/vendor/*' | xargs -n1 php -l`). CI also builds the demo image and runs `tests/demo-check.sh` against PostgreSQL and the stand-in.
- Test UI changes in the demo project (`demo/project`, see `docs/DEVELOPER.md` → Local development) and regenerate the screenshots they affect (`tests/docs/screenshots.mjs`).
- Demo movie (`docs/images/demo.gif` in the README): `tests/docs/movie.mjs` (`npm run movie`, see "Demo movie" in `docs/DEVELOPER.md`); re-record it when the Supertext box changes. Install and configuration movie (MP4 only, not committed): `tests/docs/movie-install.mjs` (`npm run movie:install`); re-record it when the installation steps or the settings page change.
- Expert review (a Supertext expert checks and corrects your translation, Supertext's fused file service, platform API only): `services/Reviews.php`, `controllers/ReviewsController.php`, `jobs/CheckReviewsJob.php` (no polling: Supertext's webhook, registered by `Reviews::ensureWebhook()` on public https sites, queues a check of one review, else *Update status* on the History tab; `api/ReviewWebhook.php`, `ReviewsController::actionWebhook()`, secret encrypted in `supertext_state`), table `supertext_reviews` (combined orders of the index action: one file and order per target site for all selected elements, rows sharing `translationId` and `batch`, `Reviews::quoteBatch()`/`placeBatch()`/`writeBackBatch()`, `FileExchange::exportBatch()`/`importInto()`), client calls `SupertextClient::quoteReview/orderReview/reviewStatus/downloadReview`; the reviewed HTML is written through `Translator::importFile()`. See `docs/DEVELOPER.md` → *Expert review*. Not in the live E2E run (paid).
- Translation review: per site in the Languages table of the settings page (`Settings::$languages[<handle>]['review']`, lightswitch in `_settings.twig`), address `reviewUrl` / `SUPERTEXT_REVIEW_URL`, second client from `SupertextClient::forReview()` (never for the key check, reports or files).
- New settings go in `src/models/Settings.php`, `src/templates/_settings.twig`, the German, French and Italian strings in `src/translations/{de,fr,it}/` **and** the settings table in `docs/INSTALLATION.md`.
- Element types (`Translator::ELEMENT_TYPES`: entries, categories, global sets, assets) and field rules live in `src/services/Translator.php` (`collectUnits`, `kindOf`) and `src/helpers/FieldValues.php` (Table, Link, SEOmatic, CKEditor chunks); keep "Field rules" in `docs/DEVELOPER.md` and "What is translated" in `docs/USER_GUIDE.md` in sync. New demo content needs entries in `tests/docs/samples.json` (the stand-in's translations).
- Keep `src/api/` free of Craft classes (unit tests run without Craft).
- All Supertext API calls go through the Supertext PHP SDK, shipped in `lib/supertext-sdk` with its namespace changed to `supertext\crafttranslation\sdk` and wrapped by `src/api/SupertextClient.php`. Never edit `lib/supertext-sdk`: fix the SDK in `Supertext/Supertext-API-SDK-Guide` and run `scripts/vendor-sdk.sh`. Every SDK error code needs a reason in `SupertextClient::REASONS`, a `Messages::of()` arm and strings in `de`, `fr` and `it`.
- Version reports, the key check result and the ping answer come from Supertext Plugin Health, shipped in `lib/supertext-plugin-health` with its namespace changed to `supertext\crafttranslation\pluginhealth`. Never edit `lib/supertext-plugin-health`: fix it in `Supertext/PluginHealth-Supertext-Translation` (`plugin-health/`) and run `scripts/vendor-plugin-health.sh <tag>`.
- Strings used by the edit-page JavaScript must be listed in `TranslateAsset::MESSAGES`.
- The plugin handle `supertext-translation` and the permission `supertext-translation:translate` are stored in users' projects; renaming them is a breaking change.
- End-to-end tests against the real Supertext API: `.github/workflows/e2e.yml` with `tests/e2e/` (see "End-to-end tests" in `docs/DEVELOPER.md`). The key is only the GitHub secret `SUPERTEXT_API_KEY`, set by Remy; sessions don't use a live key. Behaviour changes need matching checks in `tests/e2e/live.mjs`.
- `demo/` is the Railway demo (`railway.json` → `demo/Dockerfile`, context = repo root). Demo-only setup lives in `demo/project/modules/supertextdemo`; it only creates what's missing, so changes to the demo's data model need a fresh database or an explicit step there. Demo secrets live only in Railway variables.

## Live E2E runs share one API key (always)

Every push to `main` that touches the plugin, the demo or the tests starts the live E2E run, and all Supertext plugin repos share one Supertext API key, which is rate-limited per second. When the same kind of change goes to several repos, push them one repo at a time, at least 3 minutes apart (a loop with `sleep 180`), never in parallel. Docs-only changes (`docs/`, `README.md`, `CHANGELOG.md`, `CLAUDE.md`) don't start it and can go together. A live run that failed with `RATE_LIMIT_EXCEEDED` collided with another repo's run, it isn't a bug: rerun it on its own.
