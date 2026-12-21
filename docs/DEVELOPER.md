# Developer guide — Supertext Translation for Craft CMS

How the plugin is built, how to work on it, and how it is released and deployed.

## Architecture

A Craft 5 plugin (`supertext/craft-supertext-translation`, handle `supertext-translation`, namespace `supertext\crafttranslation`).

```
Edit page of an entry, category, asset (sidebar) or global set (below the fields):
"Translate with Supertext" box                                       web/assets/translate/dist/translate.js
   │ GET  actions/supertext-translation/translate/info?elementId=&siteId=
   │ POST actions/supertext-translation/translate/entry  { elementId, sourceSiteId, targetSiteIds[], overwrite }
   ▼
controllers/TranslateController ── requires the plugin permission, the editor's own user
   ▼
services/Translator::translate()
   │ collectUnits(): title, slug, alt, Plain Text / CKEditor / Redactor / Table / Link / SEOmatic fields,
   │   entries nested in Matrix and CKEditor fields (recursive)
   │ per target site: skip if it has its own text (unless overwrite), check canSave()
   ▼
api/SupertextClient::translateSegments()   the bundled Supertext SDK: one <div data-st-id="N"> per value,
   │   documents below 900k characters, POST file → poll status → GET translation → DELETE
   │   (HTTP through Craft::createGuzzleClient via api/CallableTransport)
   ▼
apply(): links (helpers/Links) and images (helpers/Images) in the translated HTML, set the values on
         the element (and nested entries) in the target site, or a draft of it (saveAsDrafts), save nested
         entries, then the element (entries: revision "Translated with Supertext from …"); remember() in
         supertext_translations, image records in supertext_images
```

| Path | Responsibility |
| --- | --- |
| `src/Plugin.php` | Registers the permission `supertext-translation:translate`, the index action (entries, categories, assets), the sidebar box (`Element::EVENT_DEFINE_SIDEBAR_HTML` on `Entry`, `Category`, `Asset`; the template hook `cp.globals.edit.content` for global sets, whose edit page has no sidebar), settings page, console controllers |
| `src/icon.svg` | The plugin icon Craft shows under *Settings → Plugins* and in the plugin store listing: the Supertext logo (dark green S) |
| `src/api/` | Wrapper around the Supertext SDK (`SupertextClient`, `CallableTransport`), language codes (`Languages`), Commando Center glue (`Reporting`, `ReportTransport`), exception. No Craft dependencies (HTTP through a transport callable), unit-tested on their own |
| `lib/supertext-sdk/` | Bundled copy of the Supertext PHP SDK, namespace `supertext\crafttranslation\sdk` (see *Supertext SDK*) |
| `lib/supertext-plugin-health/` | Bundled copy of Supertext Plugin Health (PHP), namespace `supertext\crafttranslation\pluginhealth` (see *Supertext Plugin Health*) |
| `src/services/Translator.php` | Element types (`ELEMENT_TYPES`), field rules, "already translated" check, translation, saving, the target site's entries for entries nested in CKEditor |
| `src/helpers/FieldValues.php` | Texts inside a field: Table cells, Link texts, SEOmatic texts, CKEditor chunks (other plugins' values only through their public API) |
| `src/controllers/TranslateController.php` | Control panel actions `info`, `entry`, `test-connection` (admins: the API key check) |
| `src/controllers/FilesController.php`, `src/api/FileExchange.php` | Export for translation / Import translation (XLIFF 1.2 and HTML files, see *Translation files*) |
| `src/controllers/PingController.php` | Public `actions/supertext-translation/ping` for the Commando Center |
| `src/services/Reporting.php` | Commando Center on Craft: site URL, versions, when the reporter runs, its state in the table `supertext_state` |
| `src/elements/actions/TranslateWithSupertext.php`, `src/jobs/TranslateEntryJob.php` | Bulk translation: `getTriggerHtml()` loads `TranslateAsset` and opens `window.SupertextBulk` (in `translate.js`). Supertext AI: submitted as the action settings `targetSiteIds` and `overwrite` (`elementIndex.submitAction()`), one `TranslateEntryJob` per item, into the chosen sites it exists in. Expert review: one combined order per target site (see *Expert review* → *Combined orders*), `reviews/quote-batch` and, after the confirmation, `reviews/place`; at most 50 items |
| `src/console/controllers/TranslateController.php` | `php craft supertext-translation/translate <elementId> [--from=en] [--to=de,fr] [--overwrite]` (an entry, category, global set or asset), `php craft supertext-translation/translate/check` |
| `src/models/Settings.php`, `src/templates/_settings.twig` | Settings (project config; API key as `$SUPERTEXT_API_KEY`; per site Supertext language, form of address and *Translation review* in `languages`) |
| `src/records/TranslationRecord.php`, `src/migrations/` | Table `supertext_translations` (last Supertext translation per entry and site) and `supertext_state` (`m261014_000000_supertext_state`: the reporter's state) |
| `src/translations/{de,fr,it}/supertext-translation.php` | German, French and Italian strings (keys are the English source strings) |
| `src/helpers/LinkStatuses.php`, `src/services/LinkIndex.php`, `src/records/LinkRecord.php`, `src/jobs/RelinkJob.php` | Links of translations to the site's own pages (table `supertext_links`, one row per translation, site and linked element: `translated`, `waiting`, `kept`); `Element::EVENT_AFTER_SAVE` of entries and categories queues a `RelinkJob` for translations waiting for that element in that site; `Translator::relink()` |
| `src/controllers/LinksController.php`, `src/templates/_links.twig` | *Links* tab, CP route `supertext/links[?status=&page=]` (permission *Translate content with Supertext*), *Keep the source site's page* / *Wait for the page in this site* (`links/keep`), *Update links now* (`links/update`) |
| `src/helpers/Links.php` | Links to the source site's entries and categories → the target site (reference tags `{entry:12@1:url||…}` → `@2` with the target's URL as fallback; addresses of the source site's pages → such a tag, query and anchor kept). No Craft classes: the lookups are callables, `Translator::localizeLinks()` passes them |
| `src/helpers/Images.php` | Localized images in translated HTML: per slot (the n-th `<img>` of a field) the record of the source's and the site's image, `merge()` on overwrite (see *Images*). No Craft classes |
| `src/records/ImageRecord.php`, `src/migrations/m261128_000000_images.php` | Table `supertext_images`: per canonical element, site and field the JSON list of image records |
| `src/templates/_images.twig`, `src/controllers/ImagesController.php` | The *Images* tab of the settings page (`admin/supertext/images`, filter, 50 per page) and *Mark as checked* (`images/checked`), permission *Translate content with Supertext* |
| `src/api/OrderClient.php`, `src/api/OrderCallback.php` | Professional translation: Supertext's order API (Basic auth with account email and Order API Key) and the signed ReferenceData, callback body and file restore (see *Professional translation (orders)*). No Craft dependencies |
| `src/services/Orders.php`, `src/controllers/OrdersController.php` | Types, quote, order, callback, status, write-back; actions `orders/info`, `orders/quote`, `orders/place`, `orders/refresh` (permission `supertext-translation:order`) and the public `orders/callback` |
| `src/records/OrderRecord.php`, `src/migrations/m261130_000000_orders.php` | Table `supertext_orders`: one row per order (element, sites, type, delivery, price, status, the uploaded file, write-back) |
| `src/templates/_plugin-settings.twig`, `Plugin::getSettingsResponse()` / `settingsTabs()` | Craft's plugin settings page with the tabs *Settings* (admins) and *History* (also read-only where `allowAdminChanges` is off: `hasReadOnlyCpSettings`) |
| `OrdersController::actionHistory()`, `src/templates/_history.twig` | *History* tab, CP route `supertext/history[?elementId=]` (permission *Order professional translations*), with *Update status*; the box's `orders/info` only returns which sites have an open order and `historyUrl` |
| `src/helpers/Messages.php` | Shows a `SupertextException` from the API client in the user's language (by its `reason`), falling back to the client's English message |

### Field rules

`Translator::collectUnits()` and `kindOf()`, for the element types in `Translator::ELEMENT_TYPES` (entries, categories, global sets, assets; `elementInSite()` loads them by id):

- **Title**: if the element type has titles and `getIsTitleTranslatable()` (entries: also a title field). Asset titles only when they contain a space (file names like `IMG_1234` aren't translated).
- **Slug** (top-level entries and categories only): if `getIsSlugTranslatable()` and it looks like words joined by hyphens; sent as words (`a-b-c` → `a b c`), turned back into a slug with `ElementHelper::generateSlug()` in the target site's language (so `limitAutoSlugsToAscii` applies). Whether a target gets it is the setting `translateSlugs` (`helpers/Slugs`): `new` (default) only while the target's slug is the source's (or empty), `always`, `never`; `Translator::unitsFor()` drops the slug unit per site before sending, and before writing an imported file.
- **Alternative text** (assets): if the volume's `altTranslationMethod` isn't *none*.
- **Plain Text** → escaped text, line breaks as `<br>`. **CKEditor / Redactor** (`craft\ckeditor\Field`, `craft\redactor\Field`) → HTML as is (raw content, so reference tags stay).
- **Table** → one unit per cell of a `singleline`, `multiline` or `heading` column, path `table:<row>:<column id>`. Written back on the target's rows if it has as many as the source, else on the source's rows (other cells come along).
- **Link** (Craft 5.3+) → the custom label, `title` and `ariaLabel`, paths `link:label` …. Written back on the target's link (its URL or element stays), else the source's.
- **SEOmatic** (`nystudio107\seomatic\fields\SeoSettings`) → the `metaGlobalVars` texts in `FieldValues::SEO_TEXTS` whose `<name>Source` is `fromCustom` (or not set) and that contain no `{` (templates such as `{{ seomatic.helper… }}` stay), paths `seo:seoTitle` …. Written back on the target's settings, with the source's `<name>Source`.
- Only fields where `$field->getIsTranslatable($element)` is true.
- **Matrix** → recursively the nested entries' titles and fields (up to 5 levels). The nested entry with the same ID in the target site gets the translation, so this needs Matrix propagation that keeps nested entries in all sites (the default).
- **CKEditor with nested entries** (`<craft-entry data-entry-id="…">`): the field's chunks (`FieldValues::chunks()`): the HTML between the entries as units with path `chunk:<index>`, and the nested entries' own units (recursive). If the field isn't translatable, the nested entries are shared by all sites and found by ID like Matrix entries. If it is (CKEditor's nested entries then belong to one site each, `PropagationMethod::None`), the units carry a `via` (owner, field, position): `Translator::nestedMap()` takes the target site's entry at the same position when it has the same entry type, else copies the source's (`Elements::duplicateElement()` with the target's site and owner, like Craft's *copy from site*), the field's HTML is rebuilt around them, and the target's entries no longer used are soft-deleted after the save.
- Empty values are skipped; an empty translation never overwrites.

Each value is one `data-st-id` element, so a whole rich-text field (all its paragraphs, bold words and links) is translated in context; in a CKEditor field with nested entries, each stretch of HTML between two entries is one element.

**"Already translated"**: a target site has its own text when any collected value (except the slug) differs from the source site's value. Without *overwrite* such sites are skipped. In Craft a site's version starts as a copy of the source, so "same as the source" means "not translated yet".

**Saving**: values are set on the target site's elements and saved with `Elements::saveElement()` (nested entries first, deepest first). Saving an entry creates a revision with notes (categories, global sets and assets have no revisions); the site's enabled status is not changed.

**Links** (`translateLinks`, on by default): in CKEditor HTML and a Link field's value, `Links::localize()` rewrites reference tags of the source site (`{entry:ID@SOURCE…}`, `{category:…}`) to the target site and replaces their fallback URL with the target's; `href`s that `Elements::getElementByUri()` resolves in the source site (by the site's base URL; the home page is `__home__`) become `{entry:ID@TARGET:url||URL}` plus the original query and anchor. CKEditor values are read with `getRawContent()` (`FieldValues::html()`), so reference tags reach Supertext as they are stored and aren't resolved to URLs.

*Reference tags* are Craft's way of storing a link to an element: `{entry:12@1:url||https://example.com/en/about}` means "the URL of entry 12 in site 1", with the address at the time of saving as fallback. Craft replaces the tag with the element's current URL when the page is rendered (`Elements::parseRefs()`), so the link follows when the page's slug changes. A tag without a site (`{entry:12:url}`) resolves in the site being rendered. The plugin rewrites `@SOURCE` to `@TARGET` only when the element exists in the target site (`Entry::find()->siteId(TARGET)->status(null)`); otherwise the tag stays and the link **waits**.

**Links tab and waiting links** (`LinkIndex`): `Links::localize()` reports every link to an own page through `$seen` (`type, id, pointed`). After each translation (`Translator::apply()`, also file imports and professional orders) `Translator::relink()` walks the written element (the canonical entry in the site, or the new draft with *Save translations as drafts*) and its nested entries, localizes the translatable HTML and Link fields again (idempotent: tags of the target site are only reported) and `LinkIndex::record()` replaces the translation's rows; *kept* links get `null` from the lookup, so they stay on the source. When an entry or category is saved in a site (`EVENT_AFTER_SAVE`, also propagation; drafts and revisions skipped), the rows waiting for it there queue a `RelinkJob` per translation, which runs `relink()` over the canonical element in that site and its saved drafts and saves what changed (revision note *Links pointed to the translated pages by Supertext*). Only translatable fields are changed: a field shared by all sites would change the source site too. Never fails the save that triggered it. *Update links now* queues every translation with waiting links.

**Images**: on every write of a CKEditor/Redactor value (and each CKEditor chunk) `Images::merge()` compares the translation's `<img>`s with the target's current HTML and the last record (`supertext_images`). Same source image as last time and the site has another one → the site's tag is kept with the new `alt` (`own`); the source's image replaced → the new one, `check` (`originalChanged`); no record yet and the site differs → the site's kept, `check` (`noRecord`); a different number of images → the source's, changes `check` (`layoutChanged`). Images are compared without the reference tag's fallback URL. *Mark as checked* reads the site's image now (the draft's if there is one) and sets the slot to `own` or `same`. The result of `translate()` carries `imagesToCheck` per site.

**Drafts** (`saveAsDrafts`, off by default, entries only): `startDraft()` creates a draft of the target site (`Drafts::createDraft()`, name *Supertext: <site name>*, the editor as creator), and values are set on it instead of the canonical entry. Nested entries in Craft 5 drafts are shared with the canonical entry until they change, so saving them directly would change the live entry: Matrix values are set on the draft as serialized data (`entries` + `sortOrder`), which makes Craft create draft-owned copies, and CKEditor nested entries are duplicated with the draft as owner (`nestedMap()`). Displaced nested entries aren't deleted (applying the draft does that), and no revision notes are written. `applyDraft` merges everything; the result carries `draftUrl` (the box's *Open draft*).

**The box and the edit form**: the box sits inside Craft's edit form, so its inputs get `form="supertext-no-form"`; otherwise Craft counts them as changes and autosaves a provisional draft.

## Translation files

*Export for translation* and *Import translation* in the Supertext box, shown only while neither the API key nor the order credentials are set (`translate.js`: `ai` = `info.configured`, `orders` = `info.ordersConfigured` and the order permission, `files` = neither; the actions themselves stay available) (SDK 0.5.0, `supertext\crafttranslation\sdk\Files\TranslationFiles`; SDK integration guide → *Translation files: XLIFF and HTML*). Nothing calls the API.

```
translate.js (Export / Import sections of the box)
   │ POST actions/supertext-translation/files/export  { elementId, siteId, targetSiteIds[], format }  → file (attachment)
   │ POST actions/supertext-translation/files/import  multipart { file, includeChanged, overwrite } → { results }
   ▼
controllers/FilesController ── plugin permission; uploads > 10 MB refused before reading, read in memory only
   ▼
services/Translator::exportFile() / importFile() ── Craft side: elements, sites, permissions, write-back
   ▼
api/FileExchange ── no Craft classes (tests/unit/FileExchangeTest.php): reference, jobs, import statuses
```

- **Job:** one element from its source site into one target site. `plugin` = `CraftCms-Supertext-Translation`; `reference` = `<type>:<element id>:site-<source site id>:site-<target site id>` with type `entry`, `category`, `global` or `asset`, e.g. `entry:5:site-1:site-3` (`FileExchange::reference()` / `parseReference()`; element ids are unique across types, so the type is informative; files exported before only have `entry:`); `sourceLanguage`/`targetLanguage` = `Settings::sourceCode()`/`targetCodeOrNull()` (the site's Supertext language, exact match, default), else the site language with `_` → `-` (an unmapped site doesn't block an export).
- **Segments:** exactly the API translation's units (`collectUnits()`), via `Translator::fileSegments()`, keyed `<element id>.<title|slug|alt|field handle>`, plus `.<path>` for texts inside a field (`.table:0:col1`, `.link:label`, `.seo:seoTitle`, `.chunk:2`); nested entries have their own element id; slugs as words, HTML only for rich-text fields and CKEditor chunks.
- **Export:** XLIFF: one job per selected site, `craft-<element id>-<site handle>.xlf` (`craft-<element id>.xlf` for several sites), `application/x-xliff+xml`; HTML: exactly one site, `craft-<element id>-<site handle>.html`, `text/html; charset=utf-8`; as attachment (`Response::sendContentAsFile()`), fetched by the box and saved through a blob link. Nothing to translate → *Nothing to translate.*, no file.
- **Import:** `FileExchange::read()` (errors `invalid_file`, `missing_metadata`, `too_large`), then per job `FileExchange::import()`: `plugin` must be this plugin (`other_system`), the reference must parse (`not_found`); `Translator` loads the element in the source site (`not_found`), the target site and the element in it (`no_language`), checks the permission and `canSave()` (`forbidden`) and the overwrite rule of API translations (`already_translated` when the site has its own text and *Overwrite existing translations* is off), and collects the current units. `importTranslations()` compares them: `ok` is written, `source_changed` only with *Also import texts whose source changed since the export*, `untranslated`/`invalid_markup`/`missing` never. Messages: `Messages::fileError()`.
- **Write-back:** the imported texts are mapped back to the units' indexes and go through `apply()` (nested entries first, entries' revision note *Translated with Supertext from …*, slug regenerated, empty texts never written) and `remember()`, as for API translations. Units without an imported text keep their value in the target site.

## Supertext API protocol

Two APIs, chosen by the setting **Classic API** (`Settings::$classicApi`, on by default, so nothing changes for existing installations; Craft fills a missing project config value with the default):

- **Classic API** (API v1), described below.
- **Platform API** (API v2, *Classic API* off): `https://api-platform.supertext.com/v1/`, `api-platform.staging…`, `api-platform.testing…` by the *Supertext API* setting (`Settings::getBaseUrlV2()`, `SupertextClient::baseUrlV2For()`; `SUPERTEXT_API_V2_URL` overrides it for stand-ins), workspace keys sent as `Authorization: Bearer st_live_…` (`Settings::getApiKey()` returns *Platform API key*, `$SUPERTEXT_API_KEY_V2`, while *Classic API* is off and it is set, else *API key*), through the SDK's `sdk\V2\Client`. `SupertextClient::translateSegments()` then calls `translateTexts()`: `POST translate/ai/text` requests of up to 10,000 characters (HTML segments with `tag_handling: html`, each still translated on its own), a single longer segment through the file endpoint as an HTML document; blank segments are left out as with the Classic API. The key check is `GET account` (`Reporting::keyChecker()` with the v2 fingerprint). Its errors are Supertext's problem answers: `insufficient_credit` and `invalid_request` have their own reasons (`SupertextClient::REASONS_V2`, `Messages::of()`), the rest map to the same reasons as API v1. `forReview()` always returns the direct client, because the review service speaks API v1 only.

The Classic API is the default because the live platform API doesn't keep links and lists reliably yet (November 2026: a linked phrase dropped with its link left on another word, a link doubled where a phrase is split, a `<li>` nested in a link; `scripts/compare-links.mjs` in the SDK repository compares both APIs weekly).

The Classic API, shared with the WordPress plugin and every other Supertext CMS plugin:

1. `POST {base}translate/ai/file`: multipart with `file` (part `Content-Type` exactly `text/html`, no charset, or the API answers 415), `target_lang` (a Supertext target code, e.g. `de-CH` or `es`), optional `source_lang` (bare language, e.g. `en`); see *Language codes*, optional `politeness` (`more`/`less`). Returns `{file_id}`.
2. `GET …/{file_id}/status` until `done` (`error`, `limit_exceeded`, `deleted` are terminal).
3. `GET …/{file_id}/translation` returns the translated HTML.
4. `DELETE …/{file_id}` (files also expire after 24 h).

Auth header: `Authorization: Supertext-Auth-Key <key>`. The header name must be `Authorization` (`Authentication` gets 403). Supertext shows the key with the prefix, so the client strips a pasted `Supertext-Auth-Key ` and always sends exactly one. Base URLs: `https://api.supertext.com/v1/` (live), `https://api.staging.supertext.com/v1/`, `https://api.testing.supertext.com/v1/`. `GET features` is the cost-free key check (*Test connection*, `translate/check`).

User-Agent: `supertext-sdk-php … CraftCms-Supertext-Translation/<version>` (the plugin's version from Craft, as in the version reports).

**Translation review** (`Settings::$languages[<site handle>]['review']`, a lightswitch per site in the Languages table, off by default): `Translator::translate()` takes `SupertextClient::forReview($settings->review($handle))` for each target site, a second SDK client with the same key, timeouts, transport and User-Agent whose base URL is `Settings::getReviewUrl()` (setting `reviewUrl`, default `SupertextClient::REVIEW_URL`, the translation proxy of [Supertext Localization Review](https://github.com/Supertext/Localization-Review-Supertext-Translation); `SUPERTEXT_REVIEW_URL` on the server wins, also when empty). It is created once per client and only when needed; each document is uploaded, polled, downloaded and deleted by the client that submitted it (`translateDocument()` is one round trip). The proxy speaks the same API v1, forwards to the live Supertext API with the plugin's key, stores every segment per key and serves reviewers' corrections on the next upload, so nothing else changes in the plugin. An empty review URL (or the same URL as the API) means `forReview()` always returns the direct client. The key check (Commando Center, *Test connection*), the version reports and the translation files never use the review service. No migration: sites without `review` in the project config are off.

**Rate limit:** the API limits requests per second per key (HTTP 429). The client retries a 429 up to 4 times, waiting for `Retry-After` if sent, otherwise 1, 2, 4 and 8 seconds plus jitter. Target sites are translated one after the other.

## Professional translation (orders)

Supertext's order API, documented in [supertext/supertext-order-api-documentation](https://github.com/supertext/supertext-order-api-documentation) (README and `openapi.json`). Same flow as the WordPress plugins (`Human_Translation\Client` there), with the translation file of *Translation files* as the document, so the write-back is the import:

```
Supertext box → "Order professional translation" (web/assets/translate/dist/translate.js, permission supertext-translation:order)
   │ GET  actions/supertext-translation/orders/info?elementId=   types (cached 12 h per language) + this element's orders
   │ POST actions/supertext-translation/orders/quote  { elementId, sourceSiteId, targetSiteIds[], typeId }
   ▼   per target site: Translator::exportFile(HTML) → POST api/v1/files/files (DocumentTypeId 1)
   │   → POST api/v1/translation/quote; OrderClient::combineQuotes(): prices added, latest date, options all sites offer
   │   → Craft cache "supertext-order-quote:<token>" (2 h, user id, files, quotes); answer: token + deliveries
   │ POST actions/supertext-translation/orders/place  { token, deliveryId }   (token deleted: one order per quote)
   ▼   per site: OrderRecord (status "ordering", uid) → POST api/v1.1/translation/order
   │   { DeliveryId, OrderName, OrderTypeConfigurationId, SourceLang, TargetLanguages, Files,
   │     ReferenceData: "craft-order:<uid>:<HMAC-SHA256 with the security key>", CallbackUrl, Referrer, System…, Component… }
   ▼
Supertext → POST actions/supertext-translation/orders/callback   (anonymous, no CSRF; 403 without a valid signature)
   │ OrderCallback::read() → verify → record; Status stored; "Final" files:
   ▼ GET storage/file/{id}/{name} → OrderCallback::restoreHead() → Translator::importFile($file, includeChanged: true, overwrite: true)
     → dateWritten, imported; once per order. History tab → "Update status": GET api/v1/order/{id}, same write-back.
```

| Call | Notes |
| --- | --- |
| Auth | `Authorization: Basic base64(<account email>:<Order API Key>)`; `Accept-Language` from the user's control panel language (`de-CH,de;q=0.9`): type names, delivery options and the API's error texts come back in it |
| Base URL | `https://www.supertext.com/` (*Supertext API* *Staging*/*Testing*: `staging.`/`testing.supertext.com`); `SUPERTEXT_ORDER_URL` on the server wins (stand-ins) |
| `GET api/v1/translation/accountcheck` | The credential check (*Test connection*): JSON `true`, or `false` with HTTP 200 for wrong credentials (checked November 2026). The order types and the quote **don't** check credentials (they answer without any); only this and the order do. The quote's `AccountValid: false` makes *Get price* fail with `order_account_invalid` |
| `PUT api/v1/order/status/{id}/9` | *Collected*: after a write-back by *Update status* (polling), as the documentation asks; with the callback Supertext advances the order itself |
| `GET api/v1/util/ordertype/{ServiceId}` | `[{OrderTypeConfigurationId, OrderTypeId, Name, ShortDescription}]`; while it fails, `OrderClient::FALLBACK_TYPES` (ServiceId 46) for 5 minutes |
| `POST api/v1/files/files` | multipart `ElementId=0`, `ElementTypeId=2`, `DocumentTypeId=1`, `file`; answers a list of documents, the highest `Id` is the new one |
| `POST api/v1/translation/quote` | `{OrderTypeConfigurationId, OrderTypeId, SourceLang, TargetLanguages, Files:[{Id}]}` → `{Currency, CurrencySymbol, WordCount, Options[0].DeliveryOptions[{DeliveryId, Name, Price, DeliveryDate, IsDefaultDeliveryOption}]}` |
| `POST api/v1.1/translation/order` | answers a list of orders (`Id`, one per target language); we send one target per order |
| Callback | the order object (or a list): `Id`, `Status`, `ReferenceData`, `Files[{Id, Name, DocumentType}]`; the translation is `DocumentType: "Final"` |

Decisions:

- **The document is the HTML translation file** (`FileExchange::export` with one target): same segments and keys as an API translation and an export, so the write-back is `Translator::importFile()` (revision, nested entries, links, images, drafts) and needs no code of its own. Supertext keeps the file's head (`supertext:` metas, confirmed for the web app); if a returned file has lost it, `restoreHead()` puts its body into the head of the uploaded file (kept in `supertext_orders.document`).
- **Overwrite on write-back** (`overwrite: true`): the translation was ordered for that site. **Source changes** after the order don't hold back texts (`includeChanged: true`): the paid translation is written as delivered.
- **Once per order:** `dateWritten` set after a write-back with at least one imported text; later callbacks and *Update status* do nothing. A write-back without imported texts (errors are kept in `error`) can be retried with *Update status*.
- **One open order per element and site** (no `dateWritten`, status not `failed`/cancelled): `quote` and `place` refuse another.
- **Two clicks to order** in the box (the second shows the price); no browser dialogs.
- **Callback authentication:** ReferenceData is signed with `securityKey` (HMAC-SHA256); the callback also checks that the order id in the body is the record's. The URL is the primary site's action URL (`Orders::callbackUrl()`, like the ping).
- **Not (yet):** cancelling orders from Craft, page screenshots for translators (WordPress attaches them with VibeBoost), a Commando Center report of the order credentials check, bulk ordering from the index.

To fire a real callback for one of your orders on demand, Supertext's **Write Back Test** tool (<https://staging.supertext.com/services/tools/WriteBackTest>, needs the *API Developer* role) resends it to the order's CallbackUrl.

The stand-in (`tests/docs/stand-in.mjs`) answers the order API under `/order/` (accountcheck `true`, `AccountValid: true`) (`SUPERTEXT_ORDER_URL=http://127.0.0.1:8765/order/`): types, upload, a quote by word count, the order (completed at once, with the sample translations as the Final file) and, a second later, the callback to the order's CallbackUrl. Unit tests: `tests/unit/OrderClientTest.php`, `tests/unit/OrderCallbackTest.php`.

## Expert review (fused file)

AI translation checked and corrected by a Supertext expert: Supertext's "fused" service on the platform API (`translate/fused/file`), through the bundled SDK's `V2\Client` (`orderFusedFile`, `getFusedFileStatus`, `downloadFusedFile`, `quoteFusedFile`) wrapped by `api/SupertextClient::quoteReview/orderReview/reviewStatus/downloadReview` (reason `review_needs_platform_api` with *Classic API* on). Offered only with *Classic API* off (`Reviews::available()`), same workspace key, permission `supertext-translation:order`.

```
Supertext box → "Order expert review" (translate.js initReviews)
   │ GET  actions/supertext-translation/reviews/info?elementId=   available + this element's reviews (open per site)
   │ POST actions/supertext-translation/reviews/quote  { elementId, sourceSiteId, targetSiteIds[], optimisation, briefing }
   ▼   per target site: Translator::exportFile(HTML) → POST translate/fused/file/quote (multipart: file, source_lang,
   │   target_lang, politeness, briefing) → ReviewQuotes::combine(); Craft cache "supertext-review-quote:<token>" (1 h)
   │ POST actions/supertext-translation/reviews/place  { token }   (token deleted: one order per quote)
   ▼   per site: ReviewRecord (status ordering) → POST translate/fused/file → translationId, status in_progress, dueDate
   │   → Reviews::ensureWebhook(): registers Supertext's webhook once per site address and key (public https only)
   ▼
Supertext → POST actions/supertext-translation/reviews/webhook (signed) → CheckReviewsJob(reviewId) → Reviews::check():
   GET …/{id}/status
   ├ failed    → status failed, error (Supertext's reason)
   ├ completed → GET …/{id}/translation (HTML comes back as HTML) → OrderCallback::restoreHead()
   │             → reference checked → Translator::importFile($file, includeChanged: true, overwrite: true) → dateWritten
   └ still open → nothing (the next webhook call or *Update status*). History tab → "Update status": Reviews::check() on demand.
```

Decisions:

- **One HTML file per site, not text requests:** `translate/fused/text` takes one plain string (3,000 characters, 12,000 with a briefing, no tag handling, a minimum price per order). The HTML translation file keeps every field, the markup and the segment keys, so a page is one order and the write-back is the import, as for professional translation. Supertext returns an HTML file as HTML (a PDF as DOCX); a DOCX answer to an HTML order would be Supertext's bug.
- **Webhook, *Update status* as fallback:** after the first order, `Reviews::ensureWebhook()` registers a webhook for `translation.fused_file.completed` and `.failed` (`api\ReviewWebhook::EVENT_TYPES`, `SupertextClient::registerReviewWebhook()`) at `actions/supertext-translation/reviews/webhook`, once per site address and key: only for public https addresses (`ReviewWebhook::isPublicUrl()`: no http, localhost, private IPs, `.test`, `.local` …). Its secret is shown only once; it is stored encrypted with Craft's security key (`encryptByKey`) in `supertext_state` (row `review-webhook`, with the webhook id, the address and a hash tag of the key, never the key). A new address or key registers a new webhook (the old one is deleted if it belongs to the same key). `ReviewsController::actionWebhook()` (anonymous, no CSRF) verifies the Standard Webhooks signature with the SDK's `Webhooks::verify()` (300 s tolerance; 401 otherwise, 404 without a registration) and only queues `CheckReviewsJob` with `reviewId`: status and file are fetched from Supertext as with *Update status*, nothing from the call itself is written. Registration never fails an order.
- **No polling** (Remy's decision, December 2026): reviews take hours, the webhook covers public sites, and *Update status* on the History tab covers the rest. A `CheckReviewsJob` without `reviewId` (queued by the first version) does nothing.
- **Briefing text and price:** the price depends on whether there is a briefing, not on its text, so the box and the dialog never ask for a new price while it is typed. Ticking *Optimisation* asks for the price right away: with no briefing yet, `reviews/quote` and `reviews/quote-batch` price it with a stand-in (`Reviews::QUOTE_BRIEFING`). `reviews/place` takes the final `briefing` and `Reviews::place()` uses it instead of the quoted one (only for an Optimisation quote, never switching the service); it refuses an Optimisation order without one.
- **Service:** the box's *Optimisation* checkbox. Supertext's API has no service field: a non-blank briefing orders Optimisation, none Verification (`briefing_applied`), so an Optimisation order needs a briefing (the quote uses the stand-in until there is one) and a Verification sends none. No express delivery either: Supertext's web app offers it (`express` on its own verification orders), the public fused endpoints don't (December 2026). Supertext's `service_label` is stored for display only.
- **Prices:** `prices` has one entry, the workspace's currency; stored as `price`/`currency` per site. Due date = order time + `estimated_duration_in_seconds` from the quote.
- **Table `supertext_reviews`** (migration `m261202_000000_reviews`, schema 1.7.0), separate from `supertext_orders`: other ids (UUIDs), statuses and fields. Same rules as orders: once per review (`dateWritten`), overwrite, source changes don't hold texts back, one open review per element and site; a completed review whose write failed keeps its error and can be retried with *Update status*.
- **Not (yet):** cancelling, bulk ordering from the index, reviews in the live E2E run (paid).

Unit tests: `tests/unit/ReviewsTest.php` (the client calls with a fake transport, the combined quote).

### Combined orders (index action)

Supertext charges a minimum per order, and `translate/fused/file` takes one file and one target language, so the index action sends **one file per target site with the texts of all selected elements** (`Reviews::quoteBatch()`, `reviews/quote-batch`, at most `Reviews::MAX_BATCH_ITEMS` = 50):

- The file is `FileExchange::exportBatch()`: one HTML job with the segments of every element that can be ordered in that site. Segment keys start with the element id (`<id>.<field>…`), so they don't clash; the reference is `batch:<uuid>:site-<source>:site-<target>` (`FileExchange::batchReference()`), which *Import translation* refuses (`parseReference()` returns null).
- An element that isn't in a target site is left out of it; one that can't be ordered there (no permission, a review on its way, nothing to translate) comes back in `skipped`. The quote is cached like a single one, with `batch`; `reviews/place` sees `batch` and calls `placeBatch()`.
- One `supertext_reviews` row per element and site, sharing the order's `translationId` and the column `batch` (migration `m261203_000000_review_batches`). The price and the words are on the site's first row; the *History* tab shows *One order with N items*.
- `check()` of any row checks the order once for all its rows (`orderRows()`); a delivered file is written by `writeBackBatch()` through `Translator::importBatch()`: the file must carry the expected batch reference, and each element gets only its own segments (`FileExchange::importInto()`: the SDK's `importTranslations()` reads the keys of the given element and ignores the rest).
- Texts the import leaves out (`invalid_markup`, `missing`, `untranslated` in the import's `counts`) are counted in the row's `error` by `Reviews::leftOut()`, so a partly written page is visible on the History tab. Links and images keep Craft's reference tags (`{entry:2@1:url||…}`), which aren't URLs: the SDK (0.8.2+) accepts a URL attribute that is exactly as in the source.
- `reviews/rewrite` (*Write again* on the History tab, `Reviews::rewrite()`): clears `dateWritten` on every row of the order, then runs `check()`, which downloads the file again and writes it.
- A failed order fails all its rows; there is no partial write of a language.
- `reviews/quote` still takes `skipUnavailable` (lenient per-element quote); the plugin's UI doesn't use it.

## Supertext SDK

The protocol above, the retries, the language list, the API key check (`Client::checkApiKey()`, `Protocol::apiKeyFingerprint()`) and the `data-st-id` document come from the official Supertext PHP SDK ([Supertext/Supertext-API-SDK-Guide](https://github.com/Supertext/Supertext-API-SDK-Guide), 0.5.0): it provides the client, the key check and the translation files (`Files\TranslationFiles`, no API calls). The version reports are no longer in the SDK (since 0.3.0) but in *Supertext Plugin Health* (below). The plugin ships a copy in `lib/supertext-sdk/` with its namespace changed from `Supertext\Sdk` to `supertext\crafttranslation\sdk` (everything that talks to the API is in its `V1` sub-namespace, `supertext\crafttranslation\sdk\V1`, folder `src/V1/`; Composer autoloads it from the plugin's `composer.json`), so sites install nothing extra and another package that requires the SDK itself can't clash with it. `lib/supertext-sdk/COMMIT` names the SDK revision, `VERSION` its version.

- Never edit `lib/supertext-sdk/`. Fix the SDK in its repository, then run `scripts/vendor-sdk.sh [ref]` (default `main`; `SDK_DIR=/path/to/clone` uses a local clone) and the tests. The script copies `sdk/php/src` with its subfolders and rewrites every `Supertext\Sdk\…` namespace (`V1`, `Http` and `Files` included).
- `src/api/SupertextClient.php` keeps the plugin's interface (`translateDocument`, `translateSegments`, `validateApiKey`, transport callable) and turns every SDK error code into a `SupertextException` reason (`REASONS`); `helpers/Messages::of()` translates it. A new SDK error code needs a reason there, a `match` arm in `Messages` and its strings in `de`, `fr` and `it`.
- The demo image reports the newest released version (the first `## X.Y.Z` section of `CHANGELOG.md`) instead of `dev-main`: `demo/Dockerfile` writes it into the image's copy of `composer.json` and runs `composer update supertext/craft-supertext-translation`, so Plugin Health counts the demo as up to date. The repository's `composer.json` keeps no version (Composer takes it from the Git tag).
- The demo installs the plugin from `demo/project/composer.lock`, which records the plugin's autoload paths: after changing `autoload` in `composer.json`, run `composer update supertext/craft-supertext-translation --no-install` in `demo/project` and commit the lock (otherwise the demo can't load the SDK classes).
- PHPStan analyses `src/` only; the SDK has its own checks in its repository.
- Segments missing from Supertext's answer are left untouched in the target site (the SDK's `translateTexts()` would fail the whole entry instead).
- The live API answers an unknown language (`xx-YY`) with HTTP 404 `INVALID_LANGUAGE_PAIR`; the SDK reports it as `invalid_language_pair` with both codes, shown to editors as "Supertext does not support this language pair (en → xx-YY)".

## Language codes

Supertext accepts exactly the codes its `GET features` lists (the SDK's `Languages`, from the live API): bare sources (`en`, `de`); targets in one exact form each, regional for German, English, French, Italian and Portuguese (`de-CH`, `en-US`, `pt-BR`), with a script for Chinese and Serbian (`zh-Hans`, `sr-Latn`), a dialect for Swiss German (`gsw-u-sd-chzh`), bare for the others (`es`, `nl`, `sl`). Anything else is HTTP 404 `INVALID_LANGUAGE_PAIR`; formal/informal for a target without it (`en-US`, `rm`, `sq`, `sr-*`, `gsw-*`) is HTTP 400 `FEATURE_ERROR` (`unsupported_feature`).

`src/api/Languages.php` (the SDK's `Languages` plus the per-site setting; no Craft dependency, `tests/unit/LanguagesTest.php`) resolves a site with the SDK's `Languages::target($siteLanguage, [$siteLanguage => $code])`:

- **Target:** the site's *Supertext language* (`languages[<handle>][code]` in the settings, or in `config/supertext-translation.php`, which Craft merges over the stored settings and so wins); else the site's language if it equals a Supertext code apart from case and `_`/`-` (`de-CH`, `fr_ch` → `fr-CH`, `es`); else the SDK's default (`de` → `de-DE`, `en` → `en-US`, `fr` → `fr-FR`, `it` → `it-IT`, `pt` → `pt-PT`, `zh`/`zh-CN` → `zh-Hans`, `zh-TW` → `zh-Hant`, `sr` → `sr-Latn`, `es-ES` → `es`); else `SupertextException` with reason `unsupported_language` (the site language as `{0}`; `en-IE`, `de-LI`, `gsw`, `sr-RS` …), which the translator reports for that site without calling Supertext. `Settings::languageCode()` returns a stored code in the list's spelling (`Languages::canonical()`); a config-file code the list doesn't know is sent as it is.
- **Source:** the same setting as the SDK's mapping: the source form of the mapped code (`de-CH` → `de`) or of the site language (`en-US` → `en`), else `unsupported_language`.
- **Settings page** (`Plugin::settingsHtml()`, `_settings.twig`): per site a `forms.selectField` with `Languages::options(Craft::$app->language)` (the SDK's `targetOptions()`, names localized with PHP intl's `Locale::getDisplayName()` where it knows the code, else the SDK's English name, sorted with `Collator`, the code in brackets), preselected with the saved code, else `Languages::suggest()` (the SDK's `suggestTarget()`: exact match, else default), else *— choose —*. *Not mapped* marks sites without a target (no mapping, no match, no default). *Form of address* is shown (and posted) only where `supportsPoliteness()` of the selected target isn't false; a small script toggles it when the select changes. A site set in the config file (`Settings::configuredLanguageCode()`) gets a disabled select with a note. `Settings::validateLanguages()` refuses codes outside `Languages::targets()` and tones other than default/more/less.
- **Migration** `m261017_000000_language_codes` (schema 1.2.0, project config, once): stored codes through `Languages::migrate()` (`de_ch` → `de-CH`, `de` → `de-DE`, `es-ES` → `es`); a code that is no Supertext language is removed with a `Craft::warning`.

`SupertextClient` sends the codes it is given; the stand-in (`tests/docs/stand-in.mjs`) accepts exactly Supertext's list and answers anything else with 404 `INVALID_LANGUAGE_PAIR`, like the real API.

## Supertext Plugin Health

[Supertext Plugin Health](https://github.com/Supertext/PluginHealth-Supertext-Translation/tree/main/plugin-health) (`plugin-health/php` in the Commando Center repository) sends the version reports to the Supertext Commando Center, reports the result of the SDK's API key check and builds the ping endpoint's answer (see *Commando Center* below). It has no dependencies and doesn't need the SDK: `src/api/Reporting.php` passes it the SDK's key check (`CallableKeyChecker`) and `Supertext::SDK_VERSION`. The plugin ships a copy in `lib/supertext-plugin-health/` with its namespace changed from `Supertext\PluginHealth` to `supertext\crafttranslation\pluginhealth`, autoloaded from `composer.json` like the SDK copy (and recorded in `demo/project/composer.lock`, see above). `COMMIT` names the revision, `VERSION` its version (0.4.0: `sendExtensions()` with a `languages` function for *Send configuration to Supertext*).

- Never edit `lib/supertext-plugin-health/`. Fix it in PluginHealth-Supertext-Translation/plugin-health, then run `scripts/vendor-plugin-health.sh <tag>` (e.g. `plugin-health-v0.1.0`; default `main`; `PLUGIN_HEALTH_DIR=/path/to/clone` uses a local clone) and the tests.
- PHPStan analyses `src/` only; Plugin Health has its own checks in its repository.

## Commando Center: version reports, key check, ping

Protocol: [PluginHealth-Supertext-Translation](https://github.com/Supertext/PluginHealth-Supertext-Translation) → `docs/DEVELOPER.md` → *Report protocol*. Supertext Plugin Health's `InstallationReporter`, `reportsEnabled()` and `pingResponse()` implement it, with the SDK's `checkApiKey()` as key checker (against the configured API, through the plugin's transport); `src/api/Reporting.php` (no Craft classes) loads the state, runs one reporter action and stores the new state, never throwing; `src/services/Reporting.php` gives it what Craft knows.

- **Setting:** `Settings::$versionReports` (*Send version information to Supertext*, on by default, lightswitch on the settings page). `SUPERTEXT_VERSION_REPORTS` (`0/false/off/no`, `1/true/on/yes`) on the server wins (`reportsEnabled()`); the page says so. Off: no reports, ping 404. `SUPERTEXT_REPORT_URL` sends reports elsewhere (CI, screenshots: the stand-in's `POST /report`).
- **Report fields:** `site_url` = the primary site's base URL (else the request's host; console without one: nothing is reported, the key check still runs); plugin `craftcms-supertext-translation` with `Plugin::getVersion()` (Composer's version, i.e. the Git tag); system `Craft CMS` with `Craft::$app->getVersion()`; runtime PHP; `sdk_version` = the SDK's `Supertext::SDK_VERSION`; `callback.url` = `<site>/actions/supertext-translation/ping` (`<site>/index.php?p=actions/…` without `omitScriptNameInUrls`). HTTP goes through the plugin's Guzzle transport (`CallableTransport` for the SDK, `ReportTransport` for Plugin Health), with their timeouts (3 s per report, 10 s for the key check).
- **When:**
  - `afterSettingsSaved`: `Plugin::afterSaveSettings()`, which Craft calls from `Plugins::savePluginSettings()` (every save in the control panel, and the demo setup's). The check is shown as a notice (ok) or error flash. Applying project config on another environment doesn't call it; the next request there runs `onRequest`.
  - `onRequest`: the settings page, `translate/info` (the Supertext box), the end of every `Translator::translate()` (control panel action, queue job, console command). On web requests it runs once, after the response was sent (`Response::EVENT_AFTER_SEND`, after `fastcgi_finish_request()` where available); on console and queue right away.
  - `authenticationFailed`: a translation failed with reason `auth_failed` (HTTP 401/403); replaces `onRequest` for that request.
  - `testConnection`: *Test connection* (`translate/test-connection`, returns `{ ok, status, message, checkedAt }`).
  - `translate/check` (console): `testConnection`, then `reportCheck` if that sent nothing.
  - `sendExtensions`: *Send configuration to Supertext* on the settings page (`translate/send-configuration`, admins, returns `{ ok, message }`). `services/Reporting::sendConfiguration()` sends one `extensions` report with every installed plugin (`Plugins::getAllPluginInfo()`, installed only, `active` = enabled, `type` `plugin`) and the language mapping (`languages`: each site's `language` with `Settings::targetCodeOrNull()`, `null` when unmapped; sites with the same language are sent once). Only by hand, never with the other reports; nothing with reports off. Needs Plugin Health ≥ 0.4.
- **State:** one row (`name = 'reporter'`, Plugin Health's JSON, the same the SDK 0.2 reporter stored, so the switch sent no new `installed` report) in `supertext_state`. Load and save errors (e.g. before `craft up` created the table) are swallowed: the state is just empty then. The API key is never stored or logged; only the SDK's fingerprint is kept.
- **Ping:** `controllers/PingController` (`$allowAnonymous = true`, no CSRF, GET only) sends `pingResponse()`'s status, headers and body as they are.
- **Messages:** `helpers/Messages::keyCheck()` has the center's five texts in four languages, with the account and API key links (new tab) for `invalid` and `missing`.

## Local development

Use the demo project in `demo/project` (it requires the plugin from the repository root through a Composer path repository):

```bash
cd demo/project
composer install
# .env: CRAFT_DB_DRIVER=pgsql, CRAFT_DB_SERVER, CRAFT_DB_PORT, CRAFT_DB_DATABASE, CRAFT_DB_USER,
#       CRAFT_DB_PASSWORD, CRAFT_SECURITY_KEY, PRIMARY_SITE_URL=http://127.0.0.1:8090/, SUPERTEXT_API_KEY
php craft install/craft --email=you@example.com --username=you@example.com --password=… \
  --site-name="Supertext Craft Demo" --site-url='$PRIMARY_SITE_URL' --language=en-US
php craft plugin/install ckeditor && php craft plugin/install supertext-translation
DEMO_EDITOR_EMAIL=editor@example.com DEMO_EDITOR_PASSWORD=… php craft supertext-demo/setup
php craft serve 127.0.0.1:8090        # control panel: http://127.0.0.1:8090/admin
```

To work without a real key, run the stand-in API (`node tests/docs/stand-in.mjs`) and set `SUPERTEXT_API_URL=http://127.0.0.1:8765/v1/`. It returns real German, French and Italian for the sample article and `[de-CH] …`-prefixed text for anything else.

## Tests

```bash
composer install
vendor/bin/phpunit
```

- `tests/unit/SupertextClientTest.php`: the SDK wrapper: protocol, codes sent as given, auth header and prefix, 429 retries, error reasons (language pair and missing tone included), the key check, clean-up, segments (plain text, HTML, blank, missing) and splitting into several documents; Translation review: a review site's upload, status, download and delete go to the review URL with the same key while other sites go directly, the key check stays direct, the User-Agent carries the version, an empty review URL (or the API's own) turns it off, `REVIEW_URL` is the setting's default and `SUPERTEXT_REVIEW_URL` wins.
- `tests/unit/LanguagesTest.php`: the per-site setting wins, exact matches, the SDK's defaults (`de` → `de-DE`, `es-ES` → `es`, `zh-CN` → `zh-Hans`), nothing else guessed (`en-IE`, `de-LI`, `gsw` → `unsupported_language`), sources from the same setting, the politeness list.
- `tests/unit/ReportingTest.php`: with a fake transport and in-memory storage: `installed`/`settings_saved` after a save (fields, 3 s timeout, never the key), nothing due on a plain request, `upgraded`, a 401/403 reported once, *Test connection*, the `check` report, nothing sent with reports off or without a site URL, the one-hour back-off, broken storage, ping answers, the environment variable, *Send configuration to Supertext* (plugins and language mapping in one `extensions` report, sent even within the back-off hour, nothing with reports off).
- `tests/unit/FileExchangeTest.php`: translation files: the reference format round trip (entries, categories, global sets, assets), keys of texts inside fields, the export uses the collector's keys and one job per site (unmapped sites with their language), HTML only for one site, nothing to export, import writes `ok` texts, `source_changed` only with the option, `untranslated`/`invalid_markup`/`missing` not written, other plugins, unknown references and the loading errors (`not_found`, `no_language`, `forbidden`, `already_translated`), files over the size limit refused.
- `tests/unit/SlugsTest.php`: the three modes of *Translate page addresses (slugs)*.
- `tests/unit/LinksTest.php`: reference tags of the source site to the target (fallback URL updated), other sites and missing pages untouched, addresses of the source site's pages to reference tags with query and anchor; the `$seen` reports (pointed, waiting, already in the target site).
- `tests/unit/LinkStatusesTest.php`: a link's status from several occurrences, kept links.
- `tests/unit/ImagesTest.php`: the first record, own images kept with the translated `alt`, a replaced source image (`check`), no record (`noRecord`), changed layout, a slot still to check, fallback URLs ignored.
- `tests/unit/TranslationsTest.php`: every string passed to `Craft::t('supertext-translation', …)`, `|t('supertext-translation')` or listed in `TranslateAsset::MESSAGES` is in the German, French and Italian files (and nothing else is), with the same placeholders, tags and URLs; every `t()` in the edit-page JavaScript is in `TranslateAsset::MESSAGES`.
- `tests/demo-check.sh` (CI): the demo image on PostgreSQL with the stand-in, started twice: demo accounts created once and never duplicated, no passwords in the log, the Editors group, `translate/check`, translation of the sample article into three sites (title, ASCII slug, rich text markup, nested Matrix entries), the skip on a second run, the German front-end page; the page *About us* (text around the nested callout, table cell, link label, the German callout is an entry of its own and a translation with overwrite reuses it), the category, the global set (text and link label) and the image (title and alternative text); and the Commando Center: the public ping (200 and 400) and the `installed` and `check` reports received by the stand-in (`SUPERTEXT_REPORT_URL`), with the plugin, Craft version and callback URL and never the key.

CI (`.github/workflows/ci.yml`) on every push and pull request: **test** (PHP 8.2, 8.3, 8.4 and 8.5: lint and PHPUnit), **phpstan** (see *Code quality and security checks*) and **demo** (builds `demo/Dockerfile`, runs `tests/demo-check.sh`).

## Demo (Railway)

The public demo is a container built from `demo/Dockerfile`: PHP 8.5 with Apache, Craft CMS 5.12 Pro with CKEditor and this plugin, sites English (`en-US`, primary), Deutsch (`de-CH`), Français (`fr-CH`) and Italiano (`it-CH`), a sample article, a page with a nested entry, a table and a link, a category, a global set and an image. It runs on Railway in the `supertext-cms-demos` project, service `CraftCMS`, region EU West (Amsterdam): <https://craftcms-production-4aa0.up.railway.app/> (control panel: `/admin`). Data lives in a `craft` database on the project's PostgreSQL service.

**Deploys:** Railway builds `main` of this repository (`railway.json` points it at `demo/Dockerfile`). If a push doesn't start a deployment, check that Railway's GitHub app has access to the repository, or redeploy the service (a redeploy also picks up the latest commit).

**What's in `demo/`:**

| Path | Purpose |
| --- | --- |
| `Dockerfile` | PHP 8.5 + Apache (document root `demo/project/web`), PHP extensions, Composer install of `demo/project` |
| `docker/entrypoint.sh` | Every start: database (via `prepare-db.php`), install on the first start, `craft up` (without a backup: `backupOnUpdate` is off in the demo's `config/general.php`, the image has no `pg_dump`), plugins, `supertext-demo/setup`, Apache on `$PORT` |
| `docker/prepare-db.php` | Turns `DATABASE_URL` into `CRAFT_DB_*` for the database `CRAFT_DEMO_DB_NAME` (default `craft`) and creates it if missing |
| `project/` | The Craft project: `composer.json`/`.lock`, `config/` (Pro edition is set by the setup; ASCII slugs), front-end `templates/` with a language switcher (articles, news and pages), and `modules/supertextdemo` with the `supertext-demo/setup` console command |
| `.env.example` | The variables below |

**Demo setup** (`php craft supertext-demo/setup`, every start, only adds what is missing): Craft Pro (user groups), the four sites, fields *Summary* (Plain Text), *Body* (CKEditor with lists), *Highlights* (Matrix with *Highlight* entries: title and text), section *Articles* (all sites), the sample article; section *Pages* (addresses `pages/{slug}`, template `pages/_entry`, nested *Callout* entries rendered with `_partials/entry/callout`; demos set up before get the addresses once) with the page *About us* (*Content*: CKEditor, translated per site, with a nested *Callout* entry; *Facts*: Table with text and number columns; *Call to action*: Link with label and title text), the category group *Topics* with the category *Handmade chocolate* (title, slug, *Summary*), the global set *Footer* (*Tagline*, *Contact link*), section *News* (each entry chooses its sites, article entry type, `news/{slug}`) with *Winter collection* in the English site only, linked from *About us*, so a translation of the page shows a waiting link on the *Links* tab until the entry is added to that site; the volume *Images* (local filesystem `web/uploads`, saved to all sites, title and alternative text translated per site) with the picture *Pralines on a wooden tray* (drawn with GD, so the demo needs no image files); the plugin settings (key `$SUPERTEXT_API_KEY`, URL `$SUPERTEXT_API_URL`, formal tone for German, French and Italian; the sites' languages `en-US`, `de-CH`, `fr-CH`, `it-CH` are Supertext codes, so no Supertext language needs choosing), the user group **Editors** (also for the pages, news, categories, footer and images; added to groups created by earlier demos too) and the demo accounts.

**No volume:** Railway's volume limit for the project is reached, and the demo needs none: content and project config are in PostgreSQL (Craft writes `config/project/*.yaml` from the database on start). Uploaded files disappear with the next deploy; the setup draws the sample picture again when its file is missing.

**Service variables:**

| Variable | |
| --- | --- |
| `DATABASE_URL` | `${{Postgres.DATABASE_URL}}`; the demo database (`CRAFT_DEMO_DB_NAME`, default `craft`) is created on that server if missing |
| `CRAFT_SECURITY_KEY` | Random secret |
| `DEMO_ADMIN_EMAIL`, `DEMO_ADMIN_PASSWORD` | Administrator (the e-mail address is also the username) |
| `DEMO_EDITOR_EMAIL`, `DEMO_EDITOR_PASSWORD` | Editor for automated tests and screenshots: member of **Editors** (control panel, every site, articles and pages incl. other authors' entries, the category group, the global set, the volume, *Translate content with Supertext*). Craft has no built-in editor role, so the demo creates this group. |
| `SUPERTEXT_API_KEY` | Supertext key (the plugin setting references it) |
| `SUPERTEXT_API_KEY_V2` | Optional: platform API workspace key (`st_live_…`), used while *Classic API* is off (the plugin's *Platform API key* references it) |
| `SUPERTEXT_API_KEY_V2_STAGING` | Optional: platform API workspace key for Supertext's staging environment, read instead of `SUPERTEXT_API_KEY_V2` while *Classic API* is off and *Supertext API* is *Staging* (`Settings::getApiKeyV2()`: a `$NAME` reference reads `$NAME_STAGING` / `$NAME_TESTING` first; `SUPERTEXT_API_KEY_V2_TESTING` alike) |
| `SUPERTEXT_API_URL` | Optional, e.g. a stand-in API (to try the review service, switch on *Translation review* for a site instead) |
| `SUPERTEXT_CLASSIC_API` | Optional; `0` turns *Classic API* off in the demo's plugin settings on the first setup (the key then comes from `SUPERTEXT_API_KEY_V2`, else `SUPERTEXT_API_KEY`) |
| `SUPERTEXT_API_V2_URL` | Optional: the platform API's address (stand-ins only) |
| `SUPERTEXT_REVIEW_URL` | Optional: another review service than Supertext's (wins over *Review service address*; empty turns review off) |
| `SUPERTEXT_ACCOUNT_EMAIL`, `SUPERTEXT_ORDER_API_KEY` | Optional: the Supertext account email and Order API Key for professional translation (the plugin settings reference them). With them, *Order professional translation* gets real types and prices; ordering places a real, paid order. Only administrators can order in the demo (the **Editors** group doesn't get *Order professional translations*, so the shared editor account can't place paid orders) |
| `SUPERTEXT_ORDER_URL` | Optional: another order API (stand-ins only, e.g. `http://127.0.0.1:8765/order/`) |
| `SUPERTEXT_VERSION_REPORTS` | Optional; `0` turns the version reports to Supertext off (default on: the demo reports like any installation) |
| `PORT` | Port Apache listens on (Railway sets it) |

Railway also sets `RAILWAY_PUBLIC_DOMAIN`; the entrypoint makes `PRIMARY_SITE_URL` from it (the sites are `/`, `/de/`, `/fr/`, `/it/`).

**Demo accounts:** on every start the setup creates the `DEMO_ADMIN` and `DEMO_EDITOR` accounts if no account with that e-mail address or username exists. Existing accounts are never changed; change passwords in the control panel. Craft requires a valid e-mail address and a password of at least 6 characters; otherwise the account is skipped with a warning naming the variable and Craft's reason, and the demo still starts. Passwords are never logged.

**No installer screen:** Craft's web installer only appears on an empty database. The entrypoint installs Craft on the first start with `DEMO_ADMIN_*` as the first admin, or, if those aren't set (or Craft rejects them), with a throwaway `installer-…@example.com` admin whose random password is never stored or shown. The setup deletes that throwaway account as soon as a real active admin exists.

**Craft Pro:** the demo runs Craft Pro (user groups for the editor). Craft shows a licensing notice for Pro on a public domain without a license.

**Run it locally:**

```bash
docker build -f demo/Dockerfile -t supertext-craft-demo .
docker run --rm -p 8080:8080 \
  -e DATABASE_URL=postgresql://user:pass@host.docker.internal:5432/postgres -e CRAFT_SECURITY_KEY=dev \
  -e PRIMARY_SITE_URL=http://localhost:8080/ \
  -e DEMO_ADMIN_EMAIL=you@example.com -e DEMO_ADMIN_PASSWORD='choose-one' \
  -e SUPERTEXT_API_KEY=… supertext-craft-demo
# http://localhost:8080/admin
```

## Docs screenshots

The images in `docs/images/` are generated by `tests/docs/screenshots.mjs` (Playwright) from a freshly set-up demo (no translations yet). They show **real Supertext translations**: in CI the demo translates with the real API (secret `SUPERTEXT_API_KEY`, see *End-to-end tests*). Only without a key (forks, local runs) does the plugin talk to `tests/docs/stand-in.mjs`, which returns German, French and Italian for the demo content (`samples.json`; new demo content needs entries there). Version reports always go to the stand-in, never to the live Commando Center. Real translations can differ a little from run to run, so the weekly run commits new images now and then. Regenerate them whenever a screen they show changes:

```bash
cd tests/docs && npm install && npx playwright install chromium
npm run stand-in &   # also the Commando Center: start the demo with SUPERTEXT_REPORT_URL=http://127.0.0.1:8765/report
# a fresh demo with SUPERTEXT_API_KEY=<real key> (or, without one, SUPERTEXT_API_URL=http://127.0.0.1:8765/v1/) and DEMO_* set, served on :8090
BASE_URL=http://127.0.0.1:8090 DEMO_ADMIN_EMAIL=… DEMO_ADMIN_PASSWORD=… \
  DEMO_EDITOR_EMAIL=… DEMO_EDITOR_PASSWORD=… npm run screenshots
```

`09-german-page.png` is the German page *About us* after translating it (nested callout, table, link); `10-global-set.png` the global set *Footer* with the box below its fields; `11-german-category.png` and `12-german-image.png` the German category and image after translating them with their boxes. `13-settings-saving.png` is the settings' *Saving* section (drafts, links, slugs), `14-images-utility.png` the *Images* tab after *About us* was translated.

The script shows the live API address instead of the stand-in's on the settings page, and the public demo's address (`SITE_URL`) instead of the local one under *Sites*.

## Demo movie

`docs/images/demo.gif` (shown at the top of the README) is recorded by `tests/docs/movie.mjs` with Supertext's movie kit (`tests/docs/movie/`: Playwright screencast → ffmpeg; intro and outro cards, captions, cursor; Inter font under the SIL Open Font License in `movie/assets/fonts/`). Like the screenshots, it needs a **fresh** demo (no translations yet) pointed at the stand-in API, `ffmpeg` and, for the voice, Piper:

```bash
pip install piper-tts                       # the voice; without it (or with MOVIE_VOICE=0) the movie is silent
cd tests/docs && npm install && npx playwright install chromium
npm run stand-in &                          # http://127.0.0.1:8765/v1/
# a fresh demo with SUPERTEXT_API_URL=http://127.0.0.1:8765/v1/, SUPERTEXT_REPORT_URL=http://127.0.0.1:8765/report,
# SUPERTEXT_API_KEY=st-demo-0000-0000-0000 and DEMO_* set, served on :8090
BASE_URL=http://127.0.0.1:8090 DEMO_EDITOR_EMAIL=… DEMO_EDITOR_PASSWORD=… npm run movie
```

About 63 seconds, 1280×720, an English voice and English captions: the demo editor opens the sample article in English, keeps *Deutsch* and *Français* in the *Translate with Supertext* box (unticks *Italiano*), clicks *Translate* (the waiting time is cut) and opens the German version. Then the German page *About us* (translated off camera) shows the nested callout, the table and the link label, and the last line names categories, global sets, images and SEOmatic. The script skips Craft's autosave and "entry has been updated" checks in the recorded browser, so no draft appears. It writes the GIF (800 px, 12 fps, keep it under 3 MB) to `docs/images/demo.gif` and the MP4 to `tests/docs/movie/out/CraftCms-Supertext-Translation.mp4` (git-ignored; `MOVIE_OUT` changes the path). The MP4 is not committed; the GIF is silent. The voice model (63 MB, pinned revision, checked by SHA-256) is downloaded once into `tests/docs/movie/voice-cache/` (git-ignored, never committed); the time spent generating speech is cut from the movie. Re-record it in the same commit when the Supertext box changes.

**Install and configuration movie** (`tests/docs/movie-install.mjs`, `npm run movie:install`): the same kit, voice and look, for administrators. Same setup as above (a made-up API key: the stand-in accepts any key), but signed in as the demo **administrator**:

```bash
BASE_URL=http://127.0.0.1:8090 DEMO_ADMIN_EMAIL=… DEMO_ADMIN_PASSWORD=… npm run movie:install
```

About 91 seconds: a terminal (`kit.terminal()`) with the commands from `docs/INSTALLATION.md` (`composer config repositories.supertext vcs …`, `composer require`, the key in `.env` with the fake key `st-demo-0000-0000-0000`, `php craft plugin/install supertext-translation`; output shortened), where the key comes from (supertext.com → Integrations → API; create an account at supertext.com), then the control panel: *Settings → Plugins → Supertext Translation → Settings*, the **API key** field with the environment variable reference `$SUPERTEXT_API_KEY`, the **Languages** table (*Deutsch*: *German (Switzerland) (de-CH)*, *Translation review* left off), *Save* with the API key check's notice (*the connection to Supertext works*), and the *Translate with Supertext* box on an entry. The settings page shows the live API and the public demo's address instead of the local ones (*Custom API address*, which points the demo at the stand-in, is hidden). No GIF; the MP4 goes to `tests/docs/movie/out/CraftCms-Supertext-Translation-install.mp4` (git-ignored, not committed; `MOVIE_OUT` changes the path). Re-record it when the installation steps, the settings page or the key check change.

Voice: Piper voice “alba” (en_GB), trained on a dataset from the University of Edinburgh's Centre for Speech Technology Research, CC BY 4.0 (https://creativecommons.org/licenses/by/4.0/)

## End-to-end tests

The unit tests and `tests/demo-check.sh` use fakes and the stand-in. `.github/workflows/e2e.yml` also tests against the **real Supertext API**, so changes on Supertext's side (language codes, regional variants, formatting, rate limits) show up. It runs on every push to `main` that touches the plugin (`src/`, `lib/`, `composer.json`), the demo or the tests, on pull requests that change the E2E test or workflow, every Monday at 05:12 UTC, and by hand (*Actions → E2E → Run workflow*). It builds the demo image once (Docker layer cache in GitHub Actions) and starts it twice on one PostgreSQL service, each with its own new database (`CRAFT_DEMO_DB_NAME`) and demo accounts made up for the run:

1. **Real API** (repository or organization secret `SUPERTEXT_API_KEY`; without it these steps are skipped with a warning). Version reports are off (`SUPERTEXT_VERSION_REPORTS=0`), so CI runs don't appear in the Commando Center.
   - `tests/e2e/features.mjs` asks the live `GET features` (cost-free, no plugin or SDK code) whether every pair the demo translates (`en` → `de-CH`, `fr-CH`, `it-CH`) is offered; a missing pair fails the run. Whether the plugin's own language list matches the API is the SDK's job (its own tests).
   - `tests/e2e/live.mjs` (Playwright): the editor (`DEMO_EDITOR_*`) opens the sample article in the English site and translates it into every other site with the Supertext box on the edit page. Then the database (`elements_sites`) is checked for the article and its nested *Highlight* entries in every site: each has a row, its enabled state is unchanged (the plugin doesn't publish or unpublish), every field that has text in English (title, the article's slug, *Summary*, *Body*, the highlights' *Text*) is filled and at least 80 % of them changed (a single word can stay the same), no `data-st-id`/placeholder is left, links (with their targets), bold, italics, headings, list items and Craft reference tags are kept in the same number, the text is in the target language (common words of each language counted) and de-CH has no "ß". The translated front-end page answers at its translated slug. Translating again with *Overwrite existing translations* (the warning must appear) must update the same rows: no new entries, no new `elements_sites` rows. The Supertext box and its results must show no error. Translating again keeps every site's translated slug (*Translate page addresses (slugs)* is *Only the first time*). Then the page *About us*, the category, the global set *Footer* and the image are translated with their boxes: every site must get changed text in its own language, and the page's nested *Callout* must be an entry of each site's own, referenced by that site's HTML and translated. *About us* also has a link to another entry (a reference tag) and the page's own address with an anchor, and an image: in every site both links must point to that site, nothing to the English site, and the image is the source's. Then the first target's image is replaced by a localized one and the page translated again with overwrite: the site's image must stay, recorded as `own`, with nothing to check. The page's link to the article must be recorded as *translated* for every site (`supertext_links`); then the first target's link is turned back into a waiting one (source site's tag, row `waiting`), the *Links* tab must list it, and *Update links now* (a queue job, run by opening the dashboard) must point it to the article in that site again. With `ADMIN_EMAIL`/`ADMIN_PASSWORD` (the workflow passes `DEMO_ADMIN_*`), the admin turns on *Save translations as drafts*, the editor translates the article into the first target: the box shows *Open draft*, the live entry is unchanged and a draft *Supertext: <site>* exists; then the setting goes back off. The admin then orders a **professional translation** of the article into the first target from the box against the stand-in's order API (a second stand-in on port 8766, `SUPERTEXT_ORDER_URL` in the container, `ORDER_STAND_IN=1`; never a real, paid order): the quote must show delivery options, the first click on *Order* must only ask for confirmation, and after the second the stand-in's callback must write the translation into the site (`supertext_orders.dateWritten`, status *Completed*); the box must show *Translate* and *Order professional translation* but no *Export for translation*; its *Order history* must link to the *History* tab, which lists the order as *Written into the site*, with the tabs *Settings*, *Links* and *History*; a callback without a valid signature must get 403. Each run translates the sample article three times and the other content once or twice into three languages (about 7,000 characters on the key's account).
2. **Platform API** (secret `SUPERTEXT_API_KEY_V2`; skipped with a warning without it): a third demo container (`craft_live_v2`, port 8083) with `SUPERTEXT_CLASSIC_API=0` (the demo setup turns *Classic API* off) and the workspace key as `SUPERTEXT_API_KEY_V2`, and the same `live.mjs`. The step has `continue-on-error` while the platform API fails the link checks (see *Supertext API protocol*): its failures show as a warning, not a failed run.
3. **Docs screenshots** (see *Docs screenshots*) with the same secret, so the guides show real Supertext translations; without it the stand-in API translates. Version reports go to the stand-in either way. If `docs/images/` changed and the screenshot step succeeded, a second job (only on `main`) commits the new images straight to `main` ("Docs: regenerate screenshots"). There is no pull request to review, and the push, made with the workflow's own token, starts no other workflow.

If a run fails, the artifact `e2e-debug` has the result pages (`artifacts/*.png`), the demo containers' logs and the stand-in log. Locally:

cd tests/e2e && npm install && npx playwright install chromium
# a fresh demo (new database) with a real SUPERTEXT_API_KEY, e.g. on port 8081
SUPERTEXT_API_KEY=… E2E_TARGETS=de-CH,fr-CH,it-CH node features.mjs
CRAFT_URL=http://127.0.0.1:8081 DATABASE_URL=postgresql://user:pass@127.0.0.1:5432/craft \
  EDITOR_EMAIL=… EDITOR_PASSWORD=… [ADMIN_EMAIL=… ADMIN_PASSWORD=…] npm run live

`live.mjs` also passes against the stand-in API (the stand-in returns real translations for the sample article), which is how to try changes to it without a key.

## Code quality and security checks

- **Security scan** workflow (`.github/workflows/security-scan.yml`; on code changes, pull requests, weekly on Monday and by hand): [Semgrep](https://semgrep.dev) (`p/default`, `p/php`, `p/javascript`, `p/secrets`, `p/owasp-top-ten`, `p/github-actions`, `p/dockerfile`) fails on any finding. Accepted findings carry a `nosemgrep: <rule> -- <reason>` comment on the line before; the bundled Supertext SDK and Plugin Health copies are excluded (they are scanned in their own repos). Locally: `pipx install semgrep==1.187.0`, then the `semgrep scan` command from the workflow in the repo root.
- **Base images** in the Dockerfiles are pinned by digest (`image:tag@sha256:…`, OpenSSF Scorecard: *Pinned-Dependencies*), so a build always gets the image that was tested; Dependabot's `docker` entry updates the digests and patch tags weekly (major and minor lines are ignored: a new Node or PHP line, e.g. PHP 8.6, is a decision, because the CMS has to support it first). To change a base image by hand, take the new tag's digest from the registry.
- **Scorecard** workflow (`.github/workflows/scorecard.yml`; weekly, on every push to `main` and when branch protection changes): [OpenSSF Scorecard](https://scorecard.dev) scores the repo's security practices (pinned actions, token permissions, branch protection, dependency updates, static analysis); findings appear under *Security → Code scanning*, results are published to the public Scorecard API.
- **OpenSSF Best Practices badge** ([project 17863](https://www.bestpractices.dev/projects/17863), passing, badge in the README): a self-assessment on bestpractices.dev, edited by Remy's GitHub account. It points to `CONTRIBUTING.md`, `SECURITY.md`, the tests, CI and these checks; when one of them changes (e.g. a check is removed or the test policy changes), update the answers there too.
- **Checks** (`.github/workflows/checks.yml`): on every push and pull request, [actionlint](https://github.com/rhysd/actionlint) and [zizmor](https://docs.zizmor.sh) lint the workflows. On pull requests, dependency review fails a PR that adds a package with a known vulnerability (moderate or worse). Third-party actions are pinned to commit SHAs (Dependabot keeps them current); checkouts don't keep credentials, and workflows get `contents: read` unless a job needs more (the release job: `contents: write`).
- **Links** (`.github/workflows/links.yml`): [lychee](https://lychee.cli.rs) checks the links in all Markdown files weekly and whenever docs change on `main`. Broken links open or update the issue "Broken links in the docs" (a docs push that breaks links also fails). Links that can't work from CI go in `.lycheeignore` (one regex per line).
- **PHPStan** (job `phpstan` in `ci.yml`, config `phpstan.neon`): level 5 on the plugin's own code (`src/`), not the tests or `demo/`. [craftcms/phpstan](https://github.com/craftcms/phpstan) (a dev dependency) tells PHPStan about Craft and Yii. Locally: `composer install`, then `composer phpstan` (or `vendor/bin/phpstan analyse`). Existing findings that aren't simple to fix are listed in `phpstan-baseline.neon` (regenerate with `vendor/bin/phpstan analyse --generate-baseline` after fixing one). New code must not add findings.
- **GitHub settings** (set by Remy's setup script, not in the repo): secret scanning with push protection (a push containing a known token format is rejected; findings under *Security → Secret scanning*) and CodeQL default setup (findings under *Security → Code scanning* and as PR comments). CodeQL doesn't cover PHP, which is why this repo runs PHPStan.
- `.github/workflows/support-triage.yml`: support requests from the Supertext integrations website arrive as issues labelled `support` (contact details stay in the Supertext CMS). Claude classifies each one: answers questions (marked `<!-- supertext:reply -->`, emailed to the sender by the CMS) and closes them, fixes bugs as pull requests for review (never merged automatically), labels feature requests `feature-request`. Only people with triage rights can add labels, so outsiders can't start it. Needs the organisation secret `ANTHROPIC_API_KEY`; the workflow is the same in every Supertext repo.

Before starting work in this repo, look at its open findings: code scanning alerts, secret scanning alerts, Dependabot PRs and the "Broken links in the docs" issue.

## Dependency updates

Dependabot opens weekly pull requests (minor and patch updates grouped). Major updates the plugin can't take are ignored in `.github/dependabot.yml`:

`.github/workflows/dependabot-merge.yml` merges a minor or patch package update by itself once every other check on its pull request has passed (it waits up to 85 minutes and leaves the pull request alone if a check fails). GitHub Actions updates and majors stay for a person: the workflow's built-in token can't merge changes to workflow files, and a major needs a decision. Merges by the workflow don't start CI on `main`; the weekly health check looks at `main`.

- `phpunit/phpunit` >=12: PHPUnit 12 and later need PHP 8.3+; the plugin supports PHP 8.2 (CI tests 8.2).

Remove a rule when the plugin's minimum version (PHP, CMS) moves up far enough.

## Releasing

Releases are published by `.github/workflows/release.yml` when the version is officially bumped; nobody tags or creates releases by hand.

1. Move the *Unreleased* entries in `CHANGELOG.md` under a new `## X.Y.Z — YYYY-MM-DD` section, and keep an empty *Unreleased* above it.
2. There is no version field to change: Composer takes the version from the Git tag the workflow creates.
3. Push to `main`. The workflow tags `vX.Y.Z` and creates the GitHub release with the CHANGELOG section as notes (0.x versions as pre-releases). A push that adds no new version does nothing, and a version that is already released is skipped. After fixing a failed run, start it again with *Run workflow* on the *Release* workflow.

Keep the CHANGELOG format: Craft's Plugin Store reads it.
Planned: submit the package to Packagist and the Craft Plugin Store.
## Conventions

- PSR-12, PHP 8.2, strict types in new code; keep `src/api/` free of Craft classes.
- User-visible strings through `Craft::t('supertext-translation', …)` (or `|t('supertext-translation')` in Twig) with German, French and Italian in `src/translations/{de,fr,it}/supertext-translation.php`; new or changed strings need all three in the same commit. Strings used by the JavaScript are listed in `TranslateAsset::MESSAGES`. Formal address (Sie, vous, Lei) and Craft's own terms (*Eintrag/Website*, *entrée/site*, *articolo/sito*).
- The API client (`src/api/`, no Craft classes, built on the bundled SDK) throws `SupertextException` with an English message and a `reason` (e.g. `limit_exceeded`); `helpers/Messages::of()` maps the reason to a translated string. A new reason needs a `match` arm there and its strings.
- Keep the three docs in `docs/` current with every change (see `CLAUDE.md`).

## Known limitations / roadmap

- Translation runs inside the editor's request (one site after the other, up to *Timeout* each); the index action uses the queue.
- Supported: entries, categories, global sets, assets; Plain Text, CKEditor (with nested entries), Redactor, Matrix, Table, Link, SEOmatic. Not yet: other SEO plugins (e.g. Ether SEO, SEO Fields), Commerce products and variants, Neo and Super Table.
- Matrix fields that keep separate nested entries per site ("Only save entries to the site they were created in") are not translated, and neither are Matrix fields inside entries nested in a CKEditor field that is translated per site (the target site's copies have other nested entries).
- Images are lined up by position in the field: adding or removing an image in one site only puts the source's images back (marked *to check*). Only images in CKEditor/Redactor HTML are tracked; asset fields aren't translated, so they stay as each site has them.
- Drafts only for entries (Craft has no drafts for categories, global sets and assets). Each translation creates a new draft, also when the site already has an unapplied Supertext draft; *already translated* compares with the site's live entry, not with drafts.
- CKEditor's nested entries are matched by position and entry type: a target site whose nested entries were reordered by hand gets the source's order back.
- Re-translating overwrites manual changes in the translated fields (with *Overwrite existing translations*). A translation memory and reviewers' corrections come from the review service when a site has *Translation review* on; corrections reach Craft only with the next translation (no push).
- Not in the Plugin Store / on Packagist yet.
- The language list is the SDK's (October 2026); a language Supertext adds later can be used before the SDK knows it only if the site already stores its code. A future version could read `GET features` live.
- Expert review: platform API only (*Classic API* off); written within seconds through Supertext's webhook on public https sites, else only with *Update status* on the History tab (no polling); no cancelling, no bulk ordering; not covered by the live E2E run (it costs money).
- Professional translation: no cancelling from Craft (do it on supertext.com), no screenshots for translators, no bulk ordering from the index, no Commando Center check of the order credentials.
