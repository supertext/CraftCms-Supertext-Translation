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
        const canOrder = box.hasAttribute('data-can-order');
        if (!info.configured) {
            body.innerHTML = `<p class="warning">${esc(t('Supertext is not set up yet: an administrator needs to add the API key in the plugin settings.'))}</p>${canOrder ? orderHtml() : ''}`;
            body.querySelectorAll('input, select, textarea, button').forEach((el) => el.setAttribute('form', 'supertext-no-form'));
            if (canOrder) initOrders(body, elementId, source, targets);
            return;
        }

        const date = (iso) => Craft.formatDate ? Craft.formatDate(new Date(iso)) : new Date(iso).toLocaleDateString();
        body.innerHTML = `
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
            <ul class="st-results" aria-live="polite"></ul>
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
            </details>
            ${canOrder ? orderHtml() : ''}`;

        // The box sits inside Craft's edit form: its inputs must not count as changes to the element
        // (Craft would autosave a draft and show "unsaved changes").
        body.querySelectorAll('input, select, textarea, button').forEach((el) => el.setAttribute('form', 'supertext-no-form'));
        initFiles(body, elementId, siteId, info.sites);
        if (canOrder) initOrders(body, elementId, source, targets);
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
                            ? ` · <a href="${esc(Craft.getCpUrl('utilities/supertext-images', { status: 'check' }))}">${esc(t(r.imagesToCheck === 1 ? '1 image to check' : '{count} images to check', { count: r.imagesToCheck }))}</a>`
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

    function money(symbol, price) {
        const amount = Number(price).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return symbol ? `${symbol} ${amount}` : amount;
    }

    function day(value) {
        if (!value) return '';
        const date = new Date(value);
        return Number.isNaN(date.getTime()) ? String(value) : date.toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
    }

    function statusText(order) {
        if (order.written) return t('Written into the site');
        if (order.status === 'failed') return t('Not ordered');
        if (order.status === 'ordered' || order.status === 'ordering') return t('Ordered');
        return order.status;
    }

    /** Professional translation: price for the chosen sites and type, then the order (two clicks). */
    function initOrders(body, elementId, source, targets) {
        const details = body.querySelector('.st-order');
        if (!details) return;
        const panel = details.querySelector('.st-order-body');
        let loaded = false;

        const render = (data) => {
            const open = new Set(data.orders.filter((o) => !o.written && o.status !== 'failed').map((o) => o.siteId));
            const list = data.orders.length ? `
                <p class="st-label">${esc(t('Orders'))}</p>
                <ul class="st-order-list">${data.orders.map((o) => `
                    <li class="${o.written ? 'ok' : o.status === 'failed' ? 'error' : 'pending'}">
                        ${esc(o.site)}: ${esc(statusText(o))}${o.due && !o.written ? ` · ${esc(t('due {date}', { date: day(o.due) }))}` : ''}
                        ${o.url ? ` · <a href="${esc(o.url)}" target="_blank" rel="noopener">${esc(t('Supertext order {id}', { id: o.orderId }))}</a>` : ''}
                        ${o.error ? `<br><span class="error">${esc(o.error)}</span>` : ''}
                    </li>`).join('')}
                </ul>` : '';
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
                            setTimeout(load, 1500);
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

        const load = async () => {
            loaded = true;
            try {
                render((await Craft.sendActionRequest('GET', 'supertext-translation/orders/info', { params: { elementId } })).data);
            } catch (e) {
                panel.innerHTML = `<p class="error">${esc(e?.response?.data?.message ?? e)}</p>`;
            }
        };
        details.addEventListener('toggle', () => {
            if (details.open && !loaded) load();
        });
    }

    const start = () => document.querySelectorAll('[data-supertext]:not([data-supertext-ready])').forEach((box) => {
        box.setAttribute('data-supertext-ready', '');
        init(box);
    });
    start();
    // The edit page can re-render its sidebar (e.g. after switching sites in a slideout).
    new MutationObserver(start).observe(document.body, { childList: true, subtree: true });
})();
