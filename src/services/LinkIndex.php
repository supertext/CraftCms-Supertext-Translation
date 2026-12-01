<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\services;

use Craft;
use craft\base\Component;
use craft\base\ElementInterface;
use craft\elements\Category;
use craft\elements\Entry;
use supertext\crafttranslation\helpers\LinkStatuses;
use supertext\crafttranslation\jobs\RelinkJob;
use supertext\crafttranslation\records\LinkRecord;

/**
 * Links in translations to the website's own entries and categories (*Point links to the translated
 * pages*), for the Links tab of the settings page.
 *
 * A translation records each such link and where it points (helpers\LinkStatuses). A link to a page
 * that isn't in the target site yet stays on the source site's page and *waits*: when that page is
 * saved in the site (created there, translated there, its section starts to cover the site), a
 * RelinkJob points the waiting links of every translation that has one (Translator::relink()).
 * *Keep the original link* leaves a waiting link on the source site's page for good.
 */
class LinkIndex extends Component
{
    /**
     * Replaces the recorded links of a translation with what it contains now.
     *
     * @param list<array{0: string, 1: int, 2: bool}> $seen
     */
    public function record(int $elementId, int $sourceSiteId, int $siteId, array $seen): void
    {
        $statuses = LinkStatuses::of($seen, $this->keptKeys($elementId, $siteId));
        $existing = [];
        /** @var LinkRecord $row */
        foreach (LinkRecord::find()->where(['elementId' => $elementId, 'siteId' => $siteId])->all() as $row) {
            $existing[LinkStatuses::key($row->linkType, (int) $row->linkId)] = $row;
        }
        foreach ($existing as $key => $row) {
            if (!isset($statuses[$key])) {
                $row->delete();
            }
        }
        foreach ($statuses as $key => $status) {
            [$type, $id] = LinkStatuses::split($key);
            if (!Craft::$app->getElements()->getElementTypeById($id)) {
                continue; // the linked element was deleted: no row (foreign key)
            }
            $row = $existing[$key] ?? new LinkRecord(['elementId' => $elementId, 'siteId' => $siteId, 'linkType' => $type, 'linkId' => $id]);
            $row->sourceSiteId = $sourceSiteId;
            $row->status = $status;
            $row->save(false);
        }
    }

    /** A translation made with *Point links to the translated pages* off: nothing to list. */
    public function clear(int $elementId, int $siteId): void
    {
        LinkRecord::deleteAll(['elementId' => $elementId, 'siteId' => $siteId]);
    }

    /** @return list<string> keys of the links kept on the source site's page */
    public function keptKeys(int $elementId, int $siteId): array
    {
        $keys = [];
        foreach (LinkRecord::find()->where(['elementId' => $elementId, 'siteId' => $siteId, 'status' => LinkStatuses::KEPT])->all() as $row) {
            /** @var LinkRecord $row */
            $keys[] = LinkStatuses::key($row->linkType, (int) $row->linkId);
        }

        return $keys;
    }

    /**
     * An entry or category was saved in a site: the translations whose links wait for it in that
     * site get pointed to it (in the background). Never fails the save.
     */
    public function elementSaved(ElementInterface $element): void
    {
        try {
            if (!($element instanceof Entry || $element instanceof Category) || !$element->id || $element->getIsDraft() || $element->getIsRevision()) {
                return;
            }
            $rows = LinkRecord::find()
                ->where(['linkId' => (int) $element->getCanonicalId(), 'siteId' => (int) $element->siteId, 'status' => LinkStatuses::WAITING])
                ->all();
            $this->queue($rows);
        } catch (\Throwable $e) {
            Craft::warning('Supertext: waiting links not checked: ' . $e->getMessage(), __METHOD__);
        }
    }

    /** *Update links now*: checks every translation with waiting links again. @return int translations checked */
    public function updateAll(): int
    {
        return $this->queue(LinkRecord::find()->where(['status' => LinkStatuses::WAITING])->all());
    }

    /** One link: keep it on the source site's page, or wait for the translation again. */
    public function setKept(LinkRecord $row, bool $kept): void
    {
        if ($kept && $row->status === LinkStatuses::WAITING) {
            $row->status = LinkStatuses::KEPT;
            $row->save(false);
        } elseif (!$kept && $row->status === LinkStatuses::KEPT) {
            $row->status = LinkStatuses::WAITING;
            $row->save(false);
            $this->queue([$row]); // the page may be in the site by now
        }
    }

    /** @return array<string, int> status => number of links (and `all`) */
    public function counts(): array
    {
        $counts = ['all' => 0, LinkStatuses::WAITING => 0, LinkStatuses::TRANSLATED => 0, LinkStatuses::KEPT => 0];
        foreach (LinkRecord::find()->select(['status', 'n' => 'count(*)'])->groupBy('status')->asArray()->all() as $row) {
            $counts[(string) $row['status']] = (int) $row['n'];
            $counts['all'] += (int) $row['n'];
        }

        return $counts;
    }

    /** @return array{rows: list<LinkRecord>, total: int} newest first */
    public function page(?string $status, int $page, int $perPage = 50): array
    {
        $query = LinkRecord::find()->orderBy(['dateUpdated' => SORT_DESC, 'id' => SORT_DESC]);
        if ($status !== null) {
            $query->where(['status' => $status]);
        }
        $total = (int) (clone $query)->count();
        /** @var list<LinkRecord> $rows */
        $rows = $query->offset(max(0, $page - 1) * $perPage)->limit($perPage)->all();

        return ['rows' => $rows, 'total' => $total];
    }

    /** @param array<mixed> $rows LinkRecords @return int translations queued */
    private function queue(array $rows): int
    {
        $pairs = [];
        foreach ($rows as $row) {
            if (!$row instanceof LinkRecord) {
                continue;
            }
            $pairs[$row->elementId . ':' . $row->siteId] = [(int) $row->elementId, (int) $row->sourceSiteId, (int) $row->siteId];
        }
        foreach ($pairs as [$elementId, $sourceSiteId, $siteId]) {
            Craft::$app->getQueue()->push(new RelinkJob(['elementId' => $elementId, 'sourceSiteId' => $sourceSiteId, 'siteId' => $siteId]));
        }

        return \count($pairs);
    }
}
