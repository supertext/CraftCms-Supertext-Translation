/**
 * Supertext box on the edit page of an entry, category, global set or asset: lists its other
 * sites, translates the current site's saved version into the chosen ones and links to the results.
 */
(function () {
    const t = (message, params) => Craft.t('supertext-translation', message, params);
    const esc = (value) => Craft.escapeHtml(String(value));

    function siteUrl(handle) {
        const url = new URL(window.location.href);
        url.searchParams.set('site', handle);
        url.searchParams.delete('draftId');
        return url.toString();
    }

    async function init(box) {
        const body = box.querySelector('.supertext-body');
        const elementId = box.dataset.elementId;
        const siteId = box.dataset.siteId;
        let info;
        try {
            info = (await Craft.sendActionRequest('GET', 'supertext-translation/translate/info', { params: { elementId, siteId } })).data;
        } catch (e) {
            body.innerHTML = `<p class="error">${esc(e?.response?.data?.message ?? e)}</p>`;
            return;
        }
        const source = info.sites.find((s) => s.isSource);
        const targets = info.sites.filter((s) => !s.isSource && s.canSave);
        if (!targets.length) {
            body.innerHTML = `<p class="light">${esc(t('This content exists in no other site you can edit.'))}</p>`;
            return;
        }
        // Only what is set up (plugin settings): AI translation with an API key, professional
        // translation with the order credentials, translation files only while neither is set.
        const ai = info.configured;
        const orders = info.ordersConfigured && box.hasAttribute('data-can-order');
        // Reviewed translation: the platform API (Classic API off) and the order permission.
        const reviews = info.reviewsAvailable && box.hasAttribute('data-can-order');
        const files = !info.configured && !info.ordersConfigured;
        const date = (iso) => Craft.formatDate ? Craft.formatDate(new Date(iso)) : new Date(iso).toLocaleDateString();
        const aiHtml = `
            <p class="st-label">${esc(t('From'))}</p>
            <p class="st-source">${esc(source.name)} <code>${esc(source.language)}</code></p>
            <p class="st-label">${esc(t('Into'))}</p>
            ${targets.map((s) => `
                <div class="st-site">
                    <input type="checkbox" class="checkbox" id="st-site-${s.id}" value="${s.id}" ${s.translated ? '' : 'checked'}>
                    <label for="st-site-${s.id}">${esc(s.name)} <code>${esc(s.language)}</code></label>
                    ${s.lastTranslation
                        ? `<span class="st-chip">${esc(t('Translated with Supertext on {date}', { date: date(s.lastTranslation) }))}</span>`
                        : s.translated ? `<span class="st-chip">${esc(t('Already translated'))}</span>` : ''}
                </div>`).join('')}
            <div class="st-warning hidden">
                <input type="checkbox" class="checkbox" id="st-overwrite">
                <label for="st-overwrite"><strong>${esc(t('Overwrite existing translations'))}</strong></label>
                <p>${esc(t('Changes made to those translations are replaced by a new translation. Leave this off to translate only the sites without their own text.'))}</p>
            </div>
            <p class="st-hint">${esc(t('Supertext translates the saved version of this site. Save your changes first.'))}</p>
            <button type="button" class="btn submit st-translate">${esc(t('Translate'))}</button>
            <ul class="st-results" aria-live="polite"></ul>`;
        const filesHtml = `
            <details class="st-files">
                <summary>${esc(t('Export for translation'))}</summary>
                <p class="st-label">${esc(t('File format'))}</p>
                <div class="st-site"><input type="radio" class="radio" name="st-format" id="st-format-xliff" value="xliff" checked><label for="st-format-xliff">${esc(t('XLIFF 1.2 (for translation tools)'))}</label></div>
                <div class="st-site"><input type="radio" class="radio" name="st-format" id="st-format-html" value="html"><label for="st-format-html">${esc(t('HTML (one language per file)'))}</label></div>
                <p class="st-label">${esc(t('Into'))}</p>
                ${targets.map((s) => `
                    <div class="st-site">
                        <input type="checkbox" class="checkbox st-export-site" id="st-export-${s.id}" value="${s.id}">
                        <label for="st-export-${s.id}">${esc(s.name)} <code>${esc(s.language)}</code></label>
                    </div>`).join('')}
                <button type="button" class="btn st-export">${esc(t('Download file'))}</button>
                <p class="st-export-error error hidden" aria-live="polite"></p>
            </details>
            <details class="st-files">
                <summary>${esc(t('Import translation'))}</summary>
                <p class="st-label"><label for="st-import-file">${esc(t('Translated file (XLIFF or HTML)'))}</label></p>
                <input type="file" id="st-import-file" accept=".xlf,.xliff,.html,.htm,application/x-xliff+xml,text/html">
                <div class="st-site"><input type="checkbox" class="checkbox" id="st-import-changed"><label for="st-import-changed">${esc(t('Also import texts whose source changed since the export'))}</label></div>
                <div class="st-site"><input type="checkbox" class="checkbox" id="st-import-overwrite"><label for="st-import-overwrite">${esc(t('Overwrite existing translations'))}</label></div>
                <button type="button" class="btn st-import">${esc(t('Import translation'))}</button>
                <ul class="st-import-results" aria-live="polite"></ul>
            </details>`;
        const notSetUp = `<p class="warning">${esc(t('Supertext is not set up yet: an administrator needs to add the API key in the plugin settings.'))}</p>`;
        body.innerHTML = (ai ? aiHtml : '') + (files ? notSetUp + filesHtml : '') + (reviews ? reviewHtml() : '') + (orders ? orderHtml() : '')
            || `<p class="light">${esc(t('Professional translation needs the permission Order professional translations.'))}</p>`;

        // The box sits inside Craft's edit form: its inputs must not count as changes to the element
        // (Craft would autosave a draft and show "unsaved changes").
        body.querySelectorAll('input, select, textarea, button').forEach((el) => el.setAttribute('form', 'supertext-no-form'));
        if (files) initFiles(body, elementId, siteId, info.sites);
        if (reviews) initReviews(body, elementId, source, targets);
        if (orders) initOrders(body, elementId, source, targets);
        if (!ai) {
            return;
        }
        const boxes = [...body.querySelectorAll('.st-site input[id^="st-site-"]')];
        const warning = body.querySelector('.st-warning');
        const overwrite = body.querySelector('#st-overwrite');
        const button = body.querySelector('.st-translate');
        const results = body.querySelector('.st-results');

        const update = () => {
            const chosen = boxes.filter((b) => b.checked).map((b) => Number(b.value));
            const replacing = targets.some((s) => s.translated && chosen.includes(s.id));
            warning.classList.toggle('hidden', !replacing);
            button.disabled = chosen.length === 0;
            button.classList.toggle('disabled', chosen.length === 0);
        };
        boxes.forEach((b) => b.addEventListener('change', update));
        update();

        button.addEventListener('click', async () => {
            const targetSiteIds = boxes.filter((b) => b.checked).map((b) => Number(b.value));
            if (!targetSiteIds.length) {
                Craft.cp.displayError(t('Choose at least one site.'));
                return;
            }
            button.classList.add('loading');
            button.disabled = true;
            button.textContent = t('Translating…');
            results.innerHTML = '';
            try {
                const response = await Craft.sendActionRequest('POST', 'supertext-translation/translate/entry', {
                    data: { elementId, sourceSiteId: source.id, targetSiteIds, overwrite: overwrite.checked },
                });
                results.innerHTML = response.data.results.map((r) => {
                    const site = info.sites.find((s) => s.id === r.siteId);
                    if (r.status === 'translated') {
                        // Saved as a draft (*Save translations as drafts*): the draft's own page.
                        const done = r.draftUrl
                            ? `${esc(t('saved as a draft'))} – <a href="${esc(r.draftUrl)}">${esc(t('Open draft'))}</a>`
                            : `${esc(t('translated'))} – <a href="${esc(siteUrl(site.handle))}">${esc(t('Open'))}</a>`;
                        const images = r.imagesToCheck
                            ? ` · <a href="${esc(Craft.getCpUrl('supertext/images', { status: 'check' }))}">${esc(t(r.imagesToCheck === 1 ? '1 image to check' : '{count} images to check', { count: r.imagesToCheck }))}</a>`
                            : '';
                        return `<li class="ok">${esc(r.site)}: ${done}${images}</li>`;
                    }
                    if (r.status === 'skipped') {
                        return `<li class="skipped">${esc(r.site)}: ${esc(t('already translated, skipped'))}</li>`;
                    }
                    return `<li class="error">${esc(r.site)}: ${esc(r.message ?? '')}</li>`;
                }).join('');
            } catch (e) {
                results.innerHTML = `<li class="error">${esc(e?.response?.data?.message ?? e)}</li>`;
            } finally {
                button.classList.remove('loading');
                button.textContent = t('Translate');
                update();
            }
        });
    }

    /** POST to a control panel action with the CSRF token; JSON errors come back as { message }. */
    function post(action, data) {
        data.append(Craft.csrfTokenName, Craft.csrfTokenValue);
        return fetch(Craft.getActionUrl(action), {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
    }

    async function failure(response) {
        try {
            return (await response.json()).message ?? response.statusText;
        } catch (e) {
            return response.statusText;
        }
    }

    /** Export for translation / Import translation (XLIFF or HTML files). */
    function initFiles(body, elementId, siteId, sites) {
        const exportButton = body.querySelector('.st-export');
        const importButton = body.querySelector('.st-import');
        if (!exportButton || !importButton) {
            return;
        }
        const exportError = body.querySelector('.st-export-error');
        exportButton.addEventListener('click', async () => {
            const data = new FormData();
            data.append('elementId', elementId);
            data.append('siteId', siteId);
            data.append('format', body.querySelector('input[name="st-format"]:checked').value);
            body.querySelectorAll('.st-export-site:checked').forEach((b) => data.append('targetSiteIds[]', b.value));
            exportError.classList.add('hidden');
            exportButton.classList.add('loading');
            try {
                const response = await post('supertext-translation/files/export', data);
                if (!response.ok) {
                    throw new Error(await failure(response));
                }
                const name = /filename="?([^";]+)"?/.exec(response.headers.get('Content-Disposition') ?? '')?.[1] ?? 'translation.xlf';
                const url = URL.createObjectURL(await response.blob());
                const link = document.createElement('a');
                link.href = url;
                link.download = name;
                document.body.appendChild(link);
                link.click();
                link.remove();
                setTimeout(() => URL.revokeObjectURL(url), 1000);
            } catch (e) {
                exportError.textContent = e.message ?? String(e);
                exportError.classList.remove('hidden');
            } finally {
                exportButton.classList.remove('loading');
            }
        });

        const list = body.querySelector('.st-import-results');
        importButton.addEventListener('click', async () => {
            const file = body.querySelector('#st-import-file').files[0];
            if (!file) {
                Craft.cp.displayError(t('Please choose a file.'));
                return;
            }
            const data = new FormData();
            data.append('file', file);
            if (body.querySelector('#st-import-changed').checked) data.append('includeChanged', '1');
            if (body.querySelector('#st-import-overwrite').checked) data.append('overwrite', '1');
            list.innerHTML = '';
            importButton.classList.add('loading');
            importButton.disabled = true;
            try {
                const response = await post('supertext-translation/files/import', data);
                if (!response.ok) {
                    throw new Error(await failure(response));
                }
                list.innerHTML = (await response.json()).results.map((r) => {
                    const site = sites.find((s) => s.id === r.siteId);
                    const head = `${esc(r.title)} → ${esc(r.site)}`;
                    if (r.error) {
                        return `<li class="error">${head}: ${esc(r.message ?? '')}</li>`;
                    }
                    const c = r.counts;
                    const lines = [t('Imported: {count}', { count: r.imported })];
                    if (c.source_changed && r.imported < c.ok + c.source_changed) lines.push(t('Skipped, source changed since the export: {count}', { count: c.source_changed }));
                    if (c.untranslated) lines.push(t('Not translated in the file: {count}', { count: c.untranslated }));
                    if (c.invalid_markup) lines.push(t('Formatting changed, not imported: {count}', { count: c.invalid_markup }));
                    if (c.missing) lines.push(t('Not in the file: {count}', { count: c.missing }));
                    const open = site && String(r.entryId) === String(elementId) ? ` – <a href="${esc(siteUrl(site.handle))}">${esc(t('Open'))}</a>` : '';
                    return `<li class="${r.imported ? 'ok' : 'skipped'}">${head}${open}<br>${lines.map(esc).join('<br>')}</li>`;
                }).join('');
            } catch (e) {
                list.innerHTML = `<li class="error">${esc(e.message ?? e)}</li>`;
            } finally {
                importButton.classList.remove('loading');
                importButton.disabled = false;
            }
        });
    }

    /** The *Order professional translation* section (filled when it is opened). */
    function orderHtml() {
        return `
            <details class="st-files st-order">
                <summary>${esc(t('Order professional translation'))}</summary>
                <div class="st-order-body"><div class="supertext-loading"><span class="spinner"></span></div></div>
            </details>`;
    }

    /** The *Order expert review* section (filled when it is opened). */
    function reviewHtml() {
        return `
            <details class="st-files st-review">
                <summary>${esc(t('Order expert review'))}</summary>
                <div class="st-review-body"><div class="supertext-loading"><span class="spinner"></span></div></div>
            </details>`;
    }

    /**
     * Reviewed translation (AI translation checked by a Supertext linguist): the price for the chosen
     * sites (all without an open review at first), Verification or Optimisation (with a briefing), as soon as the section
     * opens and after every change; then the order (two clicks). Supertext's webhook (or *Update status*
     * on the History tab) brings the review back into the site.
     */
    function initReviews(body, elementId, source, targets) {
        const details = body.querySelector('.st-review');
        if (!details) return;
        const panel = details.querySelector('.st-review-body');
        let loaded = false;

        // One language choice for the whole box: the *Into* list above (AI translation) also picks the
        // languages of the expert review. Sites with an open review are left out.
        const shared = [...body.querySelectorAll('.st-site input[id^="st-site-"]')];
        let rendered = null;
        shared.forEach((b) => b.addEventListener('change', () => rendered?.()));
        const render = (data, placed = '') => {
            const open = new Set(data.reviews.filter((r) => r.open).map((r) => r.siteId));
            const list = `${placed}${data.reviews.length ? `
                <p class="st-order-history"><a href="${esc(data.historyUrl)}">${esc(t('Order history'))}</a></p>` : ''}`;
            panel.innerHTML = `
                ${list}
                <p class="st-hint">${esc(t('Supertext translates the saved version of this site with AI, and a Supertext expert checks and corrects the translation. When the review is delivered, it is written into the site.'))}</p>
                ${shared ? `
                <p class="st-hint">${esc(t('For the languages ticked under Into above.'))}</p>
                ${targets.filter((s) => open.has(s.id)).map((s) => `
                    <div class="st-site"><span>${esc(s.name)} <code>${esc(s.language)}</code></span> <span class="st-chip">${esc(t('In review'))}</span></div>`).join('')}` : `
                <p class="st-label">${esc(t('Into'))}</p>
                ${targets.map((s) => `
                    <div class="st-site">
                        <input type="checkbox" class="checkbox st-review-site" id="st-review-${s.id}" value="${s.id}" ${open.has(s.id) ? 'disabled' : 'checked'}>
                        <label for="st-review-${s.id}">${esc(s.name)} <code>${esc(s.language)}</code></label>
                        ${open.has(s.id) ? `<span class="st-chip">${esc(t('In review'))}</span>` : ''}
                    </div>`).join('')}`}
                <p class="st-label">${esc(t('Service'))}</p>
                <div class="st-site"><input type="checkbox" class="checkbox" id="st-review-optimisation"><label for="st-review-optimisation">${esc(t('Optimise your review'))}</label></div>
                <p class="st-hint">${esc(t('A more detailed review with stylistic fixes.'))}</p>
                <div class="st-review-briefing-field hidden">
                    <label for="st-review-briefing" class="visually-hidden">${esc(t('Briefing'))}</label>
                    <textarea id="st-review-briefing" class="text fullwidth" rows="3" maxlength="2000" placeholder="${esc(t('Brief your reviewer on your tone, audience or brand voice'))}"></textarea>
                </div>
                <div class="st-review-result" aria-live="polite"></div>`;
            panel.querySelectorAll('input, select, textarea, button').forEach((el) => el.setAttribute('form', 'supertext-no-form'));

            const briefing = panel.querySelector('#st-review-briefing');
            const optimisation = panel.querySelector('#st-review-optimisation');
            const briefingField = panel.querySelector('.st-review-briefing-field');
            const result = panel.querySelector('.st-review-result');
            const sites = () => shared.length
                ? shared.filter((b) => b.checked).map((b) => Number(b.value)).filter((id) => !open.has(id))
                : [...panel.querySelectorAll('.st-review-site:checked')].map((b) => Number(b.value));
            // The price is shown right away (a quote costs nothing) and again after every change of the
            // sites or the briefing; only the latest request's answer is shown.
            let request = 0;
            let timer = null;
            const quote = async () => {
                const mine = ++request;
                const targetSiteIds = sites();
                if (!targetSiteIds.length) {
                    result.innerHTML = `<p class="st-hint">${esc(t('Choose at least one site.'))}</p>`;
                    return;
                }
                if (optimisation.checked && !briefing.value.trim()) {
                    // No price without the briefing: a price shown from before would be for other choices.
                    result.innerHTML = `<p class="st-hint">${esc(t('Enter the briefing to get the price.'))}</p>`;
                    return;
                }
                if (result.querySelector('.st-quote')) {
                    result.classList.add('st-updating');
                } else {
                    result.innerHTML = '<div class="supertext-loading"><span class="spinner"></span></div>';
                }
                try {
                    const quote = (await Craft.sendActionRequest('POST', 'supertext-translation/reviews/quote', {
                        data: {
                            elementId, sourceSiteId: source.id, targetSiteIds,
                            optimisation: optimisation.checked ? 1 : 0,
                            briefing: optimisation.checked ? briefing.value : '',
                        },
                    })).data;
                    if (mine !== request) return;
                    result.classList.remove('st-updating');
                    const total = money(quote.currency, quote.total);
                    result.innerHTML = `
                        ${quoteTable(quote, optimisation.checked, false)}
                        <p class="st-hint">${esc(t('Ordering places a paid order with Supertext.'))}</p>
                        <button type="button" class="btn submit st-review-place">${esc(t('Order'))}</button>
                        <ul class="st-results st-order-results" aria-live="polite"></ul>`;
                    result.querySelectorAll('button').forEach((el) => el.setAttribute('form', 'supertext-no-form'));
                    const place = result.querySelector('.st-review-place');
                    let armed = false;
                    place.addEventListener('click', async () => {
                        // Two clicks: the first one shows the price on the button.
                        if (!armed) {
                            armed = true;
                            place.textContent = t('Confirm paid order: {price}', { price: total });
                            return;
                        }
                        place.classList.add('loading');
                        place.disabled = true;
                        const list = result.querySelector('.st-order-results');
                        try {
                            const response = (await Craft.sendActionRequest('POST', 'supertext-translation/reviews/place', {
                                data: { token: quote.token, briefing: optimisation.checked ? briefing.value : '' },
                            })).data;
                            list.innerHTML = response.results.map((r) => r.status === 'ordered'
                                ? `<li class="ok">${esc(r.site)}: ${esc(t('ordered, in review'))}</li>`
                                : `<li class="error">${esc(r.site)}: ${esc(r.message ?? '')}</li>`).join('');
                            place.remove();
                            const placed = `<ul class="st-results st-order-results">${list.innerHTML}</ul>`;
                            setTimeout(() => load(placed), 1500);
                        } catch (e) {
                            list.innerHTML = `<li class="error">${esc(e?.response?.data?.message ?? e)}</li>`;
                            place.classList.remove('loading');
                            place.disabled = false;
                            armed = false;
                            place.textContent = t('Order');
                        }
                    });
                } catch (e) {
                    if (mine === request) {
                        result.classList.remove('st-updating');
                        result.innerHTML = `<p class="error">${esc(e?.response?.data?.message ?? e)}</p>`;
                    }
                }
            };
            // The price depends on whether there is a briefing, not on its text. Ticking *Optimise your
            // review* keeps the current price on screen; the new one is asked for as soon as the briefing
            // has text (and again only when it becomes empty or filled). The order sends the final text.
            optimisation.addEventListener('change', () => {
                briefingField.classList.toggle('hidden', !optimisation.checked);
                if (optimisation.checked) briefing.focus();
                clearTimeout(timer);
                quote();
            });
            let hadBriefing = false;
            briefing.addEventListener('input', () => {
                const has = briefing.value.trim() !== '';
                if (has === hadBriefing) return;
                hadBriefing = has;
                clearTimeout(timer);
                quote();
            });
            panel.querySelectorAll('.st-review-site').forEach((b) => b.addEventListener('change', () => { clearTimeout(timer); quote(); }));
            rendered = () => { clearTimeout(timer); quote(); };
            quote();
        };

        const load = async (placed = '') => {
            loaded = true;
            try {
                render((await Craft.sendActionRequest('GET', 'supertext-translation/reviews/info', { params: { elementId } })).data, placed);
            } catch (e) {
                panel.innerHTML = `<p class="error">${esc(e?.response?.data?.message ?? e)}</p>`;
            }
        };
        details.addEventListener('toggle', () => {
            if (details.open && !loaded) load();
        });
    }

    function money(symbol, price) {
        const amount = Number(price).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return symbol ? `${symbol} ${amount}` : amount;
    }

    /**
     * The price of an expert review as a table: language, price and expected delivery per site,
     * and the total in the footer when there is more than one site.
     */
    function quoteTable(quote, optimised, withItems) {
        const rows = quote.sites.map((s) => `<tr>
            <td>${esc(s.site)}${withItems ? ` <span class="light">${esc(t('{count, plural, =1{one item} other{# items}}', { count: s.items }))}</span>` : ''}</td>
            <td class="st-num">${esc(money(quote.currency, s.price))}</td>
            <td class="light">${esc(day(s.due))}</td></tr>`).join('');
        const total = quote.sites.length > 1 ? `<tfoot><tr><th>${esc(t('Total'))}</th><th class="st-num">${esc(money(quote.currency, quote.total))}</th><td></td></tr></tfoot>` : '';
        return `<p class="st-label"><strong>${esc(t(optimised ? 'Expert review, optimised' : 'Expert review'))}</strong> <span class="light">· ${esc(t('{count} words', { count: quote.wordCount }))}</span></p>
            <table class="st-quote">
                <thead><tr><th>${esc(t('Language'))}</th><th class="st-num">${esc(t('Price'))}</th><th>${esc(t('Delivered by'))}</th></tr></thead>
                <tbody>${rows}</tbody>${total}
            </table>`;
    }

    function day(value) {
        if (!value) return '';
        const date = new Date(value);
        return Number.isNaN(date.getTime()) ? String(value) : date.toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
    }

    /** Professional translation: price for the chosen sites and type, then the order (two clicks). */
    function initOrders(body, elementId, source, targets) {
        const details = body.querySelector('.st-order');
        if (!details) return;
        const panel = details.querySelector('.st-order-body');
        let loaded = false;

        // `placed`: the result of an order just placed, kept when the section is drawn again.
        const render = (data, placed = '') => {
            const open = new Set(data.orders.filter((o) => o.open).map((o) => o.siteId));
            // The orders themselves are on the History tab of the plugin's settings page.
            const list = `${placed}${data.orders.length ? `
                <p class="st-order-history"><a href="${esc(data.historyUrl)}">${esc(t('Order history'))}</a></p>` : ''}`;
            if (!data.configured) {
                panel.innerHTML = `${list}<p class="warning">${esc(t('Professional translations are not set up yet: an administrator needs to enter the account email and the Order API Key in the plugin settings.'))}</p>`;
                return;
            }
            panel.innerHTML = `
                ${list}
                <p class="st-hint">${esc(t('Supertext’s professional translators translate the saved version of this site. When they’re done, the translation is written into the site.'))}</p>
                <p class="st-label">${esc(t('Into'))}</p>
                ${targets.map((s) => `
                    <div class="st-site">
                        <input type="checkbox" class="checkbox st-order-site" id="st-order-${s.id}" value="${s.id}" ${open.has(s.id) ? 'disabled' : ''}>
                        <label for="st-order-${s.id}">${esc(s.name)} <code>${esc(s.language)}</code></label>
                        ${open.has(s.id) ? `<span class="st-chip">${esc(t('Ordered'))}</span>` : ''}
                    </div>`).join('')}
                <p class="st-label"><label for="st-order-type">${esc(t('Translation type'))}</label></p>
                <div class="select"><select id="st-order-type">${data.types.map((type) => `<option value="${esc(type.id)}">${esc(type.name)}</option>`).join('')}</select></div>
                <p class="st-type-description st-hint"></p>
                <button type="button" class="btn st-quote">${esc(t('Get price'))}</button>
                <div class="st-quote-result" aria-live="polite"></div>`;
            panel.querySelectorAll('input, select, textarea, button').forEach((el) => el.setAttribute('form', 'supertext-no-form'));

            const typeSelect = panel.querySelector('#st-order-type');
            const description = panel.querySelector('.st-type-description');
            const quoteButton = panel.querySelector('.st-quote');
            const result = panel.querySelector('.st-quote-result');
            const sites = () => [...panel.querySelectorAll('.st-order-site:checked')].map((b) => Number(b.value));
            const describe = () => {
                const type = data.types.find((x) => String(x.id) === typeSelect.value);
                description.textContent = type?.description ?? '';
            };
            // A changed choice makes the shown price stale.
            const reset = () => { result.innerHTML = ''; };
            typeSelect.addEventListener('change', () => { describe(); reset(); });
            panel.querySelectorAll('.st-order-site').forEach((b) => b.addEventListener('change', reset));
            describe();

            quoteButton.addEventListener('click', async () => {
                const targetSiteIds = sites();
                if (!targetSiteIds.length) {
                    Craft.cp.displayError(t('Choose at least one site.'));
                    return;
                }
                quoteButton.classList.add('loading');
                quoteButton.disabled = true;
                result.innerHTML = '';
                try {
                    const quote = (await Craft.sendActionRequest('POST', 'supertext-translation/orders/quote', {
                        data: { elementId, sourceSiteId: source.id, targetSiteIds, typeId: typeSelect.value },
                    })).data;
                    if (!quote.deliveries.length) {
                        result.innerHTML = `<p class="error">${esc(t('Supertext offers no delivery option for this order.'))}</p>`;
                        return;
                    }
                    const preferred = quote.deliveries.find((d) => d.isDefault) ?? quote.deliveries[0];
                    result.innerHTML = `
                        <p class="st-label">${esc(t('{count} words', { count: quote.wordCount }))} · ${esc(t('Delivery'))}</p>
                        ${quote.deliveries.map((d) => `
                            <div class="st-site st-delivery">
                                <input type="radio" class="radio" name="st-delivery" id="st-delivery-${d.id}" value="${d.id}" ${d.id === preferred.id ? 'checked' : ''}>
                                <label for="st-delivery-${d.id}"><strong>${esc(money(quote.symbol, d.price))}</strong> ${esc(d.name)}${d.date ? `<br><span class="light">${esc(t('by {date}', { date: day(d.date) }))}</span>` : ''}</label>
                            </div>`).join('')}
                        <p class="st-hint">${esc(t('Ordering places a paid order with Supertext.'))}</p>
                        <button type="button" class="btn submit st-place">${esc(t('Order'))}</button>
                        <ul class="st-results st-order-results" aria-live="polite"></ul>`;
                    result.querySelectorAll('input, button').forEach((el) => el.setAttribute('form', 'supertext-no-form'));
                    const place = result.querySelector('.st-place');
                    const chosen = () => quote.deliveries.find((d) => String(d.id) === result.querySelector('input[name="st-delivery"]:checked')?.value);
                    let armed = false;
                    result.querySelectorAll('input[name="st-delivery"]').forEach((r) => r.addEventListener('change', () => {
                        armed = false;
                        place.textContent = t('Order');
                    }));
                    place.addEventListener('click', async () => {
                        const delivery = chosen();
                        if (!delivery) return;
                        // Two clicks: the first one shows the price on the button.
                        if (!armed) {
                            armed = true;
                            place.textContent = t('Confirm paid order: {price}', { price: money(quote.symbol, delivery.price) });
                            return;
                        }
                        place.classList.add('loading');
                        place.disabled = true;
                        const list = result.querySelector('.st-order-results');
                        try {
                            const response = (await Craft.sendActionRequest('POST', 'supertext-translation/orders/place', {
                                data: { token: quote.token, deliveryId: delivery.id },
                            })).data;
                            list.innerHTML = response.results.map((r) => r.status === 'ordered'
                                ? `<li class="ok">${esc(r.site)}: ${esc(t('ordered (Supertext order {id})', { id: r.orderId }))}</li>`
                                : `<li class="error">${esc(r.site)}: ${esc(r.message ?? '')}</li>`).join('');
                            place.remove();
                            const placed = `<ul class="st-results st-order-results">${list.innerHTML}</ul>`;
                            setTimeout(() => load(placed), 1500);
                        } catch (e) {
                            list.innerHTML = `<li class="error">${esc(e?.response?.data?.message ?? e)}</li>`;
                            place.classList.remove('loading');
                            place.disabled = false;
                            armed = false;
                            place.textContent = t('Order');
                        }
                    });
                } catch (e) {
                    result.innerHTML = `<p class="error">${esc(e?.response?.data?.message ?? e)}</p>`;
                } finally {
                    quoteButton.classList.remove('loading');
                    quoteButton.disabled = false;
                }
            });
        };

        const load = async (placed = '') => {
            loaded = true;
            try {
                render((await Craft.sendActionRequest('GET', 'supertext-translation/orders/info', { params: { elementId } })).data, placed);
            } catch (e) {
                panel.innerHTML = `<p class="error">${esc(e?.response?.data?.message ?? e)}</p>`;
            }
        };
        details.addEventListener('toggle', () => {
            if (details.open && !loaded) load();
        });
    }

    /**
     * Dialog of the index action *Translate with Supertext* (elements\actions\TranslateWithSupertext): the
     * target sites, then Supertext AI (queued, optionally overwriting) or a reviewed translation (Verification
     * or Optimisation): one order per language with all selected items in one file (reviews/quote-batch),
     * placed after a second click.
     */
    const MAX_REVIEW_ITEMS = 50;
    window.SupertextBulk = {
        open(actionType, sites, reviews, selectedItems, elementIndex) {
            const source = sites.find((s) => s.id == elementIndex.siteId);
            const targets = sites.filter((s) => s.id != elementIndex.siteId);
            const items = selectedItems.toArray().map((row) => {
                const el = row.querySelector('.element');
                return { id: Number(el?.dataset.id), title: el?.dataset.title || el?.dataset.id || '' };
            }).filter((item) => item.id);
            const form = document.createElement('form');
            form.className = 'modal fitted supertext-bulk';
            form.style.maxHeight = 'calc(100vh - 40px)';
            form.innerHTML = `
                <div class="body" style="overflow-y: auto; max-height: calc(100vh - 120px);">
                    <h2>${esc(t('Translate with Supertext'))}</h2>
                    <p>${esc(t('{count, plural, =1{One item} other{# items}} from {site}.', { count: items.length, site: source ? source.name : '' }))}</p>
                    <p class="st-label"><strong>${esc(t('Into'))}</strong></p>
                    ${targets.map((s) => `<div><input type="checkbox" class="checkbox st-bulk-site" id="st-bulk-${s.id}" value="${s.id}" checked><label for="st-bulk-${s.id}">${esc(s.name)} <code>${esc(s.language)}</code></label></div>`).join('')}
                    ${reviews ? `
                        <p class="st-label" style="margin-top: 14px;"><strong>${esc(t('Service'))}</strong></p>
                        <div><input type="radio" class="radio" name="st-bulk-service" id="st-bulk-ai" value="ai" checked><label for="st-bulk-ai">${esc(t('Supertext AI'))}</label></div>
                        <div><input type="radio" class="radio" name="st-bulk-service" id="st-bulk-review" value="review"><label for="st-bulk-review">${esc(t('Expert review'))}</label>
                            <p class="light" style="margin: 2px 0 0 24px;">${esc(t('A Supertext expert checks and corrects your translation'))}</p></div>` : ''}
                    <div class="st-bulk-ai-options" style="margin-top: 14px;">
                        <div><input type="checkbox" class="checkbox" id="st-bulk-overwrite"><label for="st-bulk-overwrite">${esc(t('Overwrite existing translations'))}</label></div>
                        <p class="light">${esc(t('Off: sites that already have their own text are skipped.'))}</p>
                        <p class="light">${esc(t('Translated in the background.'))}</p>
                    </div>
                    <div class="st-bulk-review-options hidden" style="margin: 10px 0 0 24px; max-width: 460px;">
                        <div><input type="checkbox" class="checkbox" id="st-bulk-optimisation"><label for="st-bulk-optimisation">${esc(t('Optimise your review'))}</label></div>
                        <p class="light st-optimise-hint">${esc(t('A more detailed review with stylistic fixes.'))}</p>
                        <div class="st-bulk-briefing hidden">
                            <label for="st-bulk-briefing" class="visually-hidden">${esc(t('Briefing'))}</label>
                            <textarea id="st-bulk-briefing" class="text fullwidth" rows="3" maxlength="2000" placeholder="${esc(t('Brief your reviewer on your tone, audience or brand voice'))}"></textarea>
                        </div>
                        <div class="st-bulk-price" aria-live="polite" style="margin-top: 10px;"></div>
                    </div>
                    <p class="error" hidden></p>
                </div>
                <div class="footer"><div class="buttons right">
                    <button type="button" class="btn st-bulk-cancel">${esc(Craft.t('app', 'Cancel'))}</button>
                    <button type="submit" class="btn submit">${esc(t('Translate'))}</button>
                </div></div>`;
            document.body.appendChild(form);
            const $ = (selector) => form.querySelector(selector);
            const resize = new MutationObserver(() => modal.updateSizeAndPosition());
            const modal = new Garnish.Modal(form, { onHide: () => { busy = false; resize.disconnect(); modal.destroy(); form.remove(); } });
            // Garnish fixes the height when the dialog opens; the price and the options come later.
            resize.observe(form, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'hidden'] });
            const submit = $('.footer .submit');
            const errorLine = $('.body .error');
            const price = $('.st-bulk-price');
            const siteIds = () => [...form.querySelectorAll('.st-bulk-site:checked')].map((b) => Number(b.value));
            const isReview = () => Boolean($('#st-bulk-review')?.checked);
            let generation = 0;
            let priced = null; // { token, total, currency }
            let armed = false;
            let busy = false;
            let timer = null;

            const showError = (message) => { errorLine.textContent = message; errorLine.hidden = !message; };

            const reprice = async () => {
                const mine = ++generation;
                priced = null;
                armed = false;
                submit.textContent = t('Order');
                submit.disabled = true;
                showError('');
                if (!siteIds().length) { price.innerHTML = `<p class="light">${esc(t('Choose at least one site.'))}</p>`; return; }
                if (items.length > MAX_REVIEW_ITEMS) { price.innerHTML = `<p class="light">${esc(t('Select at most {max} items for an expert review.', { max: MAX_REVIEW_ITEMS }))}</p>`; return; }
                const optimisation = $('#st-bulk-optimisation').checked;
                const briefing = $('#st-bulk-briefing').value;
                // No price without the briefing: a price shown from before would be for other choices.
                if (optimisation && !briefing.trim()) { price.innerHTML = `<p class="light">${esc(t('Enter the briefing to get the price.'))}</p>`; return; }
                if (price.querySelector('.st-quote')) {
                    price.classList.add('st-updating');
                } else {
                    price.innerHTML = `<p class="light"><span class="spinner"></span> ${esc(t('Getting the price…'))}</p>`;
                }
                let quote;
                try {
                    quote = (await Craft.sendActionRequest('POST', 'supertext-translation/reviews/quote-batch', {
                        data: {
                            elementIds: items.map((item) => item.id), sourceSiteId: elementIndex.siteId, targetSiteIds: siteIds(),
                            optimisation: optimisation ? 1 : 0, briefing: optimisation ? briefing : '',
                        },
                    })).data;
                } catch (e) {
                    if (mine === generation) {
                        price.classList.remove('st-updating');
                        price.innerHTML = `<p class="error">${esc(e?.response?.data?.message ?? e)}</p>`;
                    }
                    return;
                }
                if (mine !== generation) return;
                price.classList.remove('st-updating');
                // One order per language: all items in one file, so Supertext's minimum per order applies once.
                price.innerHTML = quote.token ? `
                    ${quoteTable(quote, optimisation, true)}
                    <p class="light">${esc(t('{count, plural, =1{One order} other{# orders}}: one per language, with all items.', { count: quote.sites.length }))} ${esc(t('Ordering places a paid order with Supertext.'))}</p>` : `<p>${esc(t('Nothing can be ordered for the selected items.'))}</p>`;
                if (quote.skipped?.length) {
                    price.insertAdjacentHTML('beforeend', `<p class="st-label">${esc(t('Not included:'))}</p><ul class="light">${quote.skipped.map((s) => `<li>${esc([s.title, s.site].filter(Boolean).join(', '))}: ${esc(s.message)}</li>`).join('')}</ul>`);
                }
                if (quote.token) {
                    priced = { token: quote.token, total: quote.total, currency: quote.currency };
                    submit.disabled = false;
                }
            };

            const updateMode = () => {
                const review = isReview();
                $('.st-bulk-ai-options').classList.toggle('hidden', review);
                $('.st-bulk-review-options').classList.toggle('hidden', !review);
                if (review) {
                    reprice();
                } else {
                    generation++;
                    submit.textContent = t('Translate');
                    submit.disabled = false;
                    showError('');
                }
            };
            form.querySelectorAll('input[name="st-bulk-service"]').forEach((r) => r.addEventListener('change', updateMode));
            form.querySelectorAll('.st-bulk-site').forEach((b) => b.addEventListener('change', () => { if (isReview()) reprice(); }));
            $('#st-bulk-optimisation').addEventListener('change', (e) => {
                $('.st-bulk-briefing').classList.toggle('hidden', !e.target.checked);
                if (e.target.checked) $('#st-bulk-briefing').focus();
                reprice();
            });
            // As in the box: a new price as soon as the briefing has text, and when it becomes empty again.
            let hadBriefing = false;
            $('#st-bulk-briefing').addEventListener('input', (e) => {
                const has = e.target.value.trim() !== '';
                if (has === hadBriefing) return;
                hadBriefing = has;
                clearTimeout(timer);
                reprice();
            });
            $('.st-bulk-cancel').addEventListener('click', () => modal.hide());

            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                if (busy) return;
                const chosen = siteIds();
                if (!chosen.length) { showError(t('Choose at least one site.')); return; }
                if (!isReview()) {
                    modal.hide();
                    elementIndex.submitAction(actionType, { targetSiteIds: chosen, overwrite: $('#st-bulk-overwrite').checked ? 1 : 0 });
                    return;
                }
                if (!priced) return;
                // Two clicks: the first one shows the total on the button.
                if (!armed) {
                    armed = true;
                    submit.textContent = t('Confirm paid order: {price}', { price: money(priced.currency, priced.total) });
                    return;
                }
                busy = true;
                submit.disabled = true;
                form.querySelectorAll('input, textarea').forEach((el) => { el.disabled = true; });
                price.innerHTML = `<p class="light"><span class="spinner"></span> ${esc(t('Ordering…'))}</p>`;
                let ordered = 0;
                const failed = [];
                try {
                    const response = (await Craft.sendActionRequest('POST', 'supertext-translation/reviews/place', { data: { token: priced.token, briefing: $('#st-bulk-optimisation').checked ? $('#st-bulk-briefing').value : '' } })).data;
                    response.results.forEach((r) => {
                        if (r.status === 'ordered') ordered += r.items ?? 1;
                        else failed.push(`${r.site}: ${r.message ?? r.status}`);
                    });
                } catch (error) {
                    failed.push(String(error?.response?.data?.message ?? error));
                }
                busy = false;
                price.innerHTML = `<p><strong>${esc(t('{count, plural, =1{One expert review is} other{# expert reviews are}} on the way.', { count: ordered }))}</strong></p>
                    <p class="light">${esc(t('Each one is written into its site when the expert is done. The History tab lists them.'))}</p>
                    ${failed.length ? `<p class="error">${esc(t('Not ordered:'))}</p><ul>${failed.map((m) => `<li>${esc(m)}</li>`).join('')}</ul>` : ''}`;
                submit.classList.add('hidden');
                $('.st-bulk-cancel').textContent = Craft.t('app', 'Close');
            });
        },
    };

    const start = () => document.querySelectorAll('[data-supertext]:not([data-supertext-ready])').forEach((box) => {
        box.setAttribute('data-supertext-ready', '');
        init(box);
    });
    start();
    // The edit page can re-render its sidebar (e.g. after switching sites in a slideout).
    new MutationObserver(start).observe(document.body, { childList: true, subtree: true });
})();
