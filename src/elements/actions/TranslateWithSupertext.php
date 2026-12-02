<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\elements\actions;

use Craft;
use craft\base\ElementAction;
use craft\elements\db\ElementQueryInterface;
use craft\helpers\Queue;
use supertext\crafttranslation\jobs\TranslateEntryJob;
use supertext\crafttranslation\web\assets\translate\TranslateAsset;

/**
 * Index action (entries, categories, assets): a dialog chooses the target sites and whether to overwrite
 * sites that already have their own text; then a TranslateEntryJob per selected item translates it from the
 * site the index shows into those of the chosen sites it exists in (AI translation, the API in use).
 */
class TranslateWithSupertext extends ElementAction
{
    /** @var array<int|string> Chosen in the dialog; only the item's own other sites are used. */
    public array $targetSiteIds = [];

    /** Also translate into sites that already have their own text (otherwise they are skipped). */
    public bool $overwrite = false;


    public static function displayName(): string
    {
        return Craft::t('supertext-translation', 'Translate with Supertext');
    }

    public function getTriggerHtml(): ?string
    {
        $view = Craft::$app->getView();
        $view->registerTranslations('supertext-translation', TranslateAsset::MESSAGES);
        $sites = array_map(static fn($site) => ['id' => (int) $site->id, 'name' => $site->getName(), 'language' => $site->language], Craft::$app->getSites()->getEditableSites());
        $view->registerJsWithVars(fn($type, $sites) => <<<JS
(() => {
    const esc = (v) => Craft.escapeHtml(String(v));
    const t = (m, p) => Craft.t('supertext-translation', m, p);
    new Craft.ElementActionTrigger({
        type: $type,
        bulk: true,
        activate: (selectedItems, elementIndex) => {
            const source = $sites.find((s) => s.id == elementIndex.siteId);
            const targets = $sites.filter((s) => s.id != elementIndex.siteId);
            const \$form = $('<form class="modal fitted supertext-bulk" style="min-width: 360px;"/>').appendTo(Garnish.\$bod);
            \$form.html(`
                <div class="body">
                    <h2>\${esc(t('Translate with Supertext'))}</h2>
                    <p>\${esc(t('{count, plural, =1{One item is translated} other{# items are translated}} from {site} with Supertext AI, in the background.', { count: selectedItems.length, site: source ? source.name : '' }))}</p>
                    <p><strong>\${esc(t('Into'))}</strong></p>
                    \${targets.map((s) => `<div><input type="checkbox" class="checkbox" id="st-bulk-\${s.id}" value="\${s.id}" checked><label for="st-bulk-\${s.id}">\${esc(s.name)} <code>\${esc(s.language)}</code></label></div>`).join('')}
                    <p style="margin-top: 14px;"><input type="checkbox" class="checkbox" id="st-bulk-overwrite"><label for="st-bulk-overwrite">\${esc(t('Overwrite existing translations'))}</label></p>
                    <p class="light">\${esc(t('Off: sites that already have their own text are skipped.'))}</p>
                    <p class="error" hidden></p>
                </div>
                <div class="footer"><div class="buttons right">
                    <button type="button" class="btn">\${esc(Craft.t('app', 'Cancel'))}</button>
                    <button type="submit" class="btn submit">\${esc(t('Translate'))}</button>
                </div></div>`);
            const modal = new Garnish.Modal(\$form, { onHide: () => { modal.destroy(); \$form.remove(); } });
            \$form.find('.footer .btn:not(.submit)').on('click', () => modal.hide());
            \$form.on('submit', (e) => {
                e.preventDefault();
                const targetSiteIds = \$form.find('input[id^="st-bulk-"]:checked').not('#st-bulk-overwrite').map((i, el) => el.value).get();
                if (!targetSiteIds.length) {
                    \$form.find('.error').text(t('Choose at least one site.')).prop('hidden', false);
                    return;
                }
                modal.hide();
                elementIndex.submitAction($type, { targetSiteIds, overwrite: \$form.find('#st-bulk-overwrite').prop('checked') ? 1 : 0 });
            });
        },
    });
})();
JS, [static::class, array_values($sites)]);

        return null;
    }

    public function performAction(ElementQueryInterface $query): bool
    {
        $chosen = array_map('intval', array_filter($this->targetSiteIds, static fn($id) => is_numeric($id)));
        if ($chosen === []) {
            $this->setMessage(Craft::t('supertext-translation', 'Choose at least one site.'));

            return false;
        }
        $editable = Craft::$app->getSites()->getEditableSiteIds();
        $user = Craft::$app->getUser()->getIdentity();
        $count = 0;
        foreach ($query->all() as $element) {
            $siteIds = [];
            foreach ($element->getSupportedSites() as $site) {
                // Sites the item isn't saved to (e.g. assets in a volume that lets each asset choose) are left out.
                if (\is_array($site) && ($site['propagate'] ?? true) === false) {
                    continue;
                }
                $siteId = \is_array($site) ? (int) $site['siteId'] : (int) $site;
                if ($siteId !== (int) $element->siteId && \in_array($siteId, $chosen, true) && \in_array($siteId, $editable, false)) {
                    $siteIds[] = $siteId;
                }
            }
            if ($siteIds === []) {
                continue;
            }
            Queue::push(new TranslateEntryJob([
                'entryId' => $element->getCanonicalId(),
                'sourceSiteId' => (int) $element->siteId,
                'targetSiteIds' => $siteIds,
                'overwrite' => $this->overwrite,
                'userId' => $user?->id,
            ]));
            $count++;
        }

        $this->setMessage(Craft::t('supertext-translation', '{count, plural, =1{One item is} other{# items are}} being translated in the background.', ['count' => $count]));

        return true;
    }
}
