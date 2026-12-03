<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\controllers;

use Craft;
use craft\elements\Asset;
use craft\web\Controller;
use supertext\crafttranslation\helpers\FieldValues;
use supertext\crafttranslation\helpers\Images;
use supertext\crafttranslation\Plugin;
use supertext\crafttranslation\records\ImageRecord;
use yii\web\Response;

/**
 * The Images tab of the plugin's settings page (helpers\Images): every image in the HTML fields the plugin
 * translated, the source's beside the site's, with its status (*To check* first).
 *
 *   GET  admin/supertext/images[?status=all|check|own|same&page=]
 *   POST actions/supertext-translation/images/checked   "Mark as checked": the image the site has now in that
 *                                                       place decides, the source's (`same`) or its own (`own`)
 *
 * Needs the permission *Translate content with Supertext*.
 */
class ImagesController extends Controller
{
    public const PER_PAGE = 50;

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
        $request = Craft::$app->getRequest();
        $status = (string) $request->getQueryParam('status', 'all');
        if (!\in_array($status, ['all', Images::CHECK, Images::OWN, Images::SAME], true)) {
            $status = 'all';
        }
        $rows = [];
        $counts = ['all' => 0, Images::CHECK => 0, Images::OWN => 0, Images::SAME => 0];
        $elements = Craft::$app->getElements();
        /** @var ImageRecord $record */
        foreach (ImageRecord::find()->orderBy(['siteId' => SORT_ASC, 'elementId' => SORT_ASC])->all() as $record) {
            $images = json_decode($record->images, true);
            foreach (\is_array($images) ? $images : [] as $image) {
                if (!\is_array($image) || !isset($image['status'], $image['slot'])) {
                    continue;
                }
                $counts['all']++;
                $counts[$image['status']] = ($counts[$image['status']] ?? 0) + 1;
                if ($status !== 'all' && $image['status'] !== $status) {
                    continue;
                }
                $rows[] = [
                    'elementId' => (int) $record->elementId,
                    'siteId' => (int) $record->siteId,
                    'field' => $record->field,
                    'slot' => (int) $image['slot'],
                    'status' => (string) $image['status'],
                    'reason' => isset($image['reason']) ? (string) $image['reason'] : null,
                    'original' => (string) $image['originalSrc'],
                    'src' => (string) $image['src'],
                ];
            }
        }
        $order = [Images::CHECK => 0, Images::OWN => 1, Images::SAME => 2];
        usort($rows, static fn(array $a, array $b) => ($order[$a['status']] ?? 3) <=> ($order[$b['status']] ?? 3));
        $pages = max(1, (int) ceil(\count($rows) / self::PER_PAGE));
        $page = min($pages, max(1, (int) $request->getQueryParam('page', 1)));
        $rows = \array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE);

        foreach ($rows as &$row) {
            $element = Plugin::getInstance()->getTranslator()->elementInSite($row['elementId'], $row['siteId']);
            $row['title'] = $element ? (string) $element : null;
            $row['editUrl'] = $element?->getCpEditUrl();
            $row['site'] = Craft::$app->getSites()->getSiteById($row['siteId'])?->getName() ?? '';
            $field = $element?->getFieldLayout()?->getFieldByHandle($row['field']);
            $row['fieldName'] = $field !== null ? (string) $field->name : $row['field'];
            $row['originalUrl'] = self::url($row['original']);
            $row['url'] = self::url($row['src']);
        }
        unset($row);

        return $this->renderTemplate('supertext-translation/_images', [
            'rows' => $rows,
            'status' => $status,
            'counts' => $counts,
            'page' => $page,
            'pages' => $pages,
            'checked' => (bool) $request->getQueryParam('checked'),
            'tabs' => Plugin::getInstance()->settingsTabs(),
            'pluginName' => Plugin::getInstance()->name,
        ]);
    }

    public function actionChecked(): Response
    {
        $this->requirePostRequest();
        $request = Craft::$app->getRequest();
        $where = [
            'elementId' => (int) $request->getRequiredBodyParam('elementId'),
            'siteId' => (int) $request->getRequiredBodyParam('siteId'),
            'field' => (string) $request->getRequiredBodyParam('field'),
        ];
        $slot = (int) $request->getRequiredBodyParam('slot');
        $status = (string) $request->getBodyParam('status', 'all');

        $record = ImageRecord::findOne($where);
        $images = $record ? json_decode($record->images, true) : null;
        if ($record && \is_array($images)) {
            $element = Plugin::getInstance()->getTranslator()->elementInSite($where['elementId'], $where['siteId']);
            $now = $element ? Images::at(FieldValues::html($element->getFieldValue($where['field'])), $slot) : null;
            foreach ($images as &$image) {
                if (\is_array($image) && (int) ($image['slot'] ?? -1) === $slot) {
                    $src = $now ?? (string) $image['src'];
                    $image = ['slot' => $slot, 'originalSrc' => (string) $image['originalSrc'], 'src' => $src, 'status' => Images::identity($src) === Images::identity((string) $image['originalSrc']) ? Images::SAME : Images::OWN];
                }
            }
            unset($image);
            $record->images = (string) json_encode($images, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $record->save(false);
        }

        // nosemgrep: symfony-non-literal-redirect -- a fixed control panel path; only the status filter is appended, URL-encoded
        return $this->redirect('supertext/images?checked=1' . ($status !== 'all' ? '&status=' . rawurlencode($status) : ''));
    }

    /** An image's address for a thumbnail: an asset's URL for `{asset:…}`, else the address itself. */
    private static function url(string $src): ?string
    {
        if (preg_match('/^\{asset:(\d+)[^}]*\}$/', $src, $m)) {
            $asset = Asset::find()->id((int) $m[1])->one();

            return $asset?->getUrl() ?? (preg_match('/\|\|([^}]+)\}$/', $src, $f) ? self::webUrl($f[1]) : null);
        }

        return self::webUrl($src);
    }

    /** Only http(s), protocol-relative and root-relative addresses go into the page's links. */
    private static function webUrl(string $src): ?string
    {
        return preg_match('#^(https?:)?//|^/#', $src) ? $src : null;
    }
}
