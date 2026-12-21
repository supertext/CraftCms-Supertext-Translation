# Installation guide — Supertext Translation for Craft CMS

For administrators who install and set up the plugin. Editors find their part in the [user guide](USER_GUIDE.md).

## Requirements

- Craft CMS 5 (any edition; giving editors their own permissions needs user groups, i.e. Craft Team or Pro), PHP 8.2 or later
- A multi-site setup: one site per language, e.g. *English* (`en-US`), *Deutsch* (`de-CH`), *Français* (`fr-CH`)
- Sections whose entries exist in those sites (*Propagation method* other than "Only save entries to the site they were created in"); the same for category groups and volumes (assets) you want to translate
- A Supertext account with an API key (see [API key](#api-key))
- The server must reach `https://api.supertext.com` over HTTPS (and, for [Translation review](#translation-review), Supertext's review service)

## Install

The plugin is not in the Plugin Store yet. Install it with Composer from this repository:

```bash
composer config repositories.supertext vcs https://github.com/Supertext/CraftCms-Supertext-Translation
composer require supertext/craft-supertext-translation:dev-main
php craft plugin/install supertext-translation
```

Or install it in *Settings → Plugins* after the `composer require`. Installing creates two small database tables: `supertext_translations` (when an entry was last translated into a site) and `supertext_state` (the latest API key check and what was last sent as version information, see [Version information and the API key check](#version-information-and-the-api-key-check)).

### Update

```bash
composer update supertext/craft-supertext-translation
php craft up
```

`php craft up` runs the plugin's migrations (e.g. the `supertext_state` table added with the API key check).

### Uninstall

*Settings → Plugins → Supertext Translation → Uninstall* (or `php craft plugin/uninstall supertext-translation`), then `composer remove supertext/craft-supertext-translation`. Translations already made are normal entry content and stay; only the plugin's tables (last translations, recorded images, professional translation orders, the reporter's state) and settings are removed. Open professional translation orders keep running at Supertext, but their translations can't be written back any more.

## API key

You need a Supertext account and an API key:

- **Account**: no Supertext account yet? [Log in or create a Supertext account](https://www.supertext.com/person/en/account/signin) with your e-mail address.
- **API key**: generate it at [supertext.com → Integrations → API](https://www.supertext.com/en/integrations/api). This requires the **Admin** role in your Supertext account; ask your Supertext admin if you don't see the page.
- **Platform API key** (only if you turn *Classic API* off): no platform account yet? [Create one at platform.supertext.com](https://platform.supertext.com/en/signup). Then generate a workspace key (`st_live_…`) at [platform.supertext.com → Settings → Integrations → API keys](https://platform.supertext.com/en/settings/integrations).

The **API key** field in the plugin settings links to both pages, the **Platform API key** field to platform.supertext.com.

**Which API:** the **Classic API** switch at the top of the settings is on by default: the plugin uses Supertext's classic API with a key from supertext.com → Integrations → API. Turn it off to try Supertext's new **platform API** with a workspace key (it starts with `st_live_`; generate it at [platform.supertext.com → Settings → Integrations → API keys](https://platform.supertext.com/en/settings/integrations); see [Supertext's API documentation](https://www.supertext.com/en/neo/documentation/api)). The two use different keys: keep the classic key in `SUPERTEXT_API_KEY` and put the workspace key in `SUPERTEXT_API_KEY_V2` (the **Platform API key** field references it; the settings show only the key field of the API that is switched on, and with the Classic API also *Supertext API* and *Custom API address*); the plugin uses whichever key belongs to the API that is switched on. Without `SUPERTEXT_API_KEY_V2`, the platform API uses `SUPERTEXT_API_KEY`. The platform API doesn't keep links and lists as reliably as the classic API yet (a link can end up on another word, a list's markup can break), and *Translation review* works with the Classic API only, so check its translations before publishing.

1. Add the key to the server's environment, e.g. in `.env`:

   ```bash
   SUPERTEXT_API_KEY="your-key"
   # optional, for the platform API (Classic API off):
   SUPERTEXT_API_KEY_V2="st_live_…"
   # optional, the platform API key for Supertext's staging environment:
   SUPERTEXT_API_KEY_V2_STAGING="…"
   ```

   You can paste it with or without the `Supertext-Auth-Key ` (or `Bearer `) prefix that Supertext shows. The plugin sends it as `Authorization: Supertext-Auth-Key <key>` (Classic API) or `Authorization: Bearer <key>` (platform API).
2. *Settings → Plugins → Supertext Translation*: the **API key** field (shown while *Classic API* is on) already contains `$SUPERTEXT_API_KEY`; the **Platform API key** field (shown while it is off) `$SUPERTEXT_API_KEY_V2`. Keep the variable reference there: the setting is stored in the project config, and with the reference the key itself never ends up in your repository.
3. Save the settings. The plugin then checks the key automatically (a cost-free call to the Supertext API; nothing is translated or billed) and shows the result: *API key checked: the connection to Supertext works.*, *Supertext rejected the API key* (with the links to create an account and generate a key), *No API key is set yet*, or that Supertext couldn't be reached. An invalid key never blocks saving. The **API key check** on the settings page shows the latest result with its time; **Test connection** checks again.

![The plugin settings: API key as $SUPERTEXT_API_KEY, Classic API on, Supertext API "Live", custom API address, the API key check with Test connection, the API address in use and the language table](images/06-settings.png)

## Languages

The plugin translates into the **language of each site**. Set the languages in *Settings → Sites*; use regional codes where they matter (`de-CH` writes "ss" instead of "ß", `fr-CH` and `it-CH` use Swiss conventions).

![Settings → Sites: English en-US (primary), Deutsch de-CH, Français fr-CH and Italiano it-CH](images/08-sites.png)

In the plugin settings, the **Languages** table lists every site. Per site you set:

- **Supertext language**: a select with Supertext's own list (each language's name in your control panel language and its code, e.g. *Deutsch (Schweiz) (de-CH)*): the language Supertext translates into, and from when the site is the source. You never type a code. Until you save a choice, the select shows a suggestion:
  - the site's language itself when it **is** a Supertext code (apart from upper/lower case and `_`/`-`), e.g. `de-CH`, `fr_ch` → `fr-CH`, `es`;
  - else its usual variant (the defaults below), e.g. a site in `de` → *German (Germany)* `de-DE`; choose *German (Switzerland)* `de-CH` or *German (Austria)* `de-AT` if that's what the site is;
  - else *— choose —*, marked *Not mapped*: the site's language has no obvious Supertext language (e.g. `en-IE`, `de-LI`, `fr-BE`, `gsw`, `sr-RS`). It isn't translated until you choose one (editors see *The language … has no Supertext language yet*); the other sites are.

  A site you haven't saved a choice for is translated with the same suggestion, so saving the page only makes it explicit. Saving checks every value against Supertext's list.
- **Form of address**: *Formal* (Sie, vous), *Informal* (du, tu) or *Default*. Shown only for Supertext languages that offer the choice; English, Swiss German, Romansh, Albanian and Serbian show *Not offered for this language* (always *Default*).
- **Translation review**: on or off (off by default), see [Translation review](#translation-review).

Defaults for a site language that isn't a Supertext code itself (the Supertext SDK's, the same in every Supertext plugin):

| Site language | Supertext language |
| --- | --- |
| `de`, `en`, `fr`, `it`, `pt` | `de-DE`, `en-US`, `fr-FR`, `it-IT`, `pt-PT` |
| `zh`, `zh-CN`, `zh-SG` / `zh-TW`, `zh-HK`, `zh-MO` | `zh-Hans` / `zh-Hant` |
| `sr`, `sr-Latn-RS` / `sr-Cyrl-RS` | `sr-Latn` / `sr-Cyrl` |
| A region of a language Supertext offers without region | the bare code: `es-ES`, `es-419` → `es`, `nl-NL` → `nl`, `nb-NO` → `nb` |
| Anything else (`en-IE`, `de-LI`, `fr-BE`, `gsw`, `sr-RS`, `no`) | none: choose one |

**Override from a config file:** `config/supertext-translation.php` can set the Supertext language (and form of address and *Translation review*) per site handle, e.g. for automated setups; it wins over the settings page, where that site's select is then disabled with the note *Set in config/supertext-translation.php* (a `review` set there disables that site's *Translation review* switch):

```php
<?php
return [
    'languages' => [
        'german' => ['code' => 'de-CH', 'politeness' => 'more', 'review' => true],
    ],
];
```

Supertext accepts exactly these codes (its `features` list, October 2026). The source language is always sent without region (`en-US` → `en`), from the same setting.

| Language | Supertext codes |
| --- | --- |
| German, English, French, Italian, Portuguese | `de-DE`, `de-CH`, `de-AT`, `en-US`, `en-GB`, `fr-FR`, `fr-CH`, `it-IT`, `it-CH`, `pt-PT`, `pt-BR` |
| Chinese, Serbian | `zh-Hans`, `zh-Hant`, `sr-Latn`, `sr-Cyrl` |
| Swiss German | `gsw-u-sd-chzh` (Zurich), `gsw-u-sd-chbe` (Bern) |
| All others, without region | `bg`, `cs`, `da`, `el`, `es`, `fi`, `hr`, `hu`, `id`, `ja`, `ko`, `nb`, `nl`, `pl`, `rm`, `ro`, `ru`, `sk`, `sl`, `sq`, `sv`, `th`, `tr`, `vi` |

**Updating from an older version:** `php craft up` converts the Supertext languages saved by older versions (which could hold other spellings) to the list's: `de_ch` → `de-CH`, `de` → `de-DE`, `es-ES` → `es`. A value that is no Supertext language (e.g. `xx-YY`) is removed, logged as a warning, and the site shows its select again (with the suggestion or *— choose —*).

![The Languages table: per site the language, its Supertext language chosen from Supertext's list and the form of address](images/07-settings-languages.png)

## Translation review

With **Translation review**, people check the translations on the website itself and correct them there: customers or Supertext linguists open the original and the translated page side by side in Chrome with the *Supertext Localization Review* extension and fix texts in a side panel. Their corrections come back into Craft.

Turn it on per language for the site that is translated **into** (*Settings → Plugins → Supertext Translation → Languages*, switch **Translation review** on in that site's row, e.g. *Deutsch* → **Save**). Switch it off to turn it off again; nothing else changes.

- Translations into that site then go through Supertext's review service instead of directly to Supertext. It answers exactly like Supertext and passes everything on with your API key, so billing, languages, form of address and error messages stay the same. Other sites keep going directly to Supertext.
- The review service keeps every translation of your account. A text it has translated before gets the same translation again (without a new Supertext call), and once a reviewer has corrected it, the corrected text.
- **Corrections arrive with the next translation:** after a review, translate the entries into that site again (*Translate with Supertext*, with *Overwrite existing translations*) to write the corrections into Craft. As always, overwriting replaces manual changes in the translated fields (the previous version stays in the revisions).
- Reviewers get a review link for your site from Supertext; nothing to set up in Craft.
- The review service works with keys of the **live** Supertext API. With *Supertext API* set to *Staging* or *Testing* (or a *Custom API address*), leave review off.
- *Export for translation* and *Import translation* don't use the review service. The automatic API key check and *Test connection* still go directly to Supertext.
- **Review service address** (in the plugin settings) is Supertext's review service by default. Leave it as it is unless Supertext gives you another address; empty turns Translation review off for every site. `SUPERTEXT_REVIEW_URL` in the server's environment wins over the setting (also when empty).

## Professional translation

Besides AI translation, editors can order translations by **Supertext's professional translators** from the Supertext box (*Order professional translation*): they get a price with Supertext's delivery options, order, and the finished translation comes back by itself and is written into the site. This uses Supertext's order API with your **Supertext account**, not the AI API key, and **every order costs money** (billed to that account like an order on supertext.com).

To set it up, in *Settings → Plugins → Supertext Translation* → **Professional translation**:

1. **Account email**: the email address you sign in to supertext.com with. No Supertext account yet? [Create one at supertext.com](https://www.supertext.com/person/en/account/signin).
2. **Order API Key**: you find it in your [Supertext account settings](https://www.supertext.com/services/customer/accountsettings). It isn't the API key for AI translation.

Both default to the environment variables **`SUPERTEXT_ACCOUNT_EMAIL`** and **`SUPERTEXT_ORDER_API_KEY`** (`$SUPERTEXT_ACCOUNT_EMAIL`, `$SUPERTEXT_ORDER_API_KEY`): set those in `.env` and there's nothing to type in, and the key stays out of the project config. Professional translation is off while either is empty. **Test connection** below the fields asks Supertext whether it accepts them (its `accountcheck`; nothing is ordered or charged). Prices work without valid credentials, so test before your editors order: *Get price* refuses to show a price when Supertext says the credentials aren't accepted for orders.

3. Give the editors who may order the permission **Supertext → Translate content with Supertext → Order professional translations (paid)** (*Settings → Users → User Groups*). Without it, the section isn't shown. Ordering also needs the same view and save permissions as translating (each target site, the section).
4. **Supertext must reach your site**: when a translation is done, Supertext posts it to `https://<your primary site>/actions/supertext-translation/orders/callback` (shown on the settings page; with `omitScriptNameInUrls` off, `index.php?p=actions/…`). Requests there are only acted on when they carry a reference signed with your site's security key (`CRAFT_SECURITY_KEY`), so nobody else can write into your site; changing the security key breaks the callbacks of orders that are still open. A site that can't be reached from the internet (local development, a protected staging server) gets its translations with **Update status** on the *History* tab of the plugin's settings page.

How it works:

- *Get price* uploads the entry's texts per target site to Supertext (the same HTML file as *Export for translation*) and asks for a price; nothing is ordered yet. *Order* places one Supertext order per site.
- The translation types come from Supertext (by default **ServiceId** 46: *Translation BASIC*, *PREMIUM*, *CREATIVE*) in the editor's control panel language, cached for 12 hours. Change the ServiceId only when Supertext gives you another one.
- *Supertext API* *Staging* or *Testing* sends orders to `staging.supertext.com` or `testing.supertext.com` instead of `www.supertext.com` (for Supertext's own tests).
- The finished translation replaces the target site's texts (a new revision; with *Save translations as drafts* on, a draft). It is written once per order.
- One open order per entry and site: a site with an order on its way can't be ordered again until its translation is written.
- *Update status* (polling) marks a written order *Collected* at Supertext, as Supertext asks of integrations that poll; with the callback, Supertext does that itself.
- The plugin's settings page has four tabs: *Settings*, *Links* (see *Point links to the translated pages*) and *Images* (see *Localized images*), both for users with *Translate content with Supertext*, and **History**, which lists every order with its price, delivery, status and a link to the order on supertext.com, with **Update status**. *History* has its own address (`admin/supertext/history`), so users with *Order professional translations* open it too, without the *Settings* tab (they reach it with *Order history* in the Supertext box). Where `allowAdminChanges` is off, administrators see the settings read-only and the history as usual.

## Expert review

With **Classic API** off (the platform API, see [API key](#api-key)), editors can order an **expert review** from the Supertext box, where a Supertext expert checks and corrects the AI translation (*Order expert review*): Supertext's *Verification*, or *Optimisation* when they tick **Optimise your review** and write a briefing. It uses the same **workspace key** as AI translation; nothing else to set up. **Every review costs money**: it is charged to the workspace.

- Editors need the permission **Order professional translations (paid)** (see [Permissions](#permissions)), like for professional translations.
- The section appears only while *Classic API* is off and a key is set. *Order professional translation* is hidden then (it needs the Classic API); professional translations already ordered still come back and stay on the *History* tab. Turning *Classic API* on again hides it; reviews already ordered are still listed on the *History* tab, and are written once it is off again (or with *Update status*, which then says the platform API is needed).
- **Getting the review back:** if the site is on a public https address, the first order registers a webhook at Supertext (`…/actions/supertext-translation/reviews/webhook`): when the expert is done, Supertext calls it and the review is written into the site within seconds (through Craft's queue, so the queue must run: see [Background translation](#background-translation)). It needs nothing from you. Supertext lists the webhook in your workspace's webhooks; if you delete it there, the next order registers a new one.
- **Without the webhook** (local or intranet sites, or a call that didn't arrive), open the *History* tab and click **Update status** on the review: the plugin asks Supertext and writes a delivered review into the site. The plugin doesn't check open reviews by itself.
- One open review per entry and site. A delivered review replaces the site's texts (a new revision; with *Save translations as drafts* on, a draft), once.
- *Translation review* (the review service, Classic API only) is something else: there, your reviewers correct translations on your website.

## Which fields are translated

The plugin translates **entries, categories, global sets and assets**, and the fields that are translatable in Craft: their **Translation Method** (in the field's settings, or the field layout override) is anything but *Not translatable*. Fields that are the same in every site are left alone. Supported field types: Plain Text, CKEditor (and Redactor, with the entries nested in CKEditor), Matrix (the fields of its nested entries), Table (text columns), Link (label, title text, ARIA label) and SEOmatic's *SEO Settings* (texts written by hand), plus titles, slugs and the assets' alternative text. Asset alternative texts are translated only if the volume's *Alternative Text Translation Method* isn't *Not translatable* (new volumes start with *Not translatable*). Details in the [user guide](USER_GUIDE.md#what-is-translated).

## Permissions

Editors need, in their user group (*Settings → Users → User Groups*):

- **Supertext → Translate content with Supertext** (called *Translate entries with Supertext* before; the permission is the same)
- **Order professional translations (paid)**, nested under it, only for those who may order professional translations and expert reviews (they cost money, see [Professional translation](#professional-translation) and [Expert review](#expert-review))
- *Access the control panel*, *Edit* permission for **each site** they translate into (*Sites → Edit "Deutsch"*, …)
- The section's *View entries* and *Save entries* (and *View/Save other authors' entries* if the entries aren't theirs); for categories, global sets and assets the matching permissions of the category group (*Save categories*), global set (*Edit "Footer"*) or volume (*Save assets*, and *Save assets uploaded by other users*)

The plugin checks that the editor may view the entry (category, global set, asset) in its source site and save it in every target site before anything is sent to Supertext or exported; content they can't view is reported as not found. Sites they can't edit don't appear in the Supertext box.

**Export for translation / Import translation** (XLIFF 1.2 or HTML files, in the Supertext box) need the same permission; an import saves only into sites where the editor may save the entry, each entry and site in the file is checked. Uploads are limited to 10 MB (PHP's `upload_max_filesize` and `post_max_size` must allow that much, or larger files are refused earlier) and are only read in memory, never stored. They appear in the Supertext box only while neither an API key nor the order credentials are set: a website that translates with Supertext AI or professional translation doesn't show them. No API key is needed for files.

## Settings

All settings are in *Settings → Plugins → Supertext Translation* and stored in the project config (change them where admin changes are allowed, e.g. in development, and deploy them).

| Setting | Default | Description |
| --- | --- | --- |
| API key | `$SUPERTEXT_API_KEY` | The key or an environment variable reference. Without it the Supertext box has no *Translate* (AI translation); with neither it nor the order credentials, it shows *Export for translation* and *Import translation* instead. The settings page says this at the top. |
| Classic API | On | On: Supertext's classic API (API v1) with a key from supertext.com → Integrations → API. Off: Supertext's new platform API (`https://api-platform.supertext.com/v1/`) with a workspace key (`st_live_…`) from [platform.supertext.com → Settings → Integrations → API keys](https://platform.supertext.com/en/settings/integrations); it doesn't keep links and lists as reliably yet, and *Translation review* needs the Classic API. *Supertext API* picks the environment for both. `SUPERTEXT_API_V2_URL` on the server overrides the platform API's address (stand-ins only). |
| Platform API key | `$SUPERTEXT_API_KEY_V2` | The workspace key (`st_live_…`) or an environment variable reference, used while *Classic API* is off. With *Supertext API* on *Staging* or *Testing*, a reference reads the same variable with `_STAGING` / `_TESTING` first (`SUPERTEXT_API_KEY_V2_STAGING`), as those environments have their own keys. Empty or an unset variable: *API key* is used for the platform API too. |
| Supertext API | Live | *Live*, *Staging* or *Testing*, for both APIs: Classic API `https://api.supertext.com/v1/`, `https://api.staging.supertext.com/v1/`, `https://api.testing.supertext.com/v1/`; platform API `https://api-platform.supertext.com/v1/`, `https://api-platform.staging.supertext.com/v1/`, `https://api-platform.testing.supertext.com/v1/`. |
| Custom API address | – | Classic API only (shown while it is on). A different base URL (proxy, test server); may be an environment variable such as `$SUPERTEXT_API_URL`. Overrides *Supertext API*. For [Translation review](#translation-review) use the sites' switch instead. |
| Review service address | Supertext's review service | Address of the review service for sites with *Translation review* on; may be an environment variable reference. Empty turns review off for every site. `SUPERTEXT_REVIEW_URL` on the server wins. Only change it when Supertext gives you another address. Classic API only: greyed out while it is off, like the *Translation review* column. |
| Languages | the suggestion | Per site: Supertext language (a select of Supertext's list; preselected with the site's language or its default, `de` → `de-DE`; *— choose —* where there is none), form of address (only where Supertext offers it) and *Translation review* (off by default, see [Translation review](#translation-review)). `config/supertext-translation.php` → `languages` overrides it. See [Languages](#languages). |
| Save translations as drafts | Off | Off: translations are saved into the target site directly, keeping its status (live if it was live). On: entries are translated into a draft of the target site, named *Supertext: <site name>*, for editors to review and apply; the live entry stays unchanged until then. Categories, global sets and assets have no drafts and are saved directly. |
| Translate page addresses (slugs) | Only the first time | When a translation changes the target site's slug: *Only the first time* (while the site still has the source's slug; translating again keeps the site's slug, so a live page's address doesn't change), *Always* (also when overwriting a translation; old links and bookmarks to the page stop working) or *Never*. Links Supertext writes into other content follow the page either way. |
| Point links to the translated pages | On | Links to this website's own entries and categories (reference tags in CKEditor text and Link fields, and addresses of the source site's pages) point to the same page in the target site. A link to a page that isn't in the target site yet waits and is pointed to it when the page is saved there (a queue job); the *Links* tab lists all of them. Off: links stay as in the source and none are recorded. |
| Timeout | 180 | Seconds to wait for the translation of one site. |
| Account email | `$SUPERTEXT_ACCOUNT_EMAIL` | Professional translation (the section is shown only while *Classic API* is on): the email of your Supertext account, or an environment variable reference. See [Professional translation](#professional-translation). |
| Order API Key | `$SUPERTEXT_ORDER_API_KEY` | Professional translation: the Order API Key from your [Supertext account settings](https://www.supertext.com/services/customer/accountsettings), or an environment variable reference. |
| ServiceId | 46 | Professional translation: which translation types are offered (46: BASIC, PREMIUM, CREATIVE). |
| Send version information to Supertext | On | See [Version information and the API key check](#version-information-and-the-api-key-check). The environment variable `SUPERTEXT_VERSION_REPORTS=0` (or `false`, `off`, `no`) on the server turns it off regardless of the setting (`1` turns it on). |

![The Saving section of the settings: Save translations as drafts (off), Point links to the translated pages (on), Translate page addresses (slugs) set to Only the first time and the note about images in CKEditor text](images/13-settings-saving.png)

**Localized images** need no setting: when a translation is overwritten, a site's own images in CKEditor text are kept as long as the source's image in that place doesn't change. The **Images** tab of the plugin's settings page lists them and the ones to check (users with *Translate content with Supertext*).

Translated slugs follow Craft's own slug rules: set `limitAutoSlugsToAscii` in `config/general.php` to get `chocolat-suisse-expedie` instead of `chocolat-suisse-expédié`.

## Version information and the API key check

**Send version information to Supertext** is on by default. The plugin then sends the site URL and the versions of this plugin, Craft CMS and PHP to Supertext when you save the plugin settings and after an update, so Supertext support can see which version you run. A report contains exactly: the site URL (the primary site's base URL), the plugin's name and version, the Craft CMS and PHP versions, the Supertext SDK version, whether an API key is set, the result of the API key check (status, time, HTTP status, Supertext's error code) and the address of the ping endpoint below. **No content, no API key and no personal data are sent.** Reports go from the Craft server, never from the browser, at most 3 seconds each; a report that fails is not retried for an hour and never slows down or breaks a save or a translation. To turn it off, switch the setting off and save, or set `SUPERTEXT_VERSION_REPORTS=0` in the server's environment: nothing is sent at all then, and the ping endpoint answers 404.

When reports are sent:

- after every save of the plugin settings (`installed` the first time, then `settings_saved`);
- after an update of the plugin, Craft CMS or PHP, noticed on the next control panel request that uses the plugin (the settings page, the Supertext box, a translation, a queue job or console command), after the response has been sent;
- when the result of the API key check changes (e.g. Supertext rejects the key during a translation);
- by `php craft supertext-translation/translate/check`.

**Send configuration to Supertext** (button below the setting) sends, only when you click it, the plugins installed on this site (name, version, enabled or not; no settings, no licence keys) and every site's language with the Supertext language the plugin translates it into (e.g. `de-CH` → `de-CH`, empty when a site has none), so Supertext support can spot conflicts and sites that can't be translated yet. Nothing else is sent; the report carries the site URL like every other. It sends right away, also shortly after a failed report, but only while *Send version information to Supertext* is on; otherwise the page asks you to turn it on. Administrators only.

**The API key check** runs whether or not version information is sent: after every save of the settings, on **Test connection**, on the next request after the key in the environment changed (the plugin compares a fingerprint of the key kept in its table, never the key itself), and when Supertext rejects the key during a translation. It's Supertext's cost-free `features` call. The settings page shows the latest result with its time.

**The ping endpoint** `GET <site URL>/actions/supertext-translation/ping?challenge=…` (`index.php?p=actions/supertext-translation/ping` without `omitScriptNameInUrls`) is public (no login, no session, no CSRF token) and answers only `{"ok":true,"plugin":"craftcms-supertext-translation","challenge":"…"}` with `Cache-Control: no-store`, so Supertext can see that the site is reachable from the internet. It returns nothing else: no versions, no settings, no data. Exclude it from static page caches (most exclude action requests anyway). The settings page shows its address while reports are on.

The plugin keeps this state (what was reported last, the latest key check, the key's fingerprint) in its table `supertext_state`.

## Interface languages

The plugin's box, settings, permission and messages are available in English, German, French and Italian. They follow each user's control panel language: *My Account → Preferences → Language* (or the system default in `config/general.php`, `defaultCpLanguage`). Other languages show the English texts.

## Background translation

The index action *Translate with Supertext* (entries, categories, assets; a dialog chooses the target sites and whether to overwrite, or orders expert reviews for all selected items) translates in Craft's queue, and Supertext's webhook writes delivered expert reviews through it. Craft runs the queue automatically on control panel requests; on busy or headless setups run a queue worker (`php craft queue/listen`) or a cron job (`php craft queue/run`).

## Troubleshooting

| Symptom | Cause and fix |
| --- | --- |
| No *Order professional translation* in the Supertext box | The user group lacks *Order professional translations (paid)* (nested under *Translate content with Supertext*). |
| *Professional translations are not set up yet* | *Account email* or *Order API Key* is empty, or its environment variable (`SUPERTEXT_ACCOUNT_EMAIL`, `SUPERTEXT_ORDER_API_KEY`) isn't set on this server. |
| *Supertext doesn’t accept the account email and the Order API Key for orders* (Test connection or *Get price*) | Supertext's account check says no: wrong email or key, a key of another environment, or an account that can't order. Copy the Order API Key again from the [Supertext account settings](https://www.supertext.com/services/customer/accountsettings). |
| *Supertext rejected the account email or the Order API Key* | Wrong email or key, or a key of another environment. Copy the Order API Key again from the [Supertext account settings](https://www.supertext.com/services/customer/accountsettings). |
| *Supertext refused the order* (with Supertext's reason in brackets) | Supertext accepted the credentials (types and prices work) but not the order itself (HTTP 403), e.g. because the account may not place orders through the API. The reason in brackets comes from Supertext; contact Supertext with it. Nothing was ordered. |
| An order is done at Supertext but the translation isn't in the site | Supertext couldn't reach the callback address (site not public, firewall, basic auth in front of the site) or the security key changed since the order. Click **Update status** on the *History* tab of the plugin's settings page; an error there is shown below the status. |
| No Supertext box on the edit page | Craft has only one site, the entry (category, global set, asset) exists in only one site, or the user lacks the *Translate content with Supertext* permission. The box is in the sidebar; on global sets it's below the fields. |
| *Supertext is not set up yet* (above *Export for translation*) | Neither the API key nor the order credentials are set, or their environment variables aren't set on this server. |
| No *Translate* in the Supertext box | No API key (see above). No *Order professional translation*: the account email or Order API Key is missing, or the user lacks *Order professional translations*. No *Export for translation*: an API key or the order credentials are set. |
| *Authentication failed. Please check the Supertext API key.* | Wrong or revoked key, or a key for another environment (*Live* vs *Staging*). Use *Test connection*. |
| *Supertext rejected the API key* (API key check) | The key is wrong or revoked. Check that the whole key is in `SUPERTEXT_API_KEY`, or generate a new one at [supertext.com → Integrations → API](https://www.supertext.com/en/integrations/api) (Admin role required); with *Classic API* off, check `SUPERTEXT_API_KEY_V2` or generate a workspace key at [platform.supertext.com → Settings → Integrations → API keys](https://platform.supertext.com/en/settings/integrations). No Supertext account yet? [Create one](https://www.supertext.com/person/en/account/signin). Then *Test connection*. |
| *The API key couldn't be checked because Supertext can't be reached* | The Craft server can't reach `api.supertext.com` (firewall, proxy, DNS). Translations need the same connection. |
| *The language … has no Supertext language yet* / *Not mapped* in the Languages table | The site's language is no Supertext code and has no default (e.g. `en-IE`, `de-LI`, `gsw`). Choose its *Supertext language* under *Settings → Plugins → Supertext Translation → Languages* (see [Languages](#languages)). |
| *Supertext offers no formal or informal tone for this language* | *Form of address* is *Formal* or *Informal* for a language without that choice (English, Swiss German, Romansh, Albanian, Serbian), saved by an older version or set in `config/supertext-translation.php`. Save the settings page once (it resets the hidden choice to *Default*) or fix the config file. |
| *Authentication failed* only for sites with *Translation review* | The review service only works with keys of the live Supertext API: with *Staging*/*Testing* (or a *Custom API address*) leave review off. |
| Reviewers' corrections don't show up in Craft | They arrive with the next translation: translate the entries into that site again with *Overwrite existing translations*. Check that the site's *Translation review* is on and *Review service address* isn't empty. |
| *You are not allowed to edit this content in this site.* | The editor lacks *Edit* permission for that site or the section's (category group's, global set's, volume's) save permissions. |
| *This content is not available in this site.* | The entry (asset, category) isn't saved to that site. Enable the site in its *Status* panel (or *Sites* for assets) or change the section's (volume's, category group's) propagation. |
| An asset's alternative text isn't translated | The volume's *Alternative Text Translation Method* is *Not translatable* (Craft's default for new volumes). Change it under *Settings → Assets → Volumes*. |
| Entries in a CKEditor field: entries of the translated site were deleted | When a CKEditor field is translated per site, each site has its own nested entries. On translation, the target site's entries are reused in the same order (same entry type); ones it no longer uses are soft-deleted (Craft removes them for good after its *Soft-deleted items* period, `softDeleteDuration`). |
| *Supertext does not support this language pair (en → xx-YY)* | A code from `config/supertext-translation.php` that Supertext doesn't offer, or the same language as the source. Use a code from the list; the message shows the codes that were sent. |
| *Choose the Supertext language of site … from the list* when saving | A value that isn't one of Supertext's codes was posted. Choose one from the select. |
| *Too many requests to Supertext* | The API's per-second limit was hit repeatedly although the plugin retries. Try again shortly. |
| *Your Supertext translation limit is exceeded.* | The Supertext subscription's quota is used up. |
| *Your Supertext credit is used up.* | Platform API: the Supertext account's credit is used up; top it up at supertext.com. |
| *Supertext refused the request.* | Platform API: Supertext didn't accept the language or the form of address; check the site's *Supertext language* and form of address. Supertext's own explanation follows in brackets. |
| *Supertext rejected the API key* after turning *Classic API* off or on | The two APIs use different keys: a workspace key (`st_live_…`, from [platform.supertext.com → Settings → Integrations → API keys](https://platform.supertext.com/en/settings/integrations)) for the platform API (*Platform API key*, `SUPERTEXT_API_KEY_V2`), a key from supertext.com → Integrations → API for the Classic API (*API key*, `SUPERTEXT_API_KEY`). Check that the variable for the API you switched on is set on the server. |
| *Timed out waiting for the Supertext translation* | Very long content. Raise *Timeout* (and PHP's `max_execution_time`). |
| *The file is too large (at most 10 MB)* for a smaller file | PHP's `upload_max_filesize` or `post_max_size` is lower than the file; raise them. |
| *This file belongs to another system* / *This file wasn't exported by the Supertext plugin* | The file comes from another Supertext plugin, or the translation tool removed the file's header (HTML: the `supertext:` meta tags; XLIFF: the `<file>` attributes). Export again and keep them. |
| No *Open draft* link, the live entry was changed | *Save translations as drafts* is off, or the content is a category, global set or asset (no drafts in Craft). |
| A link still points to the source site's page | *Point links to the translated pages* is off, the page isn't in the target site yet (the *Links* tab shows it as *waiting*; it is pointed when the page is saved in that site, or with **Update links now**), it was kept on the source site's page on the *Links* tab, or the address isn't one of the source site's pages (another site, a redirect, a page Craft doesn't route). Waiting links are pointed by a queue job: check that the queue runs. |
| The *Images* tab is missing | The user lacks the permission *Translate content with Supertext*. (Before 1.5, this list was *Utilities → Supertext images*.) |
| A localized image was replaced by the source's | The source's image in that place was replaced (the site gets the new one, marked *to check*), or images were added or removed in that site only. Put the site's image back and click *Mark as checked*. |
| A translated page kept its old (or the source's) address | *Translate page addresses (slugs)* is *Only the first time* and the site already had its own slug, or it is *Never*. Change the slug by hand or choose *Always*. A one-word slug is never translated. |
| A field isn't translated | Its Translation Method is *Not translatable*, or its type isn't supported (see above). |
| Bulk translations don't run | The queue isn't running (see *Background translation*). Failed jobs show the reason in *Utilities → Queue Manager*. |

Errors are also written to Craft's log (`storage/logs/`). More technical details are in the [developer guide](DEVELOPER.md).
