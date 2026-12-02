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
use supertext\crafttranslation\Plugin;
use supertext\crafttranslation\web\assets\translate\TranslateAsset;

/**
 * Index action (entries, categories, assets). Its dialog (window.SupertextBulk in translate.js) chooses the
 * target sites and the service:
 * - Supertext AI: submitted here (`targetSiteIds`, `overwrite`); a TranslateEntryJob per selected item
 *   translates it from the site the index shows into those of the chosen sites it exists in.
 * - Reviewed translation (platform API, permission to order): the dialog prices every item through
 *   reviews/quote (`skipUnavailable`) and orders them through reviews/place; nothing goes through here.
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
        $view->registerAssetBundle(TranslateAsset::class);
        $view->registerTranslations('supertext-translation', TranslateAsset::MESSAGES);
        $view->registerTranslations('app', ['Cancel', 'Close']);
        $sites = array_map(static fn($site) => ['id' => (int) $site->id, 'name' => $site->getName(), 'language' => $site->language], Craft::$app->getSites()->getEditableSites());
        // Reviewed translation (paid): platform API with a key, and the permission to order.
        $reviews = Plugin::getInstance()->getReviews()->available()
            && Craft::$app->getUser()->checkPermission(Plugin::PERMISSION_ORDER);
        $view->registerJsWithVars(fn($type, $sites, $reviews) => <<<JS
new Craft.ElementActionTrigger({
    type: $type,
    bulk: true,
    activate: (selectedItems, elementIndex) => window.SupertextBulk.open($type, $sites, $reviews, selectedItems, elementIndex),
});
JS, [static::class, array_values($sites), $reviews]);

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
