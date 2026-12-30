# Release Notes for Supertext Translation

## Unreleased

- Removed: support for PHP 8.2 (end of life on 2026-12-31). The plugin needs PHP 8.3 or later.
- The demo's Composer packages are updated (Craft CMS 5.12.8 with the latest patch releases of its libraries).
- Supertext SDK 0.8.3 bundled (no change in behaviour for Craft).
- Changed: in the Supertext box, **Order expert review** uses the languages ticked under **Into** at the top of the box (one choice for AI translation and the review) instead of its own list.
- Fixed: with **Optimise your review** ticked and no briefing yet, the box and the bulk dialog showed the price from before (for example for fewer languages) after other choices changed. They now show the new price right away.
- Changed: the expert review in the entry's Supertext box is described as in the bulk dialog: *A Supertext expert checks and corrects your translation*.
- Changed: ticking **Optimise your review** shows its price right away, in the box and in the bulk dialog, before the briefing is written. The briefing is still needed to order.

- The platform API's key links point to where workspace keys are made, [platform.supertext.com → Settings → Integrations → API keys](https://platform.supertext.com/en/settings/integrations): the *Platform API key* field, the *Classic API* switch and, with *Classic API* off, the "no API key", "authentication failed" and API key check messages (in all four languages). There, "No Supertext account yet?" links to [platform.supertext.com](https://platform.supertext.com/en/signup) too.
### Added

- **Expert review**, as on Supertext's platform: the option *Optimise your review* ("A more detailed review with stylistic fixes.") replaces the *Optimisation* checkbox, with the briefing box "Brief your reviewer on your tone, audience or brand voice" and indented under *Expert review*; the price per language is a table with price, delivery and total. Ticking *Optimise your review* keeps the price on screen; the new one comes as soon as the briefing has text, and the old one stays visible, dimmed, until it arrives.
- **Expert review:** *Order expert review* in the Supertext box orders an AI translation that a Supertext expert checks and corrects (Supertext's *Verification*, or *Optimisation* with a briefing for the expert), with the price and expected delivery per site first and a confirming second click. Available with *Classic API* off (Supertext's platform API, same workspace key) and the permission *Order professional translations (paid)*. On a public https site, the first order registers a webhook at Supertext, so a delivered review is written within seconds; otherwise *Update status* on the History tab fetches it and writes a delivered review into the site like an AI translation; the *History* tab lists them under *Expert reviews* with *Update status*. Needs a database migration (new table `supertext_reviews`). In English, German, French and Italian.
- Supertext SDK 0.8.2 bundled: a delivered review or an imported HTML file keeps internal links and images (Craft's `{entry:…}` and `{asset:…}` references). Before, a text with such a link or image was refused and left out, so a reviewed page was only partly written.
- History tab, expert reviews: **Write again** downloads a delivered review once more and writes it into the site (all items of a combined order); a row says how many texts couldn't be written; words and price once per combined order with *One order with N items*.
- The demo runs Craft CMS 5.12.8.

- **Links tab and waiting links:** a link in a translation to a page that isn't in the target site yet waits and is pointed to that page as soon as it is saved in the site (in the background, also in saved drafts). The plugin's settings page gets a *Links* tab that lists every link of translations to the site's own pages and where it points, with *Keep the source site's page* and *Update links now* (permission *Translate content with Supertext*). Needs a database update (new table `supertext_links`).
- **Professional translation:** *Order professional translation* in the Supertext box gets a price from Supertext for the chosen sites and translation type (BASIC, PREMIUM, CREATIVE), shows the delivery options with price and date, and orders with a second click. When Supertext's translators are done, Supertext sends the translation back and it is written into the site like an AI translation (revision, Matrix, links, drafts). New settings *Account email* (`$SUPERTEXT_ACCOUNT_EMAIL`), *Order API Key* (`$SUPERTEXT_ORDER_API_KEY`) and *ServiceId*, with *Test connection* (Supertext's account check); new permission *Order professional translations (paid)*; the plugin's settings page gets a *History* tab that lists the orders (also for editors who may order, linked from the box as *Order history*) and fetches a finished translation with *Update status* where Supertext can't reach the site. Needs a database update (new table `supertext_orders`).

### Changed

- Version reports and the ping answer name the plugin by its slug, `craftcms-supertext-translation`: the GitHub repository name in lower case, the identifier Supertext uses for it everywhere (admin plane, platform-api, Plugin Health). It sent `CraftCms-Supertext-Translation` before; Plugin Health maps the old name, so the installation keeps its history. Requests to the Supertext API keep their User-Agent.
- **Expert review:** typing the briefing no longer asks for a new price at every pause; the price changes only when the briefing becomes empty or filled, and the order takes the final text.
- **Platform API key per environment:** with *Supertext API* on *Staging* (or *Testing*), the platform key `$SUPERTEXT_API_KEY_V2` is read from `SUPERTEXT_API_KEY_V2_STAGING` (`_TESTING`) when that variable exists; one field, no extra setting.
- **Expert review for many items:** the index action's dialog offers *Supertext AI* or *Expert review* (platform API, permission to order). For an expert review it sends all selected items (up to 50) as **one order per language**, so Supertext's minimum per order applies once per language instead of once per item, shows each language's price and the total and what isn't included, and orders after a confirmation click. *Order*: migration `m261203_000000_review_batches` (column `batch`).
- **Translate many items at once:** the index action *Translate with Supertext* opens a dialog: choose the target sites (instead of always all) and whether to **overwrite existing translations** (instead of always skipping them).
- **Expert review:** an **Optimisation** checkbox chooses the service; ticking it shows the briefing field, which Optimisation needs. Unticked, it is always Verification (no briefing is sent).
- Settings: **Supertext API** (*Live*, *Staging*, *Testing*) now applies to the platform API too (`api-platform.supertext.com`, `api-platform.staging.supertext.com`, `api-platform.testing.supertext.com`). The *Professional translation* section is shown only while *Classic API* is on; *Review service address* and the *Translation review* column are greyed out while it is off. The page follows the switch at once, before saving.
- Settings: **Classic API** is now the first setting, and only the key of the API in use is shown (*API key*, *Supertext API* and *Custom API address* for the Classic API; *Platform API key* for the platform API).
- **Expert review:** the price is shown as soon as *Order expert review* is opened (all sites ticked) and follows every change of the sites or the briefing; no *Get price* click.
- **Images tab:** *Utilities → Supertext images* is now the **Images** tab of the plugin's settings page (`admin/supertext/images`), for users with *Translate content with Supertext* (it needed the utility's permission before).
- With *Classic API* off, the Supertext box no longer offers *Order professional translation*: it offers the expert review instead. Professional translations already ordered still come back.
- **Platform API key:** a second key setting below *Classic API*, `$SUPERTEXT_API_KEY_V2` by default. While *Classic API* is off, the plugin uses the workspace key from it, so both keys can stay on the server and switching the API needs no key change. Without it, the *API key* is used for both APIs as before.
- The Supertext box shows only what is set up: *Translate* with an API key, *Order professional translation* with the order credentials, *Export for translation* and *Import translation* only while neither is set. The settings page says so at the top; the API key is no longer marked required.
- Settings: the help text of **Classic API** is shorter; it only says which key each API needs (the platform API's limits are in the installation guide).

### Fixed

- Images tab: an image's address is linked only when it is a web address (also for an asset reference whose asset no longer exists).
- Settings: *API address in use* shows the platform API's address while *Classic API* is off (it showed the Classic API's).

## 1.4.0 — 2026-11-30

### Added

- **Supertext's platform API**, as an option: the new setting **Classic API** below the API key is on by default, so nothing changes. Turn it off to translate through Supertext's new platform API with a workspace key (`st_live_…`): texts go to Supertext directly instead of as a document. It doesn't keep links and lists as reliably as the classic API yet, so check its translations before publishing; *Translation review* needs the Classic API. New messages: *Your Supertext credit is used up* and *Supertext refused the request*. Supertext SDK 0.8.0.

### Security

- The Supertext box, translating and *Export for translation* check that the editor may view the content in its source site (Craft's own view permissions). Before, an editor with the Supertext permission could export the texts of entries in sections they can't view.

## 1.3.0 — 2026-11-27

### Added

- **Links point to the translated pages:** links to the website's own entries and categories (in CKEditor text and Link fields, and addresses of the source site's pages typed by hand) point to the same page in the target site, with anchor and query kept. Setting *Point links to the translated pages* (on by default).
- **Localized images are kept:** when a translation is overwritten, a site's own images in CKEditor text (such as localized screenshots) stay as long as the source's image in that place hasn't changed, with the newly translated alternative text. If the source's image was replaced, the site gets the new one, marked *to check*. The box shows *N image(s) to check*; the new *Utilities → Supertext images* lists every translated image, source and site side by side, with *Mark as checked*.
- **Save translations as drafts** (off by default): entries are translated into a draft of the target site (*Supertext: <site name>*) for editors to review and apply, and the box links to it (*Open draft*). Off, translations are saved directly as before.
- **Translate page addresses (slugs)**: *Only the first time* (default), *Always* or *Never*.
- In English, German, French and Italian.

### Changed

- Slugs are now translated only while a site still has the source's slug: overwriting a translation keeps the site's slug, so a live page's address no longer changes. Choose *Always* under *Translate page addresses (slugs)* for the previous behaviour.
- CKEditor text is sent with its stored reference tags (`{entry:…}`, `{asset:…}`) instead of the addresses they resolve to, so links and images stay linked to their entries and assets in every site.

## 1.2.0 — 2026-11-26

- Added: Indonesian, Romanian, Thai and Vietnamese (`id`, `ro`, `th`, `vi`) can be chosen as Supertext languages, all with formal and informal address (Supertext SDK 0.7.0).
- Docs: the user guide shows a translated category and image, and the demo movie ends with the translated page *About us* (an entry nested in CKEditor, a table and a link label).

## 1.1.0 — 2026-11-25

### Added

- **Send configuration to Supertext** on the settings page (below *Send version information to Supertext*, administrators only): sends Supertext the plugins installed on the site (name, version, enabled or not) and every site's language with its Supertext language, so Supertext support can help better. Only when clicked, and only while version information is on. In English, German, French and Italian. Bundled Supertext Plugin Health updated to 0.4.0.
- **Categories, global sets and assets** are translated too: the same *Translate with Supertext* box on their edit page (for global sets below the fields), *Translate with Supertext* in the category and asset indexes, the console command and translation files. Assets: the title (when it is words, not a file name) and the alternative text.
- **More field types:** Table fields (cells of text and row heading columns), Link fields (label, title text, ARIA label) and SEOmatic's *SEO Settings* (texts written by hand; templates and texts taken from other fields stay as they are).
- **Entries nested in CKEditor fields** are translated. When the CKEditor field is translated per site, each site keeps its own nested entries: the target site's entries are updated in the same order, missing ones are copied from the source like Craft's *copy from site*, and ones no longer used are deleted.
- Demo: the page *About us* (an entry nested in CKEditor, a table, a link), the category group *Topics*, the global set *Footer* and an image, with checks in CI and in the live end-to-end test, and two new screenshots in the user guide.

### Changed

- The permission is now called *Translate content with Supertext* (the same permission as *Translate entries with Supertext*; nothing to change in user groups). Messages say "this content" instead of "the entry" where they are about any kind of content.
- Translation file references can start with `category:`, `global:` or `asset:` besides `entry:`; files exported by earlier versions still import.
- The demo runs Craft CMS 5.12.3 with Twig 3.31.1 and CKEditor 5.10.0 (was 5.12.1 with Twig 3.30.0, which has security advisories). CKEditor 5.10.0 is needed with Twig 3.31: older versions break pages that show a CKEditor field (HTTP 500).
- The plugin's icon under *Settings → Plugins* is now the Supertext logo instead of Craft's default plug.
- The screenshots in the guides show real Supertext translations (taken with the live API in CI instead of the stand-in's fixed texts).
- The plugin's *Documentation* link (*Settings → Plugins*) opens the README on GitHub instead of the `docs` folder listing.

### Fixed

- Opening an edit page no longer makes Craft autosave a draft ("Showing your unsaved changes"): the Supertext box's own checkboxes and radio buttons counted as changes to the content.
- A slug that isn't translatable (the same in every site) is no longer overwritten.

## 1.0.0 — 2026-11-09

First stable release. Every plugin release is now tested end to end against the live Supertext API (`.github/workflows/e2e.yml`).

### Fixed

- Demo: no database backup before updates (the image has no `pg_dump`, so `craft up` failed after a Craft update), and a failing `craft up` no longer prints lines containing the database password to the log.

### Added
- Demo movie in the README (`docs/images/demo.gif`): an editor translates an entry into German and French with the Supertext box and opens the German version. Recorded by `tests/docs/movie.mjs` against the demo and the stand-in API; the MP4 version has an English voice (Piper voice “alba”, CC BY 4.0). Install and configuration movie (MP4, not committed): `tests/docs/movie-install.mjs` (`npm run movie:install`) shows an administrator installing the plugin, the API key as an environment variable and the Languages table.
- **Translation review** on/off per site (*Settings → Plugins → Supertext Translation → Languages*, switch *Translation review*, off by default): translations into a site with it on go through Supertext's review service (Supertext Localization Review), where customers and Supertext linguists correct them on the website with a Chrome extension; corrections come back into Craft with the next translation, and texts translated before keep their (reviewed) wording. Same API key, billing, languages and messages; other sites keep going directly to Supertext. New setting *Review service address* (`reviewUrl`, defaults to Supertext's review service; empty turns review off everywhere; `SUPERTEXT_REVIEW_URL` on the server wins). `config/supertext-translation.php` can set `languages.<handle>.review`. In English, German, French and Italian.
- Requests to Supertext name the plugin's version in the User-Agent (`CraftCms-Supertext-Translation/<version>`).
- Export for translation (XLIFF 1.2 or HTML) and import of translated files; Supertext SDK 0.5.0. In the Supertext box on the entry page: *Export for translation* (file format, sites, *Download file*) downloads the entry's texts (the same as a Supertext translation: title, slug, text and rich-text fields, Matrix entries); *Import translation* uploads the translated file (at most 10 MB, read in memory only) and saves it like a Supertext translation (new revision; a site with its own text only with *Overwrite existing translations*). Texts whose source changed since the export are skipped unless *Also import texts whose source changed since the export* is ticked; the summary lists imported, skipped, untranslated, broken-formatting and missing texts per entry and site. Same permission as translating, plus saving the entry in the target site. In English, German, French and Italian.
- French and Italian control panel texts, and German where it was missing: messages from Supertext (limit reached, authentication failed, timeouts and others) and the environment names in the settings now appear in the user's control panel language too. The "no API key" and "authentication failed" messages now also link to Supertext account sign-up.
- Automatic API key check: after every save of the plugin settings (shown as a notice), on *Test connection*, when the key in the environment changed and when Supertext rejects the key during a translation. The settings page shows the latest result with its time (*the connection works*, *rejected*, *no key*, *Supertext can't be reached*, *error*), with the links to create a Supertext account and generate a key, in English, German, French and Italian. `php craft supertext-translation/translate/check` shows it too.
- *Send version information to Supertext* (on by default; `SUPERTEXT_VERSION_REPORTS=0` on the server turns it off): when the settings are saved and after an update, the plugin sends the site URL, the plugin, Craft CMS, PHP and SDK versions, whether a key is set, the key check result and the ping address to Supertext, so Supertext support can see which version you run. No content, no API key and no personal data.
- Public ping endpoint `actions/supertext-translation/ping` that only echoes Supertext's challenge, so Supertext can check the site is reachable (404 with version reports off).
- New table `supertext_state` for the key check and the version reports (run `php craft up` after updating).
- Support: the Supertext support form is linked in the README, the user guide and GitHub's "New issue" page.

### Changed
- Tested on PHP 8.5 as well (CI runs PHP 8.2–8.5); the demo runs Craft CMS 5.12.0.1 and CKEditor 5.9.0.
- All Supertext API calls now go through the official Supertext PHP SDK (0.2.1), bundled with the plugin (nothing extra to install).
- Version reports, the API key check result and the reachability ping now use [Supertext Plugin Health](https://github.com/Supertext/Commando-Center-Supertext-Translation/tree/main/plugin-health) 0.1.0 (bundled in `lib/supertext-plugin-health`); Supertext SDK updated to 0.3.0 (now 0.4.0). No change for sites: settings and stored state stay as they are.
- **Language mapping with defaults** (Supertext SDK 0.4.0): each site's *Supertext language* is a select of Supertext's languages, with the names in your control panel language and the code (e.g. *Deutsch (Schweiz) (de-CH)*). It preselects the site's language where Supertext offers it, else its usual variant (`de` → German (Germany) `de-DE`, `en` → `en-US`, `zh-CN` → `zh-Hans`, `es-ES` → `es`), and a site nobody mapped is translated with that default instead of failing. Only languages without an obvious default (`en-IE`, `de-LI`, `gsw`, …) show *— choose —*, are marked *Not mapped* and get *The language … has no Supertext language yet*, which now names *Settings → Plugins → Supertext Translation → Languages*. Saving checks the codes against Supertext's list. *Form of address* only appears for languages that offer it. `config/supertext-translation.php` (`languages`) overrides a site's choice; its select is then disabled with a note. `php craft up` converts Supertext languages saved by older versions to the list's spelling (`de_ch` → `de-CH`, `de` → `de-DE`) and removes values that are no Supertext language (logged as a warning).
- **Languages are no longer guessed.** Each site's *Supertext language* is chosen from Supertext's own language list in the plugin settings; sites whose language is a Supertext code (`de-CH`, `fr-CH`, `es`, `zh-Hans`, apart from case and `_`/`-`) are pre-filled. Every other site needs a choice: a site in `de` needs German (Germany), (Switzerland) or (Austria). Sites without one are marked *Not mapped* and get the message *The language … has no Supertext language yet* (nothing is sent for them; the other sites are translated). The source language is sent without region, from the same setting. Older default regions were wrong for most languages (Supertext wants `es`, `sl`, `nl` without region, `zh-Hans` instead of `zh-CN`).
- *Form of address* warns for languages where Supertext offers no formal/informal choice (English, Swiss German, Romansh, Albanian, Serbian), and such a translation gets its own message.
- *Test connection* shows the API key check's result instead of "Connected".
- An unsupported language pair now has its own message, naming the codes ("Supertext does not support this language pair (en → xx-YY)"), in English, German, French and Italian.

## 0.1.0 — 2026-10-07

### Added
- First version for Craft CMS 5.
- *Translate with Supertext* box on the entry edit page: translate the current site's version into the entry's other sites, with "Already translated" / "Translated with Supertext on …" per site and an explicit *Overwrite existing translations* option.
- Translates titles, slugs (as words, then slugified), Plain Text, CKEditor and Redactor fields and the nested entries of Matrix fields; only fields that are translatable in Craft.
- Saves each translation as a new revision ("Translated with Supertext from …").
- Entry index action *Translate with Supertext* (queue; sites without their own text only).
- Permission *Translate entries with Supertext*; the editor's site and section permissions are checked.
- Settings: API key (environment variable reference, with or without the `Supertext-Auth-Key` prefix; the field links to the Supertext signup and the API key page, *supertext.com → Integrations → API*, Admin role required), Live/Staging/Testing API or a custom address, Supertext language and form of address per site, timeout, *Test connection*.
- Console commands `supertext-translation/translate` and `supertext-translation/translate/check`.
- Retries when the Supertext API answers HTTP 429 (rate limit).
- English and German control panel texts.
- Demo for Railway (`demo/`) with demo accounts, four sites and a sample article created on every start.
