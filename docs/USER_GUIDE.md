# User guide — Supertext Translation for Craft CMS

For editors who translate content in the Craft control panel: entries, categories, global sets and images (assets). Your administrator has installed the plugin and set up a site for each language (see the [installation guide](INSTALLATION.md)).

In Craft, every language is a **site**, and an entry (category, global set, image) has a version in each site. Supertext fills the other sites' versions with a translation of the site you're in.

The Supertext box and its messages appear in your control panel language (English, German, French or Italian).

## Translate an entry

The Supertext box shows only what an administrator has set up: **Translate** (Supertext AI) when there is an API key, **Order professional translation** when the order credentials are set and the Classic API is in use (and you may order), **Order expert review** instead with Supertext's platform API, and **Export for translation** / **Import translation** only when neither is set up.

1. Open the entry in the language you translate **from**, e.g. *English* (site menu at the top left).
2. **Save** your changes first. Supertext translates the saved version.
3. In the sidebar, the **Translate with Supertext** box shows:
   - **From**: the site you're in.
   - **Into**: the entry's other sites you may edit. Sites that don't have their own text yet are ticked.
4. Click **Translate**.

![The Translate with Supertext box: from English into Deutsch, Français and Italiano (all ticked), and the Translate button](images/01-translate-box.png)

Each language takes a few seconds. The box then lists the result per site, with a link to open it:

![The box after translating: Deutsch, Français and Italiano translated, each with an Open link](images/02-translated.png)

## Categories, global sets and images

Categories and images (assets) have the same **Translate with Supertext** box in the sidebar of their edit page; global sets have it below their fields. It works exactly like on an entry.

![A global set (Footer) with its Tagline and Contact link fields, and the Translate with Supertext box below them](images/10-global-set.png)

The German versions of a category and an image after translating them:

![The German version of the category "Handgemachte Schokolade": its title and summary in German, with the Translate with Supertext box in the sidebar](images/11-german-category.png)

![The German version of an image: the title "Pralinen auf einem Holztablett" and the alternative text in German, next to the picture and the Translate with Supertext box](images/12-german-image.png)

Only entries have revisions: a translation of a category, global set or image replaces the target site's texts without keeping the previous version.

## Review the translation

Click **Open** (or switch the site at the top left). The translation is saved in that site's version of the entry, exactly as if you had typed it: title, slug, texts, rich text with its headings, bold text, links and lists, and the entries inside Matrix and CKEditor fields.

![The German version of the sample article: title, summary, formatted body and the highlights in German](images/03-german-entry.png)

Entries inside a CKEditor field, table cells and link labels are translated too:

![The German version of the page "About us": the text around a nested Callout entry (Kostenlose Lieferung), the Facts table and the Call to action link label, all in German](images/09-german-page.png)

Change what you like and **Save**. The site's status (enabled or disabled) doesn't change: if a site's version was live before, the translation is live right away. To review first, disable the entry for that site, translate, review, then enable it.

**Translation review:** if your administrator turned on *Translation review* for a site, reviewers (your colleagues or Supertext linguists) check and correct the translations on the website. Their corrections come into Craft the next time you translate the entry into that site: after a review, translate it again with *Overwrite existing translations*. Texts reviewed once keep their corrected wording in later translations.

Every translation is saved as a new **revision** with the note *Translated with Supertext from English*. To undo a translation, open the revision menu (*Current*, next to the entry's name at the top), choose the earlier revision and click *Revert content from this revision*.

## Translate again or update a translation

Sites that already have their own text are not ticked, and show **Already translated** or **Translated with Supertext on** *date*. If you tick one, the box asks whether to overwrite it:

![The overwrite warning: Deutsch is ticked although it was translated with Supertext; the "Overwrite existing translations" checkbox and its explanation](images/04-overwrite-warning.png)

- Leave **Overwrite existing translations** off: those sites are skipped (*already translated, skipped*); only sites without their own text are translated. Your changes are safe.
- Turn it on: the translatable fields of those sites are replaced with a new translation of the current source. **Changes made in those sites are lost** (the previous version stays in the revisions). Use this after the source text has changed.

"Its own text" means: at least one translatable field differs from the source site.

### Your own images are kept

Images in CKEditor text stay as each site has them: if a site has its own image in a place (say, a screenshot with German labels in the German site), overwriting the translation keeps it, with the newly translated alternative text, as long as the source's image in that place hasn't changed. If the source's image was replaced, the site gets the new one and the image is marked **to check**. After translating, the box shows *N image(s) to check* with a link to the **Images** tab of the Supertext settings page:

![The Images tab of the Supertext settings page: the page About us in Deutsch, Français and Italiano, the source's image beside each site's, all marked Same as the source; filters All, To check, Own image, Same as the source](images/14-images-utility.png)

- The list shows every image Supertext translated, the source's image beside the site's, with its status: *To check*, *Own image* or *Same as the source*, and why an image needs checking.
- Replace the image in that site if it needs a localized version, then click **Mark as checked**. The site's image at that moment is then remembered as its own (or as the source's, if it's the same).

Images added or removed by hand in one site only can't be lined up with the source's: that site gets the source's images, and those that change are marked *to check*.

## Links point to the translated pages

Links to your website's own entries and categories point to the same page in the target site: a link to *About us* in the English text becomes a link to *Über uns* in the German site, in CKEditor text and in Link fields. Addresses typed by hand (`https://example.com/en/about#team`) are turned into such links too, with the anchor and query kept, so they keep working when the translated page's address changes later. Links to other websites stay as they are. A link to a page that isn't in the target site yet (in a section that doesn't cover every site, say) stays on the source site's page and **waits**: as soon as that page is saved in the target site (created there, translated there), the link is pointed to it, in the translation and in its saved drafts. An administrator can turn all this off (*Point links to the translated pages*).

The **Links** tab of the plugin's settings page lists every such link: which translation, which page it links to, and where it points (*The page in this site*, *The source site's page, waiting*, or *kept*). Filter by *Waiting*, *Translated* or *Kept on the source site*. **Keep the source site's page** leaves a waiting link there for good, also when the page is added to the site later; *Wait for the page in this site* undoes it. **Update links now** checks all waiting links again (they are normally pointed by themselves). You need the *Translate content with Supertext* permission to open it.

## Translations as drafts

If your administrator turned on *Save translations as drafts*, entries are translated into a draft of the target site, named *Supertext: Deutsch* (the site's name), instead of the site's live content. The box says *saved as a draft* with an **Open draft** link: review the draft and click *Apply draft* when it's ready. Until then the site's live entry stays as it was. Categories, global sets and assets have no drafts in Craft and are still saved directly.

## Translate with a file (XLIFF or HTML)

Only on websites without an API key and without professional translation (the Supertext box shows these sections only then). Instead of translating with Supertext's API, you can download the texts of an entry (category, global set, image) as a file, have them translated elsewhere (a translator, a translation tool such as Trados, memoQ or Phrase, or Supertext's web app) and import the translated file again. The translations are saved exactly like a translation with Supertext: in the target site's version of the entry, as a new revision.

**Export for translation:** open the entry in the site you translate **from** (save your changes first). In the Supertext box, open **Export for translation**.

1. Choose the **File format**:
   - **XLIFF 1.2 (for translation tools)**: the better choice for translators and translation tools; bold text, links and other formatting appear as protected tags. One file can hold several sites.
   - **HTML (one language per file)**: for Supertext's web app or anyone who translates HTML. Tick exactly one site.
2. Tick the sites under **Into** and click **Download file**. The file is called e.g. `craft-12-fr.xlf` (ID and site handle; `craft-12.xlf` for several sites).

The file holds the same texts a translation with Supertext would send (see [What is translated](#what-is-translated)). An entry without texts gives *Nothing to translate.*

**Send it for translation.** Translators must keep the file's structure: in an HTML file the head (the `supertext:` meta tags) and the `data-st-id` attributes must stay as they are. An HTML file can't mark a text as untranslated: imported unchanged, it writes the source text into the target site.

**Import translation:** in the Supertext box of any entry, category, global set or image (the file says which one and which sites it belongs to), open **Import translation**, choose the **Translated file (XLIFF or HTML)** and click **Import translation**. Files up to 10 MB.

- **Also import texts whose source changed since the export** (off by default): texts edited in the source site after the export are skipped unless you tick this.
- **Overwrite existing translations** (off by default): like translating with Supertext, a site that already has its own text is skipped (*This site already has its own text …*) unless you tick this.

The summary shows, per entry and site:

| Line | Meaning |
| --- | --- |
| *Imported: n* | Texts saved in the target site. |
| *Skipped, source changed since the export: n* | The source text was edited after the export; tick the option above to import them anyway, or export again. |
| *Not translated in the file: n* | The file has no translation for these texts (XLIFF). |
| *Formatting changed, not imported: n* | The translation broke or added formatting (tags); fix it in the file or translate these texts again. |
| *Not in the file: n* | Texts added since the export; translate them with Supertext or export again. |

Texts that weren't imported keep their current value in the target site. Errors: *This file isn't a valid XLIFF or HTML translation file*, *This file wasn't exported by the Supertext plugin, or its header was removed*, *The file is too large (at most 10 MB)*, *This file belongs to another system (…)* (exported by another Supertext plugin), *The content this file was exported from no longer exists*, *The site has no language …* (the site was deleted or the content isn't available in it any more), *You are not allowed to edit this content in this site.*

## Order a professional translation

Besides the AI translation, you can have an entry (category, global set, image) translated by **Supertext's professional translators**. The translation comes back by itself when it's done and is saved into the site, like an AI translation. **Ordering costs money**: you only see this if your user group has the permission *Order professional translations (paid)*, and you can order once your administrator has set up professional translations.

Open the entry in the site you translate **from** and save your changes first: Supertext gets the saved version. In the Supertext box, open **Order professional translation**:

1. Tick the sites under **Into**. A site that already has an order on its way is marked *Ordered* and can't be ticked.
2. Choose the **Translation type** (for example *Translation BASIC*, *PREMIUM* or *CREATIVE*; the line below it says what it is for).
3. Click **Get price**. Supertext counts the words and shows its **delivery options** with price and date (*by …*); the usual one is preselected. For several sites the prices are added up, and only the options available for all of them are shown.
4. Choose a delivery option and click **Order**. The button changes to *Confirm paid order: CHF …*: click it again to place the order. Each site gets its own Supertext order (*ordered (Supertext order 12345)*).

Changing the sites or the translation type after *Get price* clears the price: get a new one. A price is valid for two hours.

**When the translation is done**, Supertext sends it back and it is written into the target site: as a new revision, with the same rules as an AI translation (Matrix, CKEditor formatting, links, *Save translations as drafts*). It replaces the site's texts, since you ordered it for that site. A site with an open order is marked *Ordered* in the section. Once something was ordered for the content, **Order history** links to the *History* tab of the plugin's settings page, filtered to this content (*Show all orders* lists every order of the site): each order with its price, delivery, status (*Ordered*, Supertext's own status, *Written into the site*, *Not ordered* with the reason) and a link to the order on supertext.com. There you can also **Update status** if a finished translation hasn't arrived (for example on a site that can't be reached from the internet). You need the *Order professional translations* permission to open it.

Texts that you change in the source after ordering are still written with the translation of the version you ordered.

## Order an expert review

With Supertext's platform API, you can also order an **expert review**: a Supertext expert checks and corrects the AI translation. It is quicker and cheaper than a professional translation, and comes back by itself like one. **Ordering costs money**, so you only see this with the permission *Order professional translations (paid)*. It is offered while your administrator has turned off **Classic API** in the plugin settings (the review runs on Supertext's platform API).

Open the entry in the site you translate **from** and save your changes first: Supertext gets the saved version. In the Supertext box, open **Order expert review**:

1. The price is shown right away for the sites ticked under **Into** at the top of the box (the same choice as for **Translate**; a site with a review on its way is left out and marked *In review*): Supertext counts the words and shows the service, the price per site and the expected delivery (*by …*); for several sites, the total. Asking for a price costs nothing.
2. Tick or untick sites under **Into**; the price follows.
3. Leave **Optimise your review** unticked (the default) and the expert checks and corrects the AI translation (Supertext's *Verification*). Tick it for a more detailed review with stylistic fixes (*Optimisation*): brief your reviewer in the box that appears (required, up to 2,000 characters: tone, audience or brand voice); this changes price and delivery time. Until the briefing has text, the box says *Enter the briefing to get the price*; the price is asked for as soon as the briefing has text, and again only when it becomes empty or filled (its text doesn't change the price); the order takes the briefing as it is when you click **Order**.
   The price, the expected delivery per language and, for several languages, the total are shown in a small table.
4. Click **Order**. The button changes to *Confirm paid order: CHF …*: click it again to order. Each site is its own order (*ordered, in review*).

A price is valid for one hour; after that, change the choice or open the entry again for a new one.

**When the review is delivered**, the plugin writes it into the target site: as a new revision, with the same rules as an AI translation (Matrix, CKEditor formatting, links, *Save translations as drafts*). It replaces the site's texts. On a public website, Supertext tells the plugin as soon as the review is done and it appears within a minute. Otherwise (for example a local or intranet site), click **Update status** on the *History* tab once the due date has passed. Reviews are listed on the *History* tab under **Expert reviews** (*Order history* in the box), with the service, price, due date and status: *In review*, *Written into the site*, *Failed* with Supertext's reason, or *Delivered, not written* with the error. **Update status** asks Supertext at once and retries a write that failed. A row lists the words and price once per combined order and *One order with N items* for a bulk order. If some texts couldn't be written (missing in the delivered file, or with links or formatting that don't match the current text), the row says how many. **Write again** downloads a delivered review once more and writes it into the site (every item of a combined order), overwriting the texts there.

Texts that you change in the source after ordering are still written with the review of the version you ordered.

## Translate many entries at once

In the list of entries (or categories, or assets), select items, open the **actions menu** (gear icon) and choose **Translate with Supertext**. A dialog opens:

- **Into**: the sites to translate into, all ticked at first. An item is translated only into the ticked sites it exists in.
- **Service** (only with Supertext's platform API and the permission *Order professional translations (paid)*): **Supertext AI** or **Expert review**.

Each item is translated from the site the list shows (switch the site at the top of the list to translate from another one). Tip: to translate a whole section, choose a larger page size at the bottom of the list (or *Show all*) and select all items with the checkbox in the header.

**Supertext AI:** **Overwrite existing translations** off skips sites that already have their own text; on, they are translated again (with *Save translations as drafts* on, into a draft). Click **Translate**: the items are translated in the background.

**Expert review** (paid, up to 50 items at a time): as in the Supertext box, **Optimise your review** (ticked, it needs a briefing, the same for all items) chooses Optimisation instead of Verification; the price table shows each language with its items, price and delivery, and the total. All selected items go to Supertext together: **one order per language**, with the texts of all items in it, so the price is per language, not per item (Supertext charges a minimum per order). The dialog shows each language's price, delivery and number of items, the **total**, and what isn't included (a site with a review on its way, nothing to translate, …). Click **Order**, then **Confirm paid order** with the total. When the linguist is done with a language, its reviews are written into all its items; the *History* tab lists one row per item and language, marked *One order with … items*, with the price on the first row.

A professional translation is ordered per item, in its Supertext box.

![The entry index with an entry selected and the actions menu open](images/05-index-action.png)

Progress and errors appear in Craft's queue indicator (bottom left); failed jobs are listed under *Utilities → Queue Manager*.

## What is translated

| Content | What happens |
| --- | --- |
| Title | Translated (unless the title is *Not translatable*). Image titles only when they are words: a file name such as `IMG_1234` stays. |
| Slug (entries, categories) | Translated as words and turned back into a slug, e.g. `swiss-chocolate-shipped-worldwide` → `schweizer-schokolade-weltweit-versandt`. A one-word slug stays as it is. By default only the first time: once a site has its own slug, translating again keeps it, so the page's address doesn't change (your administrator can choose *Always* or *Never*). |
| Alternative text (images) | Translated, if the volume translates it per site |
| Plain Text fields | Translated, line breaks kept |
| CKEditor (and Redactor) fields | Translated as HTML: headings, bold, italic, links and lists stay in place. Links to your own pages point to the target site's page (see [Links](#links-point-to-the-translated-pages)), other addresses are kept. Images: the source's, unless the site has its own (see [Your own images are kept](#your-own-images-are-kept)). |
| Entries inside a CKEditor field | Their title and fields are translated. If the CKEditor field is translated per site, each site has its own copies of these entries: the target site's entries are updated in the same order, missing ones are copied from the source, and ones the target no longer needs are deleted. |
| Matrix fields | The title and the fields above of each nested entry are translated |
| Table fields | Cells of *Single-line text*, *Multi-line text* and *Row heading* columns are translated; other cells (numbers, dates, checkboxes, …) stay as they are. If the target has a different number of rows, it gets the source's rows. |
| Link fields | The label (and the title text and ARIA label, if the field shows them) are translated; a link to one of your own entries or categories points to the target site's page, other addresses stay |
| SEOmatic fields | Texts you wrote yourself (SEO title, description, keywords, image description and their Facebook/Twitter versions) are translated; texts SEOmatic takes from other fields or templates (`{{ … }}`) stay as they are |
| Fields that are *Not translatable* | Not touched (they are the same in every site) |
| Other field types (numbers, dates, assets, relations, dropdowns, …) | Not translated |

Empty fields are skipped.

## Messages

| Message | Meaning |
| --- | --- |
| *Supertext is not set up yet: …* | No API key. Ask your administrator. |
| *already translated, skipped* | The site has its own text and *Overwrite existing translations* was off. |
| *saved as a draft – Open draft* | *Save translations as drafts* is on: the translation is in a draft of that site. Open it, review it and apply it. |
| *N image(s) to check* | The source's image in a place was replaced while the site had its own, or the site's images no longer matched the source's. Open the link (the *Images* tab of the Supertext settings page). |
| *You are not allowed to edit this content in this site.* | Your user group may not edit that site, or the section (category group, global set, volume). |
| *This content is not available in this site.* | The entry (image, …) isn't saved to that site. |
| *This content exists in no other site you can edit.* | There is no other site to translate into, or you may not edit any of them. |
| *Authentication failed. Please check the Supertext API key.* | The API key is wrong. Ask your administrator. |
| *Your Supertext translation limit is exceeded.* | Your organisation's Supertext limit is used up. |
| *Your Supertext credit is used up.* | Your organisation's Supertext credit is used up; tell your administrator. |
| *Supertext refused the request.* | Supertext didn't accept the language or the form of address; tell your administrator, who can check the plugin settings. |
| *Supertext does not support this language pair (en → …).* | Supertext can't translate into this site's language, or its Supertext language is set wrong. Tell your administrator. |
| *The language … has no Supertext language yet.* | The site's language has no obvious Supertext language (e.g. `en-IE` or `gsw`) and your administrator hasn't chosen one yet. Ask them to choose it under *Settings → Plugins → Supertext Translation → Languages*; the other sites are translated. |
| *Supertext offers no formal or informal tone for this language.* | The form of address set for this site isn't available in its language (e.g. English). Ask your administrator to set it to *Default*. |
| *Too many requests to Supertext. Please try again shortly.* | Supertext was busy; try again in a moment. |
| *Timed out waiting for the Supertext translation.* / *The Supertext service is currently unavailable.* | Supertext took too long or is unavailable. Try again later. |
| *Order professional translation* is missing | Your user group lacks the permission *Order professional translations (paid)*. Ask your administrator. |
| *Professional translations are not set up yet: …* | The account email or the Order API Key is missing in the plugin settings. Ask your administrator. |
| *…: a professional translation is already on its way.* | That site already has an open order for this entry; wait until it's written into the site. |
| *The price is no longer valid. Get a new price.* | More than two hours passed since *Get price*, or you already ordered with it. Click *Get price* again. |
| *Supertext rejected the account email or the Order API Key.* | The credentials for professional translations are wrong. Ask your administrator. |
| *The translation could not be saved: …* | Craft refused to save the translated version (e.g. a required field is empty in that site). The reason follows. |

Errors are shown per site: if one site fails, the others are still translated and saved.

## Support

Questions, problems or ideas: use the [Supertext support form](https://integrations.supertext.com/en/support?platform=craft-cms). Mention the version of Craft CMS and of the plugin, what you did and what you expected; an error message helps a lot. You get an answer by email, in your language.
