<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\controllers;

use Craft;
use craft\elements\Category;
use craft\elements\Entry;
use craft\web\Controller;
use supertext\crafttranslation\helpers\LinkStatuses;
use supertext\crafttranslation\Plugin;
use supertext\crafttranslation\records\LinkRecord;
use yii\web\Response;

/**
 * The Links tab of the plugin's settings page (services\LinkIndex):
 *
 *   GET  admin/supertext-translation/links[?status=waiting|translated|kept&page=]
 *   POST actions/supertext-translation/links/keep    { id, kept: 1|0 }  keep a waiting link on the source site's page, or wait again
 *   POST actions/supertext-translation/links/update                     check every translation with waiting links again
 *
 * Needs the permission *Translate content with Supertext*.
 */
class LinksController extends Controller
{
    private const STATUSES = [LinkStatuses::WAITING, LinkStatuses::TRANSLATED, LinkStatuses::KEPT];

    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }
        $this->requireCpRequest();
        $this->requirePermission(Plugin::PERMISSION);

        return true;
    }

    public function actionIndex(): Response
    {
        $plugin = Plugin::getInstance();
        $status = (string) $this->request->getQueryParam('status', '');
        $status = \in_array($status, self::STATUSES, true) ? $status : null;
        $page = max(1, (int) $this->request->getQueryParam('page', 1));
        $result = $plugin->getLinks()->page($status, $page);
        $sites = Craft::$app->getSites();

        $rows = [];
        foreach ($result['rows'] as $row) {
            $content = $plugin->getTranslator()->elementInSite((int) $row->elementId, (int) $row->siteId);
            $query = $row->linkType === 'category' ? Category::find() : Entry::find();
            $target = (clone $query)->id((int) $row->linkId)->siteId((int) $row->siteId)->status(null)->one();
            $source = $target ?? (clone $query)->id((int) $row->linkId)->siteId((int) $row->sourceSiteId)->status(null)->one();
            $rows[] = [
                'id' => (int) $row->id,
                'status' => $row->status,
                'site' => $sites->getSiteById((int) $row->siteId)?->getName() ?? '',
                'content' => $content !== null ? ['title' => (string) ($content->title ?? $content->id), 'url' => $content->getCpEditUrl(), 'kind' => $content::displayName()] : null,
                'link' => $source !== null ? ['title' => (string) ($source->title ?? $source->id), 'url' => $source->getCpEditUrl(), 'kind' => $source::displayName()] : null,
            ];
        }

        return $this->renderTemplate('supertext-translation/_links', [
            'rows' => $rows,
            'status' => $status,
            'page' => $page,
            'pages' => max(1, (int) ceil($result['total'] / 50)),
            'counts' => $plugin->getLinks()->counts(),
            'enabled' => $plugin->getSettings()->translateLinks,
            'tabs' => $plugin->settingsTabs(),
            'pluginName' => $plugin->name,
        ]);
    }

    public function actionKeep(): Response
    {
        $this->requirePostRequest();
        $row = LinkRecord::findOne(['id' => (int) $this->request->getRequiredBodyParam('id')]);
        if (!$row) {
            return $this->asFailure(Craft::t('supertext-translation', 'This link was not found.'));
        }
        $kept = (bool) $this->request->getBodyParam('kept', true);
        Plugin::getInstance()->getLinks()->setKept($row, $kept);

        return $this->asSuccess($kept
            ? Craft::t('supertext-translation', 'The link stays on the source site’s page.')
            : Craft::t('supertext-translation', 'The link points to the page in this site as soon as it is there.'));
    }

    public function actionUpdate(): Response
    {
        $this->requirePostRequest();
        $count = Plugin::getInstance()->getLinks()->updateAll();

        return $this->asSuccess(Craft::t('supertext-translation', 'Checking the links of {count} translation(s) in the background.', ['count' => $count]));
    }
}
